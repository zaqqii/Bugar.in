<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Participant;
use App\Models\Report;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProviderReportBackendTest extends TestCase
{
    use RefreshDatabase;

    private function createProviderWithCommunity(string $suffix): array
    {
        $owner = User::create([
            'name' => "Owner {$suffix}",
            'email' => "owner-{$suffix}@example.test",
            'password' => Hash::make('password123'),
            'role' => 'community_owner',
            'is_active' => true,
        ]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => "Komunitas {$suffix}",
            'slug' => "komunitas-{$suffix}",
            'sport_category' => 'running',
            'is_active' => true,
            'is_public' => true,
        ]);

        $schedule = Schedule::create([
            'community_id' => $community->id,
            'date' => now()->addDay()->toDateString(),
            'title' => "Latihan {$suffix}",
            'level' => Schedule::LEVEL_ALL_LEVELS,
            'start_time' => '07:00:00',
            'end_time' => '08:30:00',
            'capacity' => 20,
            'status' => 'open',
            'is_active' => true,
        ]);

        return [$owner, $community, $schedule];
    }

    private function createParticipantUser(Schedule $schedule, string $status = 'attended', string $suffix = 'p1'): User
    {
        $user = User::create([
            'name' => "Peserta {$suffix}",
            'email' => "peserta-{$suffix}@example.test",
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => $status,
            'registered_at' => now()->subDays(2),
        ]);

        return $user;
    }

    public function test_provider_can_report_own_participant_and_community_id_is_set_by_app(): void
    {
        [$owner, $community, $schedule] = $this->createProviderWithCommunity('a');
        $participantUser = $this->createParticipantUser($schedule, 'attended', 'a1');

        $response = $this->actingAs($owner)->postJson(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]),
            [
                'reason' => 'Perilaku kasar & pelecehan verbal',
                'description' => 'Peserta mengeluarkan kata kasar kepada peserta lain saat sesi latihan berlangsung.',
                'community_id' => 999999,
            ]
        );

        $response->assertStatus(201);

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $owner->id,
            'reportable_type' => User::class,
            'reportable_id' => $participantUser->id,
            'community_id' => $community->id,
            'status' => 'pending',
        ]);
    }

    public function test_provider_cannot_report_participant_from_another_community(): void
    {
        [$ownerA] = $this->createProviderWithCommunity('a');
        [, , $scheduleB] = $this->createProviderWithCommunity('b');
        $participantB = $this->createParticipantUser($scheduleB, 'attended', 'b1');

        $response = $this->actingAs($ownerA)->postJson(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantB->id]),
            [
                'reason' => 'Perilaku kasar & pelecehan verbal',
                'description' => 'Mencoba melaporkan peserta dari komunitas lain yang tidak terkait.',
            ]
        );

        $response->assertStatus(403);
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_provider_cannot_report_self(): void
    {
        [$owner] = $this->createProviderWithCommunity('self');

        $response = $this->actingAs($owner)->postJson(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $owner->id]),
            [
                'reason' => 'Lainnya',
                'description' => 'Mencoba melaporkan akun milik sendiri sebagai percobaan.',
            ]
        );

        $response->assertStatus(403);
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_duplicate_open_report_in_same_community_is_rejected(): void
    {
        [$owner, $community, $schedule] = $this->createProviderWithCommunity('dup');
        $participantUser = $this->createParticipantUser($schedule, 'attended', 'dup1');

        $existingReport = new Report([
            'reporter_id' => $owner->id,
            'reportable_type' => User::class,
            'reportable_id' => $participantUser->id,
            'reason' => 'Lainnya',
            'description' => 'Laporan awal yang masih berstatus pending di komunitas ini.',
            'status' => 'pending',
        ]);
        $existingReport->community_id = $community->id;
        $existingReport->save();

        $response = $this->actingAs($owner)->postJson(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]),
            [
                'reason' => 'Lainnya',
                'description' => 'Laporan kedua untuk peserta yang sama saat laporan pertama masih terbuka.',
            ]
        );

        $response->assertStatus(302);
        $response->assertSessionHasErrors('report');
        $this->assertEquals(1, Report::count());
    }

    public function test_invalid_reason_or_short_description_is_rejected(): void
    {
        [$owner, , $schedule] = $this->createProviderWithCommunity('val');
        $participantUser = $this->createParticipantUser($schedule, 'attended', 'val1');

        $response = $this->actingAs($owner)->postJson(
            route('penyedia-komunitas.laporan.peserta.store', ['user' => $participantUser->id]),
            [
                'reason' => 'Alasan Bebas Di Luar Daftar',
                'description' => 'Terlalu pendek',
            ]
        );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reason', 'description']);
    }

    public function test_participant_profile_excludes_email_and_returns_attendance_summary(): void
    {
        [$owner, , $schedule] = $this->createProviderWithCommunity('prof');
        $participantUser = $this->createParticipantUser($schedule, 'attended', 'prof1');

        $response = $this->actingAs($owner)->getJson(
            route('penyedia-komunitas.peserta.profil.show', ['user' => $participantUser->id])
        );

        $response->assertStatus(200)
            ->assertJsonPath('name', $participantUser->name)
            ->assertJsonPath('attendance_summary.attended', 1)
            ->assertJsonMissing(['email']);
    }
}
