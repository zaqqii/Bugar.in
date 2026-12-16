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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProviderStatsPageTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'user', array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'password' => Hash::make('password123'),
            'is_active' => true,
        ], $overrides));
    }

    private function makeCommunity(User $owner, array $overrides = []): Community
    {
        return Community::create(array_merge([
            'owner_id' => $owner->id,
            'name' => 'Komunitas ' . Str::random(5),
            'slug' => 'komunitas-' . Str::lower(Str::random(8)),
            'sport_category' => 'lari',
            'city' => 'Jakarta',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ], $overrides));
    }

    private function makeEvent(Community $community, array $overrides = []): Event
    {
        return Event::create(array_merge([
            'community_id' => $community->id,
            'title' => 'Event ' . Str::random(5),
            'slug' => 'event-' . Str::lower(Str::random(8)),
            'location' => 'GBK Senayan',
            'event_date' => '2026-03-10',
            'start_time' => '07:00:00',
            'end_time' => '09:00:00',
            'registration_fee' => 50000,
            'status' => 'published',
            'is_active' => true,
        ], $overrides));
    }

    private function makeParticipant(Event $event, User $user, string $status = 'registered', ?Carbon $registeredAt = null): Participant
    {
        return Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => $status,
            'qr_code' => 'QR-' . Str::upper(Str::random(10)),
            'registered_at' => $registeredAt ?? Carbon::parse('2026-03-10 08:00:00'),
        ]);
    }

    private function makeApprovedPayment(
        Community $community,
        Participant $participant,
        User $payer,
        string $amount,
        Carbon $reviewedAt
    ): Payment {
        $payment = new Payment();
        $payment->purpose = Payment::PURPOSE_EVENT_REGISTRATION;
        $payment->method = Payment::METHOD_QRIS;
        $payment->status = Payment::STATUS_APPROVED;
        $payment->payer_id = $payer->id;
        $payment->participant_id = $participant->id;
        $payment->community_id = $community->id;
        $payment->amount = $amount;
        $payment->proof_attempts = 1;
        $payment->reviewed_at = $reviewedAt;
        $payment->created_at = $reviewedAt;
        $payment->updated_at = $reviewedAt;
        $payment->save();

        return $payment;
    }

    private function makeCommunityReport(User $reporter, Community $community, Carbon $createdAt): Report
    {
        $report = new Report();
        $report->reporter_id = $reporter->id;
        $report->reportable_type = Community::class;
        $report->reportable_id = $community->id;
        $report->community_id = $community->id;
        $report->reason = 'Pelanggaran aturan';
        $report->description = 'Deskripsi laporan terhadap komunitas.';
        $report->status = 'pending';
        $report->created_at = $createdAt;
        $report->updated_at = $createdAt;
        $report->save();

        return $report;
    }

    public function test_halaman_statistik_hanya_dapat_diakses_oleh_pemilik_komunitas(): void
    {
        $owner = $this->makeUser('community_owner');
        $this->makeCommunity($owner);
        $regularUser = $this->makeUser('user');
        $admin = $this->makeUser('admin');

        $url = route('penyedia-komunitas.statistik.index');

        // Tamu diarahkan ke login
        $this->get($url)->assertRedirect();

        // User biasa dan admin ditolak dengan 403 Forbidden oleh middleware community_owner
        $this->actingAs($regularUser)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertForbidden();

        // Pemilik komunitas mendapat 200 OK
        $this->actingAs($owner)->get($url)->assertOk();
    }

    public function test_isolasi_komunitas_penyedia_hanya_melihat_statistik_miliknya_sendiri(): void
    {
        $ownerA = $this->makeUser('community_owner');
        $ownerB = $this->makeUser('community_owner');
        $communityA = $this->makeCommunity($ownerA, ['name' => 'Komunitas Alpha']);
        $communityB = $this->makeCommunity($ownerB, ['name' => 'Komunitas Beta']);

        $date = Carbon::parse('2026-03-10 09:00:00');
        $eventA = $this->makeEvent($communityA, ['title' => 'Lari Alpha', 'registration_fee' => 25000]);
        $eventB = $this->makeEvent($communityB, ['title' => 'Lari Beta Rahasia', 'registration_fee' => 88000]);

        $payerA = $this->makeUser('user');
        $partA = $this->makeParticipant($eventA, $payerA, 'attended', $date);
        $this->makeApprovedPayment($communityA, $partA, $payerA, '25000.00', $date);

        $payerB = $this->makeUser('user');
        $partB = $this->makeParticipant($eventB, $payerB, 'attended', $date);
        $this->makeApprovedPayment($communityB, $partB, $payerB, '88000.00', $date);
        $this->makeCommunityReport($payerB, $communityB, $date);

        $this->actingAs($ownerA)
            ->get(route('penyedia-komunitas.statistik.index'))
            ->assertOk()
            ->assertSee('Komunitas Alpha')
            ->assertSee('Lari Alpha')
            ->assertSee('Rp 25.000')
            ->assertDontSee('Komunitas Beta')
            ->assertDontSee('Lari Beta Rahasia')
            ->assertDontSee('Rp 88.000');
    }

    public function test_dashboard_dan_halaman_statistik_tidak_memuat_teks_atau_elemen_rating(): void
    {
        $owner = $this->makeUser('community_owner');
        $this->makeCommunity($owner, [
            'name' => 'Komunitas Bersih',
            'average_rating' => 4.8,
            'ratings_count' => 12,
        ]);

        $dashboardResponse = $this->actingAs($owner)
            ->get(route('penyedia-komunitas.dashboard'));

        $dashboardResponse->assertOk()
            ->assertDontSee('Rating Komunitas')
            ->assertDontSee('Rating')
            ->assertDontSee('rating')
            ->assertDontSee('ulasan');

        $dashboardStats = $dashboardResponse->viewData('stats');
        $this->assertArrayNotHasKey('average_rating', $dashboardStats);
        $this->assertArrayNotHasKey('ratings_count', $dashboardStats);

        $statistikResponse = $this->actingAs($owner)
            ->get(route('penyedia-komunitas.statistik.index'));

        $statistikResponse->assertOk()
            ->assertDontSee('Rating')
            ->assertDontSee('rating')
            ->assertDontSee('Halaman ini sedang disiapkan');
    }

    public function test_angka_di_halaman_statistik_dan_dashboard_sama_persis_dengan_provider_stats_service(): void
    {
        $owner = $this->makeUser('community_owner');
        $community = $this->makeCommunity($owner, ['name' => 'Komunitas Runner']);

        $janDate = Carbon::parse('2026-01-15 09:00:00');
        $marDate = Carbon::parse('2026-03-10 09:00:00');

        $janEvent = $this->makeEvent($community, [
            'title' => 'Event Januari',
            'event_date' => '2026-01-15',
            'registration_fee' => 15555,
            'status' => 'completed',
        ]);
        $marEvent = $this->makeEvent($community, [
            'title' => 'Event Maret',
            'event_date' => '2026-03-10',
            'registration_fee' => 40000,
            'status' => 'published',
        ]);
        $cancelledEvent = $this->makeEvent($community, [
            'title' => 'Event Dibatalkan Maret',
            'event_date' => '2026-03-12',
            'registration_fee' => 30000,
            'status' => 'cancelled',
        ]);

        $u1 = $this->makeUser('user');
        $p1 = $this->makeParticipant($janEvent, $u1, 'attended', $janDate);
        $this->makeApprovedPayment($community, $p1, $u1, '15555.00', $janDate);
        $this->makeCommunityReport($u1, $community, $janDate);

        $u2 = $this->makeUser('user');
        $p2 = $this->makeParticipant($marEvent, $u2, 'attended', $marDate);
        $this->makeApprovedPayment($community, $p2, $u2, '40000.00', $marDate);

        $u3 = $this->makeUser('user');
        $p3 = $this->makeParticipant($cancelledEvent, $u3, 'registered', $marDate);
        $this->makeApprovedPayment($community, $p3, $u3, '30000.00', $marDate);
        $this->makeCommunityReport($u2, $community, $marDate);

        $service = app(ProviderStatsService::class);
        $expectedAll = $service->getCommunityStats($community, ProviderStatsService::PERIOD_ALL, null, null, $owner);
        $expectedJan = $service->getCommunityStats($community, ProviderStatsService::PERIOD_CUSTOM, '2026-01-01', '2026-01-31', $owner);

        // 1. Cek Dashboard (periode semua waktu) sama persis dengan ProviderStatsService
        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.dashboard'))
            ->assertOk()
            ->assertSee('Rp ' . number_format($expectedAll['summary']['provider_share'], 0, ',', '.'))
            ->assertSee('Rp ' . number_format($expectedAll['summary']['gross_revenue'], 0, ',', '.'))
            ->assertSee('Rp ' . number_format($expectedAll['summary']['platform_share'], 0, ',', '.'))
            ->assertSee((string) $expectedAll['summary']['reports_count'])
            ->assertSee((string) $expectedAll['summary']['attended_count']);

        // 2. Cek Halaman Statistik (semua waktu) termasuk catatan terpisah event dibatalkan & keterangan K4
        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.statistik.index'))
            ->assertOk()
            ->assertSee('Rp ' . number_format($expectedAll['summary']['gross_revenue'], 0, ',', '.'))
            ->assertSee('Rp ' . number_format($expectedAll['summary']['platform_share'], 0, ',', '.'))
            ->assertSee('Rp ' . number_format($expectedAll['summary']['provider_share'], 0, ',', '.'))
            ->assertSee('Event Dibatalkan Maret')
            ->assertSee('Rp 30.000')
            ->assertSee('di luar sistem');

        // 3. Cek Halaman Statistik dengan filter periode custom (Januari 2026 -> nominal ganjil Rp 15.555)
        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.statistik.index', [
                'period' => ProviderStatsService::PERIOD_CUSTOM,
                'start_date' => '2026-01-01',
                'end_date' => '2026-01-31',
            ]))
            ->assertOk()
            ->assertSee('Event Januari')
            ->assertDontSee('Event Maret')
            ->assertSee('Rp ' . number_format($expectedJan['summary']['gross_revenue'], 0, ',', '.'))
            ->assertSee('Rp ' . number_format($expectedJan['summary']['platform_share'], 0, ',', '.'))
            ->assertSee('Rp ' . number_format($expectedJan['summary']['provider_share'], 0, ',', '.'));
    }

    public function test_halaman_statistik_merender_aman_dengan_empty_state_saat_komunitas_kosong(): void
    {
        $ownerWithoutCommunity = $this->makeUser('community_owner');
        $this->actingAs($ownerWithoutCommunity)
            ->get(route('penyedia-komunitas.statistik.index'))
            ->assertOk()
            ->assertSee('Komunitas Belum Tersedia');

        $ownerEmpty = $this->makeUser('community_owner');
        $this->makeCommunity($ownerEmpty, ['name' => 'Komunitas Baru Kosong']);

        $this->actingAs($ownerEmpty)
            ->get(route('penyedia-komunitas.statistik.index'))
            ->assertOk()
            ->assertSee('Komunitas Baru Kosong')
            ->assertSee('Belum Ada Data Statistik');

        // Rentang tanggal terbalik tetap merender aman dengan pesan error filter
        $this->actingAs($ownerEmpty)
            ->get(route('penyedia-komunitas.statistik.index', [
                'period' => ProviderStatsService::PERIOD_CUSTOM,
                'start_date' => '2026-05-01',
                'end_date' => '2026-04-01',
            ]))
            ->assertOk()
            ->assertSee('Tanggal mulai tidak boleh lebih besar dari tanggal akhir.');
    }
}
