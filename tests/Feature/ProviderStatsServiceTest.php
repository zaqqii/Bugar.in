<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Report;
use App\Models\User;
use App\Services\ProviderStatsService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class ProviderStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProviderStatsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ProviderStatsService::class);
    }

    private function makeOwner(): User
    {
        return User::factory()->create([
            'role' => 'community_owner',
            'is_active' => true,
        ]);
    }

    private function makeCommunity(?User $owner = null, string $name = 'Komunitas Uji'): Community
    {
        $owner ??= $this->makeOwner();

        return Community::create([
            'owner_id' => $owner->id,
            'name' => $name . ' ' . Str::random(4),
            'slug' => 'komunitas-' . Str::lower(Str::random(8)),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);
    }

    private function makeEvent(Community $community, array $overrides = []): Event
    {
        return Event::create(array_merge([
            'community_id' => $community->id,
            'title' => 'Event ' . Str::random(5),
            'slug' => 'event-' . Str::lower(Str::random(8)),
            'location' => 'GBK Senayan',
            'event_date' => '2026-12-07',
            'start_time' => '07:00:00',
            'end_time' => '09:00:00',
            'registration_fee' => 50000,
            'status' => 'published',
            'is_active' => true,
        ], $overrides));
    }

    private function makeParticipant(Event $event, ?User $user = null, string $status = 'registered', ?Carbon $registeredAt = null): Participant
    {
        $user ??= User::factory()->create(['role' => 'user', 'is_active' => true]);

        return Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => $status,
            'qr_code' => 'QR-' . Str::upper(Str::random(10)),
            'registered_at' => $registeredAt ?? Carbon::parse('2026-12-07 08:00:00'),
        ]);
    }

    private function makePayment(
        Community $community,
        ?Participant $participant,
        User $payer,
        string $status,
        string $amount,
        string $purpose = Payment::PURPOSE_EVENT_REGISTRATION,
        ?Carbon $reviewedAt = null,
        ?Carbon $createdAt = null
    ): Payment {
        $payment = new Payment();
        $payment->purpose = $purpose;
        $payment->method = Payment::METHOD_QRIS;
        $payment->status = $status;
        $payment->payer_id = $payer->id;
        $payment->participant_id = $participant?->id;
        $payment->community_id = $community->id;
        $payment->amount = $amount;
        $payment->proof_attempts = 1;
        $payment->reviewed_at = $reviewedAt;

        if ($createdAt !== null) {
            $payment->created_at = $createdAt;
            $payment->updated_at = $createdAt;
        }

        $payment->save();

        return $payment;
    }

    private function makeReport(User $reporter, $target, ?Community $contextCommunity = null, ?Carbon $createdAt = null): Report
    {
        $report = new Report();
        $report->reporter_id = $reporter->id;
        $report->reportable_type = get_class($target);
        $report->reportable_id = $target->getKey();
        $report->community_id = $contextCommunity?->id;
        $report->reason = 'Pelanggaran aturan';
        $report->description = 'Deskripsi pelanggaran komunitas.';
        $report->status = 'pending';

        if ($createdAt !== null) {
            $report->created_at = $createdAt;
            $report->updated_at = $createdAt;
        }

        $report->save();

        return $report;
    }

    public function test_pembagian_10_90_dan_pembulatan_rupiah_penuh_pada_nominal_ganjil(): void
    {
        $splitOdd = $this->service->calculateRevenueSplit(15555);
        $this->assertSame(15555, $splitOdd['gross_revenue']);
        $this->assertSame(1556, $splitOdd['platform_share']);
        $this->assertSame(13999, $splitOdd['provider_share']);
        $this->assertSame($splitOdd['gross_revenue'], $splitOdd['platform_share'] + $splitOdd['provider_share']);

        $splitZero = $this->service->calculateRevenueSplit(0);
        $this->assertSame(0, $splitZero['platform_share']);
        $this->assertSame(0, $splitZero['provider_share']);

        $splitRoundDown = $this->service->calculateRevenueSplit(15554);
        $this->assertSame(1555, $splitRoundDown['platform_share']);
        $this->assertSame(13999, $splitRoundDown['provider_share']);
        $this->assertSame(15554, $splitRoundDown['platform_share'] + $splitRoundDown['provider_share']);

        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community, ['registration_fee' => 15555]);
        $payer = User::factory()->create();
        $participant = $this->makeParticipant($event, $payer, 'attended');
        $this->makePayment($community, $participant, $payer, Payment::STATUS_APPROVED, '15555.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());

        $stats = $this->service->getCommunityStats($community, actor: $owner);

        $this->assertSame(15555, $stats['summary']['gross_revenue']);
        $this->assertSame(1556, $stats['summary']['platform_share']);
        $this->assertSame(13999, $stats['summary']['provider_share']);
        $this->assertSame(15555, $stats['events'][0]['gross_revenue']);
        $this->assertSame(1556, $stats['events'][0]['platform_share']);
        $this->assertSame(13999, $stats['events'][0]['provider_share']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->calculateRevenueSplit(-1);
    }

    public function test_pendapatan_hanya_menghitung_payments_berstatus_approved_event_registration(): void
    {
        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community, ['registration_fee' => 50000]);

        $statuses = [
            Payment::STATUS_APPROVED => 'registered',
            Payment::STATUS_AWAITING_PROOF => 'waiting_payment',
            Payment::STATUS_PROOF_UPLOADED => 'waiting_payment',
            Payment::STATUS_REJECTED => 'waiting_payment',
            Payment::STATUS_EXPIRED => 'cancelled',
        ];

        foreach ($statuses as $paymentStatus => $participantStatus) {
            $user = User::factory()->create();
            $participant = $this->makeParticipant($event, $user, $participantStatus);
            $this->makePayment($community, $participant, $user, $paymentStatus, '50000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());
        }

        // Peserta tanpa payment tidak boleh dihitung sebagai pendapatan
        $this->makeParticipant($event, User::factory()->create(), 'attended');

        // Pembayaran approved untuk verifikasi komunitas tidak boleh masuk pendapatan event
        $this->makePayment($community, null, $owner, Payment::STATUS_APPROVED, '100000.00', Payment::PURPOSE_COMMUNITY_VERIFICATION, Carbon::now());

        $stats = $this->service->getCommunityStats($community);

        $this->assertSame(5, $stats['summary']['registrants_count']);
        $this->assertSame(1, $stats['summary']['attended_count']);
        $this->assertSame(1, $stats['summary']['approved_payments_count']);
        $this->assertSame(50000, $stats['summary']['gross_revenue']);
        $this->assertSame(5000, $stats['summary']['platform_share']);
        $this->assertSame(45000, $stats['summary']['provider_share']);
    }

    public function test_snapshot_payments_amount_tidak_berubah_saat_harga_event_diubah(): void
    {
        $community = $this->makeCommunity();
        $event = $this->makeEvent($community, ['registration_fee' => 75000]);

        $user = User::factory()->create();
        $participant = $this->makeParticipant($event, $user, 'registered');
        $this->makePayment($community, $participant, $user, Payment::STATUS_APPROVED, '75000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());

        // Ubah harga event setelah pembayaran disetujui
        $event->registration_fee = 120000;
        $event->save();

        $stats = $this->service->getCommunityStats($community);

        $this->assertSame(75000, $stats['summary']['gross_revenue']);
        $this->assertSame(7500, $stats['summary']['platform_share']);
        $this->assertSame(67500, $stats['summary']['provider_share']);
        $this->assertSame(75000, $stats['events'][0]['gross_revenue']);
        $this->assertSame(120000, $stats['events'][0]['current_registration_fee']);
    }

    public function test_catatan_terpisah_untuk_event_dibatalkan_dengan_pembayaran_approved(): void
    {
        $community = $this->makeCommunity();
        $activeEvent = $this->makeEvent($community, ['title' => 'Lari Pagi Aktif', 'status' => 'published', 'registration_fee' => 40000]);
        $cancelledPaidEvent = $this->makeEvent($community, ['title' => 'Turnamen Batal', 'status' => 'cancelled', 'registration_fee' => 15555]);
        $this->makeEvent($community, ['title' => 'Workshop Batal Kosong', 'status' => 'cancelled', 'registration_fee' => 30000]);

        $u1 = User::factory()->create();
        $p1 = $this->makeParticipant($activeEvent, $u1, 'registered');
        $this->makePayment($community, $p1, $u1, Payment::STATUS_APPROVED, '40000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());

        $u2 = User::factory()->create();
        $p2 = $this->makeParticipant($cancelledPaidEvent, $u2, 'registered');
        $this->makePayment($community, $p2, $u2, Payment::STATUS_APPROVED, '15555.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());

        $u3 = User::factory()->create();
        $p3 = $this->makeParticipant($cancelledPaidEvent, $u3, 'waiting_payment');
        $this->makePayment($community, $p3, $u3, Payment::STATUS_REJECTED, '15555.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());

        $stats = $this->service->getCommunityStats($community);

        $this->assertSame(3, $stats['summary']['events_count']);
        $this->assertSame(2, $stats['summary']['cancelled_events_count']);
        $this->assertSame(1, $stats['summary']['approved_payments_count']);
        $this->assertSame(40000, $stats['summary']['gross_revenue']);
        $this->assertSame(4000, $stats['summary']['platform_share']);
        $this->assertSame(36000, $stats['summary']['provider_share']);

        $this->assertSame(1, $stats['cancelled_events']['events_count']);
        $this->assertSame(1, $stats['cancelled_events']['approved_payments_count']);
        $this->assertSame(15555, $stats['cancelled_events']['gross_revenue']);
        $this->assertSame(1556, $stats['cancelled_events']['platform_share']);
        $this->assertSame(13999, $stats['cancelled_events']['provider_share']);
        $this->assertCount(1, $stats['cancelled_events']['items']);
        $this->assertSame($cancelledPaidEvent->id, $stats['cancelled_events']['items'][0]['event_id']);
        $this->assertStringContainsString('refund', strtolower($stats['cancelled_events']['note']));
    }

    public function test_isolasi_antar_komunitas_dan_otorisasi_pemilik(): void
    {
        $ownerA = $this->makeOwner();
        $ownerB = $this->makeOwner();
        $communityA = $this->makeCommunity($ownerA, 'Komunitas A');
        $communityB = $this->makeCommunity($ownerB, 'Komunitas B');

        $eventA = $this->makeEvent($communityA, ['title' => 'Event A', 'registration_fee' => 30000]);
        $eventB = $this->makeEvent($communityB, ['title' => 'Event B', 'registration_fee' => 90000]);

        $userA = User::factory()->create();
        $partA = $this->makeParticipant($eventA, $userA, 'attended');
        $this->makePayment($communityA, $partA, $userA, Payment::STATUS_APPROVED, '30000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());
        $this->makeReport($userA, $communityA, $communityA);

        $userB1 = User::factory()->create();
        $userB2 = User::factory()->create();
        $partB1 = $this->makeParticipant($eventB, $userB1, 'attended');
        $partB2 = $this->makeParticipant($eventB, $userB2, 'registered');
        $this->makePayment($communityB, $partB1, $userB1, Payment::STATUS_APPROVED, '90000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());
        $this->makePayment($communityB, $partB2, $userB2, Payment::STATUS_APPROVED, '90000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());
        $this->makeReport($userB1, $communityB, $communityB);
        $this->makeReport($userB2, $communityB, $communityB);

        $statsA = $this->service->getCommunityStats($communityA, actor: $ownerA);

        $this->assertSame($communityA->id, $statsA['community']['id']);
        $this->assertSame(1, $statsA['summary']['events_count']);
        $this->assertSame(1, $statsA['summary']['registrants_count']);
        $this->assertSame(1, $statsA['summary']['attended_count']);
        $this->assertSame(1, $statsA['summary']['reports_count']);
        $this->assertSame(30000, $statsA['summary']['gross_revenue']);
        $this->assertCount(1, $statsA['events']);
        $this->assertSame('Event A', $statsA['events'][0]['title']);

        $this->expectException(AuthorizationException::class);
        $this->service->getCommunityStats($communityA, actor: $ownerB);
    }

    public function test_filter_periode_membatasi_data_sesuai_rentang_yang_dipilih(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00', config('app.timezone', 'Asia/Jakarta')));

        try {
            $community = $this->makeCommunity();
            $reporter = User::factory()->create();

            $janDate = Carbon::parse('2026-01-15 09:00:00', config('app.timezone', 'Asia/Jakarta'));
            $marDate = Carbon::parse('2026-03-10 09:00:00', config('app.timezone', 'Asia/Jakarta'));

            $janEvent = $this->makeEvent($community, ['title' => 'Event Januari', 'event_date' => '2026-01-15', 'registration_fee' => 25000]);
            $marEvent = $this->makeEvent($community, ['title' => 'Event Maret', 'event_date' => '2026-03-10', 'registration_fee' => 60000]);

            $uJan = User::factory()->create();
            $pJan = $this->makeParticipant($janEvent, $uJan, 'attended', $janDate);
            $this->makePayment($community, $pJan, $uJan, Payment::STATUS_APPROVED, '25000.00', Payment::PURPOSE_EVENT_REGISTRATION, $janDate, $janDate);
            $this->makeReport($reporter, $community, $community, $janDate);

            $uMar1 = User::factory()->create();
            $uMar2 = User::factory()->create();
            $pMar1 = $this->makeParticipant($marEvent, $uMar1, 'attended', $marDate);
            $pMar2 = $this->makeParticipant($marEvent, $uMar2, 'registered', $marDate);
            $this->makePayment($community, $pMar1, $uMar1, Payment::STATUS_APPROVED, '60000.00', Payment::PURPOSE_EVENT_REGISTRATION, $marDate, $marDate);
            $this->makeReport($reporter, $community, $community, $marDate);
            $this->makeReport(User::factory()->create(), $community, $community, $marDate);

            $janStats = $this->service->getCommunityStats($community, ProviderStatsService::PERIOD_CUSTOM, '2026-01-01', '2026-01-31');
            $this->assertSame(1, $janStats['summary']['events_count']);
            $this->assertSame(1, $janStats['summary']['registrants_count']);
            $this->assertSame(1, $janStats['summary']['attended_count']);
            $this->assertSame(1, $janStats['summary']['reports_count']);
            $this->assertSame(25000, $janStats['summary']['gross_revenue']);

            $thisMonthStats = $this->service->getCommunityStats($community, ProviderStatsService::PERIOD_THIS_MONTH);
            $this->assertSame('2026-03-01', $thisMonthStats['period']['start_date']);
            $this->assertSame('2026-03-31', $thisMonthStats['period']['end_date']);
            $this->assertSame(1, $thisMonthStats['summary']['events_count']);
            $this->assertSame(2, $thisMonthStats['summary']['registrants_count']);
            $this->assertSame(1, $thisMonthStats['summary']['attended_count']);
            $this->assertSame(2, $thisMonthStats['summary']['reports_count']);
            $this->assertSame(60000, $thisMonthStats['summary']['gross_revenue']);

            $allStats = $this->service->getCommunityStats($community, ProviderStatsService::PERIOD_ALL);
            $this->assertSame(2, $allStats['summary']['events_count']);
            $this->assertSame(3, $allStats['summary']['registrants_count']);
            $this->assertSame(2, $allStats['summary']['attended_count']);
            $this->assertSame(3, $allStats['summary']['reports_count']);
            $this->assertSame(85000, $allStats['summary']['gross_revenue']);

            $this->expectException(InvalidArgumentException::class);
            $this->service->getCommunityStats($community, ProviderStatsService::PERIOD_CUSTOM, '2026-04-01', '2026-03-01');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_jumlah_laporan_komunitas_hanya_menghitung_laporan_terhadap_komunitas_target(): void
    {
        $communityA = $this->makeCommunity(name: 'Target');
        $communityB = $this->makeCommunity(name: 'Lain');
        $reporter = User::factory()->create();
        $participantUser = User::factory()->create();

        // 2 laporan valid terhadap Community A
        $this->makeReport($reporter, $communityA, $communityA);
        $this->makeReport($participantUser, $communityA, $communityA);

        // Laporan terhadap User dengan community_id = A (konteks komunitas) tidak boleh ikut dihitung sebagai laporan komunitas A
        $this->makeReport($reporter, $participantUser, $communityA);

        // Laporan terhadap Community B tidak boleh ikut terhitung
        $this->makeReport($reporter, $communityB, $communityB);

        $stats = $this->service->getCommunityStats($communityA);

        $this->assertSame(2, $stats['summary']['reports_count']);
    }

    public function test_service_bersifat_read_only_tidak_memodifikasi_data_database(): void
    {
        $community = $this->makeCommunity();
        $event = $this->makeEvent($community, ['registration_fee' => 45000]);
        $user = User::factory()->create();
        $participant = $this->makeParticipant($event, $user, 'attended');
        $payment = $this->makePayment($community, $participant, $user, Payment::STATUS_APPROVED, '45000.00', Payment::PURPOSE_EVENT_REGISTRATION, Carbon::now());
        $this->makeReport($user, $community, $community);

        $beforePaymentsCount = DB::table('payments')->count();
        $beforeEventsCount = DB::table('events')->count();
        $beforeParticipantsCount = DB::table('participants')->count();
        $beforeReportsCount = DB::table('reports')->count();
        $beforeAmount = DB::table('payments')->where('id', $payment->id)->value('amount');

        $this->service->getCommunityStats($community);

        $this->assertSame($beforePaymentsCount, DB::table('payments')->count());
        $this->assertSame($beforeEventsCount, DB::table('events')->count());
        $this->assertSame($beforeParticipantsCount, DB::table('participants')->count());
        $this->assertSame($beforeReportsCount, DB::table('reports')->count());
        $this->assertSame($beforeAmount, DB::table('payments')->where('id', $payment->id)->value('amount'));
    }
}
