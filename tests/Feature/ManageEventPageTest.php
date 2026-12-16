<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageEventPageTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'User ' . uniqid(),
            'email' => 'user_' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'role' => 'community_owner',
            'total_points' => 0,
            'is_active' => true,
        ], $attributes));
        $user->save();

        return $user;
    }

    private function createCommunity(User $owner): Community
    {
        $community = new Community();
        $community->forceFill([
            'owner_id' => $owner->id,
            'name' => 'Komunitas ' . uniqid(),
            'slug' => 'komunitas-' . uniqid(),
            'sport_category' => 'running',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
            'followers_count' => 0,
            'members_count' => 0,
            'average_rating' => 0.00,
            'ratings_count' => 0,
        ]);
        $community->save();

        return $community;
    }

    private function createEvent(Community $community, array $attributes = []): Event
    {
        $event = new Event();
        $event->forceFill(array_merge([
            'community_id' => $community->id,
            'title' => 'Event ' . uniqid(),
            'slug' => 'event-' . uniqid(),
            'type' => 'gathering',
            'sport_category' => $community->sport_category,
            'location' => 'Stadion Utama',
            'event_date' => '2026-12-20',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WIB',
            'capacity' => 50,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
            'participants_count' => 0,
            'points_reward' => 0,
        ], $attributes));
        $event->save();

        return $event;
    }

    private function createParticipant(User $user, Event $event, array $attributes = []): Participant
    {
        $participant = new Participant();
        $participant->forceFill(array_merge([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now(),
        ], $attributes));
        $participant->save();

        return $participant;
    }

    public function test_event_list_has_one_manage_action_and_detail_exposes_existing_management_actions(): void
    {
        $owner = $this->createUser();
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        $list = $this->actingAs($owner)->get(route('penyedia-komunitas.events.index'));
        $list->assertOk();
        $this->assertSame(1, substr_count($list->getContent(), 'Kelola Event <span aria-hidden="true">'));

        $detail = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $detail->assertOk()
            ->assertSee('Tindakan untuk event ini')
            ->assertSee(route('penyedia-komunitas.events.edit', $event), false)
            ->assertSee(route('penyedia-komunitas.events.close-registration', $event), false)
            ->assertSee(route('penyedia-komunitas.events.cancel', $event), false)
            ->assertSee(route('penyedia-komunitas.events.destroy', $event), false);
    }

    public function test_paid_event_shows_proof_review_actions_only_for_active_waiting_payment_participant(): void
    {
        $owner = $this->createUser();
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community, ['registration_fee' => 75000]);
        $payer = $this->createUser(['role' => 'user', 'name' => 'Rani Peserta']);
        $participant = $this->createParticipant($payer, $event, ['status' => 'waiting_payment']);

        $payment = new Payment();
        $payment->forceFill([
            'purpose' => Payment::PURPOSE_EVENT_REGISTRATION,
            'method' => Payment::METHOD_VIRTUAL_ACCOUNT,
            'status' => Payment::STATUS_PROOF_UPLOADED,
            'payer_id' => $payer->id,
            'participant_id' => $participant->id,
            'community_id' => $community->id,
            'amount' => 75000,
            'destination_bank' => 'Bank Contoh',
            'destination_account' => '1234567890',
            'destination_name' => 'Komunitas Contoh',
            'proof_path' => 'payments/test/bukti.jpg',
            'proof_uploaded_at' => now(),
            'proof_attempts' => 1,
            'sender_name' => 'Rani Peserta',
            'transferred_at' => now(),
        ]);
        $payment->save();

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $response->assertOk()
            ->assertSee('Biaya Pendaftaran')
            ->assertSee('Bukti diunggah')
            ->assertSee('Rani Peserta')
            ->assertSee('1234567890')
            ->assertSee(route('payments.proof', $payment), false)
            ->assertSee(route('penyedia-komunitas.pembayaran.approve', $payment), false)
            ->assertSee(route('penyedia-komunitas.pembayaran.reject', $payment), false)
            ->assertSee('minlength="10"', false)
            ->assertSee('isSubmitting = true', false);
    }

    public function test_free_event_does_not_render_payment_review_section(): void
    {
        $owner = $this->createUser();
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community, ['registration_fee' => 0]);

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $response->assertOk()
            ->assertSee('Biaya Pendaftaran')
            ->assertSee('Gratis')
            ->assertDontSee('Bukti diunggah')
            ->assertDontSee(route('penyedia-komunitas.pembayaran.approve', 1), false);
    }
}
