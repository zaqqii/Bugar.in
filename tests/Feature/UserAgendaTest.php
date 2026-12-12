<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserAgendaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_agenda_prepares_full_event_paid_event_schedule_and_preserves_history(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 10, 0, 0, 'Asia/Jakarta'));

        $owner = User::factory()->create(['role' => 'community_owner']);
        $user = User::factory()->create(['role' => 'user']);
        $otherUser = User::factory()->create(['role' => 'user']);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Agenda Test',
            'slug' => 'komunitas-agenda-test-' . Str::random(5),
            'sport_category' => 'running',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        // 1. Full event
        $fullEvent = Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Event Kapasitas Penuh',
            'slug' => 'event-penuh-' . Str::random(5),
            'type' => 'fun_run',
            'event_date' => '2026-12-15',
            'start_time' => '06:00:00',
            'end_time' => '09:00:00',
            'location' => 'GBK',
            'capacity' => 1,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
        ]);
        Participant::create([
            'user_id' => $otherUser->id,
            'participatable_type' => Event::class,
            'participatable_id' => $fullEvent->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // 2. Paid event with user waiting_payment
        $paidEvent = Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Event Berbayar Half Marathon',
            'slug' => 'event-berbayar-' . Str::random(5),
            'type' => 'tournament',
            'event_date' => '2026-12-16',
            'start_time' => '05:30:00',
            'end_time' => '10:00:00',
            'location' => 'Monas',
            'capacity' => 100,
            'registration_fee' => 75000,
            'status' => 'published',
            'is_active' => true,
        ]);
        $paidParticipant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $paidEvent->id,
            'status' => 'waiting_payment',
            'registered_at' => now(),
        ]);
        $payment = new Payment();
        $payment->forceFill([
            'purpose' => Payment::PURPOSE_EVENT_REGISTRATION,
            'payer_id' => $user->id,
            'participant_id' => $paidParticipant->id,
            'community_id' => $community->id,
            'amount' => 75000,
            'method' => Payment::METHOD_QRIS,
            'status' => Payment::STATUS_AWAITING_PROOF,
            'expires_at' => now()->addHours(2),
        ])->save();

        // 3. Full schedule on Beranda
        $fullSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Latihan Rutin Penuh',
            'date' => '2026-12-15',
            'start_time' => '18:00:00',
            'end_time' => '19:30:00',
            'location' => 'Senayan',
            'maps_url' => 'https://maps.google.com/?q=Senayan',
            'capacity' => 1,
            'status' => 'upcoming',
            'is_active' => true,
        ]);
        Participant::create([
            'user_id' => $otherUser->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $fullSchedule->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // 4. Past attended schedule (history must still appear)
        $pastSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Riwayat Latihan Kemarin',
            'date' => '2026-12-09',
            'start_time' => '06:00:00',
            'end_time' => '07:30:00',
            'location' => 'Taman Suropati',
            'capacity' => 20,
            'status' => 'completed',
            'is_active' => true,
        ]);
        $pastParticipant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $pastSchedule->id,
            'status' => 'attended',
            'registered_at' => now()->subDays(3),
        ]);
        Attendance::create([
            'participant_id' => $pastParticipant->id,
            'user_id' => $user->id,
            'verified_by' => $owner->id,
            'check_in_at' => now()->subDays(2),
            'method' => 'qr_scan',
            'points_awarded' => 10,
        ]);

        $response = $this->actingAs($user)->get(route('user.dashboard'));

        $response->assertOk();

        // Check controller-prepared agendaItems
        $agendaItems = $response->viewData('agendaItems');
        $fullEventItem = $agendaItems->firstWhere('id', 'event-' . $fullEvent->id);
        $paidEventItem = $agendaItems->firstWhere('id', 'event-' . $paidEvent->id);
        $fullScheduleItem = $agendaItems->firstWhere('id', 'schedule-' . $fullSchedule->id);

        $this->assertTrue($fullEventItem['is_full']);
        $this->assertSame('event', $paidEventItem['kind']);
        $this->assertTrue($paidEventItem['is_paid']);
        $this->assertSame('Rp 75.000', $paidEventItem['fee_formatted']);
        $this->assertSame('Menunggu Pembayaran', $paidEventItem['payment_status_label']);
        $this->assertSame(route('user.payments.show', $paidParticipant->id), $paidEventItem['payment_url']);
        $this->assertTrue($fullScheduleItem['is_full']);

        // Check rendered HTML: paid price, disabled Penuh button, community detail link, grouping, and history
        $response->assertSee('Rp 75.000');
        $response->assertSee('Penuh');
        $response->assertSee('Lihat Detail');
        $response->assertSee('agendaGroupedUpcoming', false);
        $response->assertSee('Riwayat Latihan Kemarin');
        $response->assertSee(route('user.communities.show', $community->id));
    }
}
