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

    public function test_owner_sees_report_and_profile_actions_on_schedule_and_event_participant_lists(): void
    {
        [$owner, $community] = $this->createProvider('lap04-owner');
        $schedule = $this->createSchedule($community, 'lap04');
        $event = $this->createEvent($community, 'lap04');
        $participantUser = User::factory()->create([
            'name' => 'Peserta Terlapor',
            'email' => 'peserta-private@example.test',
            'role' => 'user',
        ]);
        $this->createParticipant($participantUser, $schedule);
        $this->createParticipant($participantUser, $event);

        $schedulePage = $this->actingAs($owner)->get(route('penyedia-komunitas.jadwal.show', $schedule));
        $schedulePage->assertOk()
            ->assertSee('Lihat profil')
            ->assertSee('Laporkan')
            ->assertSee(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]), false)
            ->assertSee(route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]), false);

        $eventPage = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $eventPage->assertOk()
            ->assertSee('Lihat profil')
            ->assertSee('Laporkan')
            ->assertSee(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]), false)
            ->assertSee(route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]), false);
    }

    public function test_other_provider_regular_user_and_guest_cannot_open_provider_participant_page(): void
    {
        [$ownerA, $communityA] = $this->createProvider('lap04-a');
        $schedule = $this->createSchedule($communityA, 'lap04-a');
        $event = $this->createEvent($communityA, 'lap04-a');

        [$ownerB] = $this->createProvider('lap04-b');
        $otherProviderSchedule = $this->actingAs($ownerB)->get(route('penyedia-komunitas.jadwal.show', $schedule));
        $otherProviderEvent = $this->actingAs($ownerB)->get(route('penyedia-komunitas.events.show', $event));
        $this->assertSame(403, $otherProviderSchedule->status());
        $this->assertSame(403, $otherProviderEvent->status());
        $foreignParticipant = User::factory()->create(['role' => 'user']);
        $this->createParticipant($foreignParticipant, $schedule);
        $this->actingAs($ownerB)
            ->get(route('penyedia-komunitas.peserta.profil.show', ['user' => $foreignParticipant->id]))
            ->assertForbidden();

        $regularUser = User::factory()->create(['role' => 'user']);
        $this->actingAs($regularUser)->get(route('penyedia-komunitas.jadwal.show', $schedule))->assertStatus(403);
        auth()->logout();
        $this->get(route('penyedia-komunitas.events.show', $event))->assertRedirect();
    }

    public function test_participant_profile_ui_uses_only_backend_profile_fields_without_private_data(): void
    {
        [$owner, $community] = $this->createProvider('lap04-profile');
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
        $profile = $response->json();
        $this->assertArrayNotHasKey('email', $profile);
        $this->assertArrayNotHasKey('height_cm', $profile);
        $this->assertArrayNotHasKey('weight_kg', $profile);

        $page = $this->actingAs($owner)->get(route('penyedia-komunitas.jadwal.show', $schedule));
        $page->assertOk()
            ->assertSee('Ringkasan kehadiran di komunitas ini')
            ->assertSee('Laporkan peserta');
        $page->assertDontSee('rahasia-profil@example.test');
        $page->assertDontSee('height_cm');
        $page->assertDontSee('weight_kg');

        $profilePage = $this->actingAs($owner)->get(route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id]));
        $profilePage->assertOk()
            ->assertSee('Profil Peserta')
            ->assertSee('Ringkasan kehadiran di komunitas ini')
            ->assertSee('Laporkan peserta')
            ->assertDontSee('rahasia-profil@example.test')
            ->assertDontSee('height_cm')
            ->assertDontSee('weight_kg');
    }

    public function test_invalid_report_values_are_returned_to_form_with_backend_messages(): void
    {
        [$owner, $community] = $this->createProvider('lap04-validation');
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
        $renderedForm = $response;
        $renderedForm->assertOk();
        $html = $renderedForm->getContent();
        $this->assertStringContainsString('reportErrorsVisible: true', $html);
        $this->assertStringContainsString('Alasan pelaporan tidak termasuk dalam daftar yang valid.', $html);
        $this->assertStringContainsString('Deskripsi minimal 15 karakter.', $html);
        $this->assertStringContainsString('Laporan akan ditinjau oleh admin. Identitas Anda tidak ditampilkan kepada peserta yang dilaporkan.', $html);
    }

    public function test_report_form_posts_to_existing_backend_route_and_report_is_saved(): void
    {
        [$owner, $community] = $this->createProvider('lap04-submit');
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

    public function test_duplicate_report_message_reopens_the_report_form(): void
    {
        [$owner, $community] = $this->createProvider('lap04-duplicate');
        $schedule = $this->createSchedule($community, 'duplicate');
        $participantUser = User::factory()->create(['role' => 'user']);
        $this->createParticipant($participantUser, $schedule);
        $existingReport = new Report();
        $existingReport->forceFill([
            'reporter_id' => $owner->id,
            'reportable_type' => User::class,
            'reportable_id' => $participantUser->id,
            'community_id' => $community->id,
            'reason' => 'Lainnya',
            'description' => 'Laporan terdahulu yang masih terbuka untuk peserta ini.',
            'status' => 'pending',
        ]);
        $existingReport->save();
        $this->assertDatabaseHas('reports', ['id' => $existingReport->id, 'community_id' => $community->id]);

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
