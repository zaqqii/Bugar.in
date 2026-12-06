<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventParticipantsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Helper Pembuatan Data Uji (Model::forceFill + save untuk konsistensi)
    // =========================================================================

    private function createUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'User ' . uniqid(),
            'email' => 'user_' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
            'total_points' => 0,
            'is_active' => true,
        ], $attributes));
        $user->save();

        return $user;
    }

    private function createCommunity(User $owner, array $attributes = []): Community
    {
        $community = new Community();
        $community->forceFill(array_merge([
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
        ], $attributes));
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
            'event_date' => '2026-12-01',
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

    // =========================================================================
    // METODE UJI (1 - 7)
    // =========================================================================

    /**
     * 1. Pemilik komunitas dapat melihat halaman peserta event dan melihat nama peserta.
     */
    public function test_owner_can_view_event_participants_page_and_see_participant_name(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community, ['title' => 'Fun Run Bugar 2026']);

        $participantUser = $this->createUser(['name' => 'Budi Santoso']);
        $this->createParticipant($participantUser, $event, ['status' => 'registered']);

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));

        $response->assertStatus(200);
        $response->assertSee('Fun Run Bugar 2026');
        $response->assertSee('Budi Santoso');
    }

    /**
     * 2. Halaman tidak mengekspos email atau data sensitif peserta.
     */
    public function test_page_does_not_expose_participant_email_or_sensitive_data(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        $sensitiveEmail = 'budi.rahasia.privasi@example.com';
        $participantUser = $this->createUser([
            'name' => 'Budi Rahasia',
            'email' => $sensitiveEmail,
        ]);
        $this->createParticipant($participantUser, $event, ['status' => 'registered']);

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));

        $response->assertStatus(200);
        $response->assertSee('Budi Rahasia');
        $response->assertDontSee($sensitiveEmail);
    }

    /**
     * 3. Penyedia komunitas lain tidak memiliki hak akses (HTTP 403).
     */
    public function test_unauthorized_provider_is_denied(): void
    {
        $ownerA = $this->createUser(['role' => 'community_owner']);
        $communityA = $this->createCommunity($ownerA);
        $eventA = $this->createEvent($communityA);

        $ownerB = $this->createUser(['role' => 'community_owner']);
        $this->createCommunity($ownerB);

        $response = $this->actingAs($ownerB)->get(route('penyedia-komunitas.events.show', $eventA));

        $response->assertStatus(403);
    }

    /**
     * 4. Filter status menyaring peserta dengan benar dan mengabaikan status tidak dikenal.
     */
    public function test_status_filter_filters_participants_and_ignores_unknown_status(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        $userRegistered = $this->createUser(['name' => 'Peserta Registered']);
        $this->createParticipant($userRegistered, $event, ['status' => 'registered']);

        $userAttended = $this->createUser(['name' => 'Peserta Attended']);
        $this->createParticipant($userAttended, $event, ['status' => 'attended']);

        // Filter status=registered: hanya menampilkan Peserta Registered
        $responseReg = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', [$event, 'status' => 'registered']));
        $responseReg->assertStatus(200);
        $responseReg->assertSee('Peserta Registered');
        $responseReg->assertDontSee('Peserta Attended');

        // Filter status=attended: hanya menampilkan Peserta Attended
        $responseAtt = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', [$event, 'status' => 'attended']));
        $responseAtt->assertStatus(200);
        $responseAtt->assertSee('Peserta Attended');
        $responseAtt->assertDontSee('Peserta Registered');

        // Filter status asing (unknown): diabaikan, menampilkan semua peserta
        $responseUnknown = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', [$event, 'status' => 'invalid_status_xyz']));
        $responseUnknown->assertStatus(200);
        $responseUnknown->assertSee('Peserta Registered');
        $responseUnknown->assertSee('Peserta Attended');
    }

    /**
     * 5. Paginasi menampilkan 20 peserta pada halaman 1 dan 5 peserta pada halaman 2.
     */
    public function test_pagination_shows_20_on_page_1_and_5_on_page_2(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        for ($i = 1; $i <= 25; $i++) {
            $user = $this->createUser(['name' => 'Peserta ' . str_pad((string)$i, 2, '0', STR_PAD_LEFT)]);
            $this->createParticipant($user, $event, [
                'status' => 'registered',
                'registered_at' => Carbon::now()->subMinutes(25 - $i),
            ]);
        }

        // Halaman 1
        $responseP1 = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $responseP1->assertStatus(200);
        $participantsP1 = $responseP1->viewData('participants');
        $this->assertCount(20, $participantsP1);
        $this->assertEquals(25, $participantsP1->total());

        // Halaman 2
        $responseP2 = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', [$event, 'page' => 2]));
        $responseP2->assertStatus(200);
        $participantsP2 = $responseP2->viewData('participants');
        $this->assertCount(5, $participantsP2);
    }

    /**
     * 6. Keterlihatan tombol aksi sesuai status peserta (registered, no_show, attended, waiting_payment).
     */
    public function test_action_buttons_visibility_by_participant_status(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        // Peserta 1: registered
        $userReg = $this->createUser(['name' => 'User Registered Aksi']);
        $this->createParticipant($userReg, $event, ['status' => 'registered']);

        // Peserta 2: no_show
        $userNoShow = $this->createUser(['name' => 'User NoShow Aksi']);
        $this->createParticipant($userNoShow, $event, ['status' => 'no_show']);

        // Peserta 3: attended
        $userAtt = $this->createUser(['name' => 'User Attended Aksi']);
        $this->createParticipant($userAtt, $event, ['status' => 'attended']);

        // Peserta 4: waiting_payment
        $userWaitPay = $this->createUser(['name' => 'User WaitPay Aksi']);
        $this->createParticipant($userWaitPay, $event, ['status' => 'waiting_payment']);

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $response->assertStatus(200);

        // Tombol dan teks aksi yang seharusnya ada
        $response->assertSee('Hadir');
        $response->assertSee('Tidak Hadir');
        $response->assertSee('Koreksi Hadir');
        $response->assertSee('Sudah Hadir');
        $response->assertSee('Menunggu pembayaran');
    }

    /**
     * 7. Pengguna yang belum login dialihkan ke halaman login.
     */
    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        $response = $this->get(route('penyedia-komunitas.events.show', $event));

        $response->assertRedirect(route('auth.user.login'));
    }
}
