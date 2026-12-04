<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduleCapacityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeOwnerWithCommunity(): array
    {
        $owner = User::factory()->create(['role' => 'community_owner']);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Kapasitas',
            'slug' => 'komunitas-kapasitas-' . Str::random(5),
            'sport_category' => 'futsal',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        return compact('owner', 'community');
    }

    private function makeParticipant(Schedule $schedule, string $status = 'registered'): Participant
    {
        $user = User::factory()->create(['role' => 'user']);

        return Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => $status,
            'registered_at' => now(),
        ]);
    }

    public function test_recurring_schedule_creation_applies_identical_capacity_to_all_sessions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();

        $response = $this->actingAs($owner)->post(route('penyedia-komunitas.jadwal.store'), [
            'title' => 'Latihan Rutin Desember',
            'level' => 'all_levels',
            'description' => 'Sesi mingguan',
            'location' => 'GOR Utama',
            'date' => '2026-12-01',
            'start_time' => '18:00',
            'end_time' => '20:00',
            'capacity_type' => 'limited',
            'capacity' => 12,
            'repeat_weekly_monthly' => '1',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $schedules = Schedule::where('community_id', $community->id)->orderBy('date')->get();
        $this->assertGreaterThan(1, $schedules->count());
        $this->assertSame(1, $schedules->pluck('series_id')->unique()->count());

        foreach ($schedules as $schedule) {
            $this->assertSame(12, $schedule->capacity);
            $this->assertSame('open', $schedule->status);
            $this->assertTrue($schedule->is_recurring);
        }
    }

    public function test_recurring_schedule_creation_with_unlimited_capacity_sets_null_for_all_sessions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();

        $response = $this->actingAs($owner)->post(route('penyedia-komunitas.jadwal.store'), [
            'title' => 'Latihan Terbuka',
            'level' => 'beginner',
            'location' => 'Lapangan Terbuka',
            'date' => '2026-12-01',
            'start_time' => '07:00',
            'end_time' => '09:00',
            'capacity_type' => 'unlimited',
            'repeat_weekly_monthly' => '1',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $schedules = Schedule::where('community_id', $community->id)->get();
        $this->assertGreaterThan(1, $schedules->count());

        foreach ($schedules as $schedule) {
            $this->assertNull($schedule->capacity);
            $this->assertSame('open', $schedule->status);
            $this->assertFalse($schedule->isFull());
            $this->assertNull($schedule->remainingSlots());
        }
    }

    public function test_zero_capacity_is_never_treated_as_unlimited_in_validation_or_model(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();

        // 1. capacity = 0 with capacity_type = limited must fail validation
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.store'), [
                'title' => 'Sesi Nol',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'date' => '2026-12-02',
                'start_time' => '10:00',
                'end_time' => '12:00',
                'capacity_type' => 'limited',
                'capacity' => 0,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('capacity');

        // 2. capacity = 0 without capacity_type must also fail validation (not coerced to unlimited)
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.store'), [
                'title' => 'Sesi Nol Tanpa Tipe',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'date' => '2026-12-02',
                'start_time' => '10:00',
                'end_time' => '12:00',
                'capacity' => 0,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('capacity');

        // 3. capacity_type = limited with empty capacity must fail validation
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.store'), [
                'title' => 'Sesi Kosong',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'date' => '2026-12-02',
                'start_time' => '10:00',
                'end_time' => '12:00',
                'capacity_type' => 'limited',
                'capacity' => '',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('capacity');

        $this->assertDatabaseCount('schedules', 0);

        // 4. Schedule model with capacity = 0 treats it as 0 capacity (full), never unlimited
        $zeroSchedule = Schedule::create([
            'community_id' => $community->id,
            'date' => '2026-12-03',
            'title' => 'Model Zero',
            'level' => 'all_levels',
            'location' => 'GOR B',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'capacity' => 0,
            'status' => 'open',
            'is_active' => true,
        ]);

        $zeroSchedule->syncStatus();
        $zeroSchedule->refresh();

        $this->assertSame(0, $zeroSchedule->capacity);
        $this->assertSame(0, $zeroSchedule->remainingSlots());
        $this->assertTrue($zeroSchedule->isFull());
        $this->assertSame(100, $zeroSchedule->fillPercentage());
        $this->assertSame('full', $zeroSchedule->status);
    }

    public function test_editing_single_session_in_series_does_not_affect_other_sessions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();
        $seriesId = (string) Str::uuid();

        $session1 = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-05',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR Lama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $session2 = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-12',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR Lama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $session1), [
                'title' => 'Latihan Khusus Sesi 1',
                'level' => 'intermediate',
                'location' => 'GOR Baru',
                'date' => '2026-12-05',
                'start_time' => '19:00',
                'end_time' => '21:00',
                'capacity_type' => 'limited',
                'capacity' => 20,
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $session1->refresh();
        $session2->refresh();

        $this->assertSame('Latihan Khusus Sesi 1', $session1->title);
        $this->assertSame('GOR Baru', $session1->location);
        $this->assertSame(20, $session1->capacity);

        // Sibling session remains completely unchanged
        $this->assertSame('Latihan Seri', $session2->title);
        $this->assertSame('GOR Lama', $session2->location);
        $this->assertSame(10, $session2->capacity);
    }

    public function test_editing_with_upcoming_scope_updates_current_and_future_active_sessions_only(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();
        $seriesId = (string) Str::uuid();

        $pastSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-03',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR Lama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $currentSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-10',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR Lama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $futureSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-17',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR Lama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $cancelledFuture = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-24',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR Lama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'is_active' => false,
        ]);

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $currentSession), [
                'title' => 'Latihan Seri Diperbarui',
                'level' => 'intermediate',
                'location' => 'GOR Baru',
                'date' => '2026-12-10',
                'start_time' => '19:00',
                'end_time' => '21:00',
                'capacity_type' => 'limited',
                'capacity' => 16,
                'edit_scope' => 'upcoming',
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $pastSession->refresh();
        $currentSession->refresh();
        $futureSession->refresh();
        $cancelledFuture->refresh();

        $this->assertSame('Latihan Seri', $pastSession->title);
        $this->assertSame(10, $pastSession->capacity);

        $this->assertSame('Latihan Seri Diperbarui', $currentSession->title);
        $this->assertSame(16, $currentSession->capacity);
        $this->assertSame('2026-12-10', $currentSession->date->toDateString());

        $this->assertSame('Latihan Seri Diperbarui', $futureSession->title);
        $this->assertSame(16, $futureSession->capacity);
        // Each upcoming session retains its own occurrence date
        $this->assertSame('2026-12-17', $futureSession->date->toDateString());

        // Cancelled session is left untouched
        $this->assertSame('Latihan Seri', $cancelledFuture->title);
        $this->assertSame(10, $cancelledFuture->capacity);
        $this->assertSame('cancelled', $cancelledFuture->status);
    }

    public function test_capacity_cannot_be_reduced_below_active_seat_holders_including_in_upcoming_series_edit(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();
        $seriesId = (string) Str::uuid();

        $session1 = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-05',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        // 3 active seat-holding statuses + 2 non-seat statuses on session1
        $this->makeParticipant($session1, 'registered');
        $this->makeParticipant($session1, 'waiting_payment');
        $this->makeParticipant($session1, 'attended');
        $this->makeParticipant($session1, 'cancelled');
        $this->makeParticipant($session1, 'no_show');

        // Reducing below 3 (active seated = 3) must fail
        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $session1), [
                'title' => 'Latihan Seri',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'capacity_type' => 'limited',
                'capacity' => 2,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('capacity');

        $session1->refresh();
        $this->assertSame(10, $session1->capacity);

        // Reducing to exact 3 (ignoring cancelled & no_show) must succeed and set status = full
        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $session1), [
                'title' => 'Latihan Seri',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'capacity_type' => 'limited',
                'capacity' => 3,
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $session1->refresh();
        $this->assertSame(3, $session1->capacity);
        $this->assertSame('full', $session1->status);

        // Now add an upcoming session with 5 seated participants and try upcoming edit with capacity = 4
        $session2 = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-12',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);
        for ($i = 0; $i < 5; $i++) {
            $this->makeParticipant($session2, 'registered');
        }

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $session1), [
                'title' => 'Judul Baru Gagal',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'capacity_type' => 'limited',
                'capacity' => 4,
                'edit_scope' => 'upcoming',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('capacity');

        // Neither session1 nor session2 should have been modified
        $session1->refresh();
        $session2->refresh();
        $this->assertSame('Latihan Seri', $session1->title);
        $this->assertSame(3, $session1->capacity);
        $this->assertSame(10, $session2->capacity);
    }

    public function test_status_syncs_between_open_almost_full_and_full_on_capacity_updates(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();

        // Create single schedule via store()
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.store'), [
                'title' => 'Jadwal Tunggal',
                'level' => 'all_levels',
                'location' => 'Lapangan B',
                'date' => '2026-12-06',
                'start_time' => '08:00',
                'end_time' => '10:00',
                'capacity_type' => 'limited',
                'capacity' => 10,
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $schedule = Schedule::where('community_id', $community->id)->firstOrFail();
        $this->assertSame('open', $schedule->status);

        // Add 4 active participants -> 4/5 = 80% -> almost_full when capacity updated to 5
        for ($i = 0; $i < 4; $i++) {
            $this->makeParticipant($schedule, 'registered');
        }

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $schedule), [
                'title' => 'Jadwal Tunggal',
                'level' => 'all_levels',
                'location' => 'Lapangan B',
                'capacity_type' => 'limited',
                'capacity' => 5,
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $schedule->refresh();
        $this->assertSame('almost_full', $schedule->status);

        // Lower capacity to 4 -> 4/4 = 100% -> full
        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $schedule), [
                'title' => 'Jadwal Tunggal',
                'level' => 'all_levels',
                'location' => 'Lapangan B',
                'capacity_type' => 'limited',
                'capacity' => 4,
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $schedule->refresh();
        $this->assertSame('full', $schedule->status);

        // Switch to unlimited -> open
        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $schedule), [
                'title' => 'Jadwal Tunggal',
                'level' => 'all_levels',
                'location' => 'Lapangan B',
                'capacity_type' => 'unlimited',
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $schedule->refresh();
        $this->assertNull($schedule->capacity);
        $this->assertSame('open', $schedule->status);
    }

    public function test_cancelled_or_completed_session_cannot_be_edited_or_propagate_to_upcoming_sessions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();
        $seriesId = (string) Str::uuid();

        $cancelledSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-10',
            'title' => 'Sesi Dibatalkan',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'is_active' => false,
        ]);

        $completedSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-03',
            'title' => 'Sesi Selesai',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'completed',
            'is_active' => true,
        ]);

        $upcomingActive = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-17',
            'title' => 'Sesi Aktif Mendatang',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $cancelledSession), [
                'title' => 'Diubah Dari Cancelled',
                'level' => 'intermediate',
                'location' => 'GOR B',
                'date' => '2026-12-10',
                'start_time' => '19:00',
                'end_time' => '21:00',
                'capacity_type' => 'limited',
                'capacity' => 25,
                'edit_scope' => 'upcoming',
                'is_active' => '1',
            ])
            ->assertSessionHas('error');

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $completedSession), [
                'title' => 'Diubah Dari Completed',
                'level' => 'intermediate',
                'location' => 'GOR B',
                'date' => '2026-12-10',
                'start_time' => '19:00',
                'end_time' => '21:00',
                'capacity_type' => 'limited',
                'capacity' => 25,
                'edit_scope' => 'upcoming',
                'is_active' => '1',
            ])
            ->assertSessionHas('error');

        $cancelledSession->refresh();
        $completedSession->refresh();
        $upcomingActive->refresh();

        $this->assertSame('Sesi Dibatalkan', $cancelledSession->title);
        $this->assertSame(10, $cancelledSession->capacity);
        $this->assertSame('cancelled', $cancelledSession->status);

        $this->assertSame('Sesi Selesai', $completedSession->title);
        $this->assertSame(10, $completedSession->capacity);
        $this->assertSame('completed', $completedSession->status);

        $this->assertSame('Sesi Aktif Mendatang', $upcomingActive->title);
        $this->assertSame(10, $upcomingActive->capacity);
        $this->assertSame('open', $upcomingActive->status);
    }

    public function test_upcoming_edit_syncs_status_per_session_when_capacity_changes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta'));

        ['owner' => $owner, 'community' => $community] = $this->makeOwnerWithCommunity();
        $seriesId = (string) Str::uuid();

        $currentSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-10',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        $upcomingSession = Schedule::create([
            'community_id' => $community->id,
            'series_id' => $seriesId,
            'date' => '2026-12-17',
            'title' => 'Latihan Seri',
            'level' => 'all_levels',
            'location' => 'GOR A',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 10,
            'status' => 'open',
            'is_active' => true,
        ]);

        // 4 participants on upcomingSession: capacity 10 -> 5 makes it almost_full (4/5 = 80%)
        for ($i = 0; $i < 4; $i++) {
            $this->makeParticipant($upcomingSession, 'registered');
        }

        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $currentSession), [
                'title' => 'Latihan Seri',
                'level' => 'all_levels',
                'location' => 'GOR A',
                'date' => '2026-12-10',
                'start_time' => '18:00',
                'end_time' => '20:00',
                'capacity_type' => 'limited',
                'capacity' => 5,
                'edit_scope' => 'upcoming',
                'is_active' => '1',
            ])
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'));

        $currentSession->refresh();
        $upcomingSession->refresh();

        $this->assertSame(5, $currentSession->capacity);
        $this->assertSame('open', $currentSession->status);
        $this->assertSame(5, $upcomingSession->capacity);
        $this->assertSame('almost_full', $upcomingSession->status);
    }
}
