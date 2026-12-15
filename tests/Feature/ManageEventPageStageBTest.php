<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ManageEventPageStageBTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeOwner(string $name = 'Pemilik'): User
    {
        return User::factory()->create([
            'name' => $name,
            'role' => 'community_owner',
            'is_active' => true,
        ]);
    }

    private function makeCommunity(User $owner): Community
    {
        return Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas ' . uniqid(),
            'slug' => 'komunitas-' . uniqid(),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);
    }

    private function makeEvent(Community $community, array $attributes = []): Event
    {
        return Event::create(array_merge([
            'community_id' => $community->id,
            'title' => 'Event ' . uniqid(),
            'slug' => 'event-' . uniqid(),
            'type' => 'gathering',
            'event_date' => '2026-12-20',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WIB',
            'location' => 'Stadion Utama',
            'capacity' => 10,
            'registration_fee' => 50000,
            'status' => 'published',
            'is_active' => true,
            'participants_count' => 0,
            'points_reward' => 0,
        ], $attributes));
    }

    private function makeParticipant(User $user, Event $event, array $attributes = []): Participant
    {
        return Participant::create(array_merge([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'waiting_payment',
            'registered_at' => now(),
        ], $attributes));
    }

    private function makePayment(User $payer, Community $community, Participant $participant, array $attributes = []): Payment
    {
        $payment = new Payment();
        $payment->forceFill(array_merge([
            'purpose' => Payment::PURPOSE_EVENT_REGISTRATION,
            'method' => Payment::METHOD_VIRTUAL_ACCOUNT,
            'status' => Payment::STATUS_AWAITING_PROOF,
            'payer_id' => $payer->id,
            'participant_id' => $participant->id,
            'community_id' => $community->id,
            'amount' => 50000,
            'expires_at' => now()->addDay(),
            'proof_attempts' => 0,
        ], $attributes));
        $payment->save();

        return $payment;
    }

    public function test_payment_deadline_shown_and_expired_payment_releases_slot_without_approve_action(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:01', 'Asia/Jakarta'));
        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community);
        $payer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $registeredAt = Carbon::parse('2026-12-12 10:00:00', 'Asia/Jakarta');
        $participant = $this->makeParticipant($payer, $event, ['registered_at' => $registeredAt]);
        $payment = $this->makePayment($payer, $community, $participant, [
            'expires_at' => $registeredAt->copy()->addHours(24),
        ]);

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));

        $response->assertOk()
            ->assertSee('Kedaluwarsa')
            ->assertSee('Waktu pembayaran habis, slot sudah dilepas.')
            ->assertDontSee(route('penyedia-komunitas.pembayaran.approve', $payment), false);
        $this->assertSame(Payment::STATUS_EXPIRED, $payment->fresh()->status);
        $this->assertSame('cancelled', $participant->fresh()->status);
        $this->assertNotNull($participant->fresh()->cancelled_at);
    }

    public function test_waiting_payment_displays_deadline_and_remaining_time_from_controller_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community);
        $payer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $participant = $this->makeParticipant($payer, $event, ['registered_at' => now()]);
        $this->makePayment($payer, $community, $participant, ['expires_at' => now()->addHours(24)]);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertOk()
            ->assertSee('Batas pembayaran:')
            ->assertSee('14 Des 2026, 10:00 WIB')
            ->assertSee('Sisa 24 jam');
    }

    public function test_over_capacity_hides_approve_action_and_backend_quota_error_is_rendered_unchanged(): void
    {
        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community, ['capacity' => 1]);
        $payer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $participant = $this->makeParticipant($payer, $event, ['status' => 'waiting_payment']);
        $this->makeParticipant($otherUser, $event, ['status' => 'registered']);
        $payment = $this->makePayment($payer, $community, $participant, [
            'status' => Payment::STATUS_PROOF_UPLOADED,
            'proof_uploaded_at' => now(),
            'proof_attempts' => 1,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertOk()
            ->assertSee('Kuota penuh.')
            ->assertDontSee(route('penyedia-komunitas.pembayaran.approve', $payment), false);

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.pembayaran.approve', $payment), ['return_event_id' => (string) $event->id])
            ->assertRedirect(route('penyedia-komunitas.events.show', $event))
            ->assertSessionHasErrors(['payment' => 'Kuota penuh.']);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertOk()
            ->assertSee('Kuota penuh.');
    }

    public function test_block_action_is_available_until_blocked_then_shows_deadline(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community, ['registration_fee' => 0]);
        $participantUser = User::factory()->create(['name' => 'Peserta Event', 'role' => 'user', 'is_active' => true]);
        $participant = $this->makeParticipant($participantUser, $event, ['status' => 'registered']);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertOk()
            ->assertSee('Lihat profil')
            ->assertDontSee('Blokir 1 hari');

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.peserta.profil.show', [
                'user' => $participantUser->id,
                'event' => $event->id,
                'participant' => $participant->id,
            ]))
            ->assertOk()
            ->assertSee('Blokir 1 hari')
            ->assertSee(route('penyedia-komunitas.events.participants.block', [$event, $participant]), false);

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.events.participants.block', [$event, $participant]))
            ->assertSessionHas('success');

        $block = CommunityBlock::query()
            ->where('community_id', $community->id)
            ->where('user_id', $participantUser->id)
            ->firstOrFail();

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertOk()
            ->assertSee('Diblokir sampai ' . $block->blockedUntilFormatted() . ' WIB')
            ->assertDontSee('Blokir 1 hari');

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.peserta.profil.show', [
                'user' => $participantUser->id,
                'event' => $event->id,
                'participant' => $participant->id,
            ]))
            ->assertOk()
            ->assertSee('Diblokir sampai ' . $block->blockedUntilFormatted() . ' WIB')
            ->assertDontSee('Blokir 1 hari');
    }

    public function test_legacy_permanent_block_is_labeled_without_deadline(): void
    {
        $owner = $this->makeOwner();
        $community = $this->makeCommunity($owner);
        $event = $this->makeEvent($community, ['registration_fee' => 0]);
        $participantUser = User::factory()->create(['name' => 'Peserta Terblokir Lama', 'role' => 'user', 'is_active' => true]);
        $participant = $this->makeParticipant($participantUser, $event, ['status' => 'registered']);

        $block = new CommunityBlock();
        $block->forceFill([
            'community_id' => $community->id,
            'user_id' => $participantUser->id,
            'blocked_by' => $owner->id,
            'reason' => 'Blokir lama',
            'blocked_until' => null,
        ])->save();

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertOk()
            ->assertSee('Diblokir tanpa batas waktu (blokir lama).')
            ->assertDontSee('Blokir 1 hari')
            ->assertSee('Peserta Terblokir Lama');
    }

    public function test_another_provider_cannot_view_or_block_participant(): void
    {
        $owner = $this->makeOwner('Pemilik Asli');
        $community = $this->makeCommunity($owner);
        $otherOwner = $this->makeOwner('Pemilik Lain');
        $event = $this->makeEvent($community, ['registration_fee' => 0]);
        $participantUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $participant = $this->makeParticipant($participantUser, $event, ['status' => 'registered']);

        $this->actingAs($otherOwner)
            ->get(route('penyedia-komunitas.events.show', $event))
            ->assertForbidden();

        $this->actingAs($otherOwner)
            ->post(route('penyedia-komunitas.events.participants.block', [$event, $participant]))
            ->assertForbidden();
    }
}
