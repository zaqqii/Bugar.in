<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Report;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderReportFormTest extends TestCase
{
    use RefreshDatabase;

    private function createProvider(string $suffix): array
    {
        $owner = User::factory()->create([
            'name' => "Penyedia {$suffix}",
            'email' => "owner-{$suffix}@example.test",
            'role' => 'community_owner',
            'is_active' => true,
        ]);

        $community = new Community();
        $community->forceFill([
            'owner_id' => $owner->id,
            'name' => "Komunitas {$suffix}",
            'slug' => "komunitas-{$suffix}",
            'sport_category' => 'running',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
            'followers_count' => 0,
            'members_count' => 0,
            'average_rating' => 0,
            'ratings_count' => 0,
        ]);
        $community->save();

        return [$owner, $community];
    }

    private function createSchedule(Community $community, string $suffix): Schedule
    {
        $schedule = new Schedule();
        $schedule->forceFill([
            'community_id' => $community->id,
            'title' => "Latihan {$suffix}",
            'date' => now()->addDay()->toDateString(),
            'day_of_week' => strtolower(now()->addDay()->format('l')),
            'start_time' => '07:00:00',
            'end_time' => '08:30:00',
            'capacity' => 20,
            'status' => 'open',
            'is_active' => true,
        ]);
        $schedule->save();

        return $schedule;
    }

    private function createEvent(Community $community, string $suffix): Event
    {
        $event = new Event();
        $event->forceFill([
            'community_id' => $community->id,
            'title' => "Event {$suffix}",
            'slug' => "event-{$suffix}",
            'type' => 'gathering',
            'sport_category' => 'running',
            'location' => 'Lapangan Utama',
            'event_date' => now()->addDays(3)->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WIB',
            'capacity' => 30,
            'registration_fee' => 0,
            'status' => 'published',
            'participants_count' => 1,
            'points_reward' => 0,
            'is_active' => true,
        ]);
        $event->save();

        return $event;
    }

    private function createParticipant(User $user, Schedule|Event $activity, string $status = 'attended'): Participant
    {
        $participant = new Participant();
        $participant->forceFill([
            'user_id' => $user->id,
            'participatable_type' => $activity::class,
            'participatable_id' => $activity->id,
            'status' => $status,
            'registered_at' => now()->subDays(2),
        ]);
        $participant->save();

        return $participant;
    }

    public function test_owner_sees_report_and_profile_actions_on_schedule_and_event_lists(): void
    {
        [$owner, $community] = $this->createProvider('owner');
        $schedule = $this->createSchedule($community, 'jadwal');
        $event = $this->createEvent($community, 'event');
        $participantUser = User::factory()->create(['name' => 'Peserta Terlapor', 'role' => 'user']);
        $this->createParticipant($participantUser, $schedule);
        $this->createParticipant($participantUser, $event);

        $schedulePage = $this->actingAs($owner)->get(route('penyedia-komunitas.jadwal.show', $schedule));
        $schedulePage->assertOk()
            ->assertSee('Lihat profil')
            ->assertSee(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]), false);

        $eventPage = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $eventPage->assertOk()
            ->assertSee('Lihat profil')
            ->assertSee(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]), false);

        $profilePage = $this->actingAs($owner)->get(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]));
        $profilePage->assertOk()
            ->assertSee('Laporkan peserta')
            ->assertSee(route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]), false);
    }

    public function test_other_provider_regular_user_and_guest_cannot_open_another_community_participant_pages(): void
    {
        [$ownerA, $communityA] = $this->createProvider('a');
        $schedule = $this->createSchedule($communityA, 'a');
        $event = $this->createEvent($communityA, 'a');
        $participantUser = User::factory()->create(['role' => 'user']);
        $this->createParticipant($participantUser, $schedule);

        [$ownerB] = $this->createProvider('b');
        $this->actingAs($ownerB)->get(route('penyedia-komunitas.jadwal.show', $schedule))->assertForbidden();
        $this->actingAs($ownerB)->get(route('penyedia-komunitas.events.show', $event))->assertForbidden();
        $this->actingAs($ownerB)->get(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]))->assertForbidden();
        $this->actingAs($ownerB)->getJson(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]))->assertForbidden();

        $regularUser = User::factory()->create(['role' => 'user']);
        $this->actingAs($regularUser)->get(route('penyedia-komunitas.jadwal.show', $schedule))->assertForbidden();
        auth()->logout();
        $this->get(route('penyedia-komunitas.events.show', $event))->assertRedirect();
    }

    public function test_profile_payload_and_ui_do_not_expose_email_or_health_fields(): void
    {
        [$owner, $community] = $this->createProvider('profile');
        $schedule = $this->createSchedule($community, 'profile');
        $participantUser = User::factory()->create([
            'name' => 'Profil Peserta',
            'email' => 'rahasia-profil@example.test',
            'height_cm' => 180,
            'weight_kg' => 75,
            'role' => 'user',
        ]);
        $this->createParticipant($participantUser, $schedule);

        $response = $this->actingAs($owner)->getJson(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]));
        $response->assertOk()->assertJsonPath('name', 'Profil Peserta');
        $this->assertArrayNotHasKey('email', $response->json());
        $this->assertArrayNotHasKey('height_cm', $response->json());
        $this->assertArrayNotHasKey('weight_kg', $response->json());

        $profilePage = $this->actingAs($owner)->get(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]));
        $profilePage->assertOk()
            ->assertSee('Profil Peserta')
            ->assertSee('Ringkasan kehadiran di komunitas ini')
            ->assertSee('Laporkan peserta')
            ->assertSee(route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]), false)
            ->assertDontSee('rahasia-profil@example.test')
            ->assertDontSee('height_cm')
            ->assertDontSee('weight_kg');
    }

    public function test_invalid_report_values_reopen_form_with_backend_messages(): void
    {
        [$owner, $community] = $this->createProvider('validation');
        $schedule = $this->createSchedule($community, 'validation');
        $participantUser = User::factory()->create(['role' => 'user']);
        $this->createParticipant($participantUser, $schedule);

        $formPage = route('penyedia-komunitas.jadwal.show', $schedule);
        $response = $this->followingRedirects()->actingAs($owner)->from($formPage)->post(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]),
            [
                'report_target_user_id' => $participantUser->id,
                'report_target_name' => $participantUser->name,
                'reason' => 'Alasan yang tidak tersedia',
                'description' => 'Terlalu pendek',
            ]
        );

        $response->assertOk();
        $this->assertStringContainsString('reportErrorsVisible: true', $response->getContent());
        $response->assertSee('Alasan pelaporan tidak termasuk dalam daftar yang valid.')
            ->assertSee('Deskripsi minimal 15 karakter.')
            ->assertSee('Laporan akan ditinjau oleh admin. Identitas Anda tidak ditampilkan kepada peserta yang dilaporkan.');
    }

    public function test_report_form_submits_through_lap03_route_and_saves_community_context(): void
    {
        [$owner, $community] = $this->createProvider('submit');
        $schedule = $this->createSchedule($community, 'submit');
        $participantUser = User::factory()->create(['role' => 'user']);
        $this->createParticipant($participantUser, $schedule);

        $response = $this->actingAs($owner)->from(route('penyedia-komunitas.jadwal.show', $schedule))->post(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]),
            [
                'report_target_user_id' => $participantUser->id,
                'report_target_name' => $participantUser->name,
                'reason' => 'Lainnya',
                'description' => 'Kronologi yang cukup panjang untuk memenuhi batas minimal deskripsi laporan.',
            ]
        );

        $response->assertRedirect(route('penyedia-komunitas.laporan.index'));
        $this->assertDatabaseHas('reports', [
            'reporter_id' => $owner->id,
            'reportable_type' => User::class,
            'reportable_id' => $participantUser->id,
            'community_id' => $community->id,
            'reason' => 'Lainnya',
            'status' => 'pending',
        ]);
    }

    public function test_duplicate_report_message_is_returned_for_the_target_participant(): void
    {
        [$owner, $community] = $this->createProvider('duplicate');
        $schedule = $this->createSchedule($community, 'duplicate');
        $participantUser = User::factory()->create(['role' => 'user']);
        $this->createParticipant($participantUser, $schedule);

        $existingReport = new Report([
            'reporter_id' => $owner->id,
            'reportable_type' => User::class,
            'reportable_id' => $participantUser->id,
            'reason' => 'Lainnya',
            'description' => 'Laporan terdahulu yang masih terbuka untuk peserta ini.',
            'status' => 'pending',
        ]);
        $existingReport->community_id = $community->id;
        $existingReport->save();

        $formPage = route('penyedia-komunitas.jadwal.show', $schedule);
        $response = $this->followingRedirects()->actingAs($owner)->from($formPage)->post(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]),
            [
                'report_target_user_id' => $participantUser->id,
                'report_target_name' => $participantUser->name,
                'reason' => 'Lainnya',
                'description' => 'Laporan tambahan dengan kronologi yang memenuhi batas minimal karakter.',
            ]
        );

        $response->assertOk()
            ->assertSee('Sudah ada laporan terbuka untuk peserta ini pada komunitas Anda.')
            ->assertSee('Laporan Peserta');
    }
}
