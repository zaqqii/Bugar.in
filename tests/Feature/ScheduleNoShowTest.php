<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\Streak;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduleNoShowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeScheduleSetup(array $communityOverrides = [], array $scheduleOverrides = []): array
    {
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);

        $community = Community::create(array_merge([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Streak ' . Str::random(5),
            'slug' => 'komunitas-streak-' . Str::random(6),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ], $communityOverrides));

        $schedule = Schedule::create(array_merge([
            'community_id' => $community->id,
            'title' => 'Latihan Pagi',
            'day_of_week' => 'sunday',
            'date' => '2026-12-12',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => true,
            'status' => 'open',
        ], $scheduleOverrides));

        return [$owner, $community, $schedule];
    }

    public function test_sebelum_batas_29_menit_tidak_ditandai_dan_sesudah_31_menit_ditandai(): void
    {
        config(['schedules.no_show_enforcement' => true, 'schedules.no_show_tolerance_minutes' => 30]);

        [, , $schedule] = $this->makeScheduleSetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true, 'total_points' => 10]);

        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'),
        ]);

        // Akhir sesi 10:00 + 29 menit = 10:29 -> belum melewati toleransi
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:29:00', 'Asia/Jakarta'));
        $this->artisan('schedules:mark-no-shows')->assertSuccessful();
        $this->assertSame('registered', $participant->fresh()->status);

        // Akhir sesi 10:00 + 31 menit = 10:31 -> melewati toleransi -> ditandai no_show
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:31:00', 'Asia/Jakarta'));
        $this->artisan('schedules:mark-no-shows')->assertSuccessful();
        $this->assertSame('no_show', $participant->fresh()->status);
    }

    public function test_attended_cancelled_jadwal_dibatalkan_non_streak_unverified_dan_event_dilewati(): void
    {
        config(['schedules.no_show_enforcement' => true, 'schedules.no_show_tolerance_minutes' => 30]);
        Carbon::setTestNow(Carbon::parse('2026-12-12 11:00:00', 'Asia/Jakarta'));

        [, $community, $activeSchedule] = $this->makeScheduleSetup();

        $attendedUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $cancelledUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $cancelledScheduleUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $nonStreakUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $unverifiedUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $eventUser = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $pAttended = Participant::create([
            'user_id' => $attendedUser->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $activeSchedule->id,
            'status' => 'attended',
            'registered_at' => now()->subDay(),
        ]);

        $pCancelled = Participant::create([
            'user_id' => $cancelledUser->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $activeSchedule->id,
            'status' => 'cancelled',
            'registered_at' => now()->subDay(),
        ]);

        $cancelledSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Jadwal Dibatalkan',
            'day_of_week' => 'sunday',
            'date' => '2026-12-12',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => true,
            'status' => 'cancelled',
            'cancelled_at' => now()->subHours(5),
        ]);
        $pCancelledSchedule = Participant::create([
            'user_id' => $cancelledScheduleUser->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $cancelledSchedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDay(),
        ]);

        $nonStreakSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Jadwal Tanpa Streak',
            'day_of_week' => 'sunday',
            'date' => '2026-12-12',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => false,
            'status' => 'open',
        ]);
        $pNonStreak = Participant::create([
            'user_id' => $nonStreakUser->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $nonStreakSchedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDay(),
        ]);

        [, , $unverifiedSchedule] = $this->makeScheduleSetup(['verification_status' => 'suspended']);
        $pUnverified = Participant::create([
            'user_id' => $unverifiedUser->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $unverifiedSchedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDay(),
        ]);

        $event = Event::create([
            'community_id' => $community->id,
            'title' => 'Event Uji',
            'slug' => 'event-uji-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => '2026-12-12',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
        ]);
        $pEvent = Participant::create([
            'user_id' => $eventUser->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now()->subDay(),
        ]);

        $this->artisan('schedules:mark-no-shows')->assertSuccessful();

        $this->assertSame('attended', $pAttended->fresh()->status);
        $this->assertSame('cancelled', $pCancelled->fresh()->status);
        $this->assertSame('registered', $pCancelledSchedule->fresh()->status);
        $this->assertSame('registered', $pNonStreak->fresh()->status);
        $this->assertSame('registered', $pUnverified->fresh()->status);
        $this->assertSame('registered', $pEvent->fresh()->status);
    }

    public function test_command_idempoten_dan_tidak_menambah_poin_atau_streak(): void
    {
        config(['schedules.no_show_enforcement' => true, 'schedules.no_show_tolerance_minutes' => 30]);
        Carbon::setTestNow(Carbon::parse('2026-12-12 11:00:00', 'Asia/Jakarta'));

        [, $community, $schedule] = $this->makeScheduleSetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true, 'total_points' => 50]);

        Streak::create([
            'user_id' => $user->id,
            'sport_category' => $community->sport_category,
            'current_streak' => 3,
            'longest_streak' => 5,
        ]);

        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDay(),
        ]);

        $this->artisan('schedules:mark-no-shows')->assertSuccessful();
        $firstUpdatedAt = $participant->fresh()->updated_at;

        Carbon::setTestNow(Carbon::parse('2026-12-12 11:10:00', 'Asia/Jakarta'));
        $this->artisan('schedules:mark-no-shows')->assertSuccessful();

        $this->assertSame('no_show', $participant->fresh()->status);
        $this->assertTrue($firstUpdatedAt->equalTo($participant->fresh()->updated_at));
        $this->assertSame(0, PointsHistory::count());
        $this->assertSame(50, $user->fresh()->total_points);
        $this->assertSame(3, Streak::where('user_id', $user->id)->first()->current_streak);
    }

    public function test_fallback_mark_no_shows_konsisten_dengan_command_dan_mengikuti_config(): void
    {
        [, , $schedule] = $this->makeScheduleSetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'),
        ]);

        // Saat no_show_enforcement = false, fallback tidak menandai
        config(['schedules.no_show_enforcement' => false, 'schedules.no_show_tolerance_minutes' => 30]);
        Carbon::setTestNow(Carbon::parse('2026-12-12 11:00:00', 'Asia/Jakarta'));
        $schedule->markNoShows();
        $this->assertSame('registered', $participant->fresh()->status);

        // Saat no_show_enforcement = true dan toleransi custom 15 menit: 10:14 belum, 10:16 sudah
        config(['schedules.no_show_enforcement' => true, 'schedules.no_show_tolerance_minutes' => 15]);
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:14:00', 'Asia/Jakarta'));
        $schedule->markNoShows();
        $this->assertSame('registered', $participant->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-12 10:16:00', 'Asia/Jakarta'));
        $schedule->markNoShows();
        $this->assertSame('no_show', $participant->fresh()->status);
    }

    public function test_endpoint_tidak_hadir_di_scanner_sukses_idempoten_dan_otorisasi(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:00:00', 'Asia/Jakarta'));

        [$owner, , $schedule] = $this->makeScheduleSetup();
        [$otherOwner, , $otherSchedule] = $this->makeScheduleSetup();

        $userRegistered = User::factory()->create(['role' => 'user', 'is_active' => true, 'total_points' => 0]);
        $userAttended = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $pRegistered = Participant::create([
            'user_id' => $userRegistered->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDay(),
        ]);

        $pAttended = Participant::create([
            'user_id' => $userAttended->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'attended',
            'registered_at' => now()->subDay(),
        ]);

        // Komunitas lain -> 403
        $this->actingAs($otherOwner)
            ->postJson(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $pRegistered]))
            ->assertForbidden();

        // Peserta dari jadwal lain -> 404
        $this->actingAs($otherOwner)
            ->postJson(route('penyedia-komunitas.jadwal.checkin.no-show', [$otherSchedule, $pRegistered]))
            ->assertNotFound();

        // Sukses untuk registered (JSON)
        $this->actingAs($owner)
            ->postJson(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $pRegistered]))
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertSame('no_show', $pRegistered->fresh()->status);
        $this->assertSame(0, PointsHistory::count());

        // Idempoten untuk no_show (redirect & JSON)
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $pRegistered]))
            ->assertSessionHas('success');
        $this->assertSame('no_show', $pRegistered->fresh()->status);

        // Galat 409 untuk attended
        $this->actingAs($owner)
            ->postJson(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $pAttended]))
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'error_code' => 'cannot_mark_no_show',
            ]);
        $this->assertSame('attended', $pAttended->fresh()->status);
    }

    /**
     * Catatan: urutan lock (User -> Schedule -> Participant) di AttendanceService::markSingleOverdueScheduleParticipant
     * tidak dapat dibuktikan secara paralel pada SQLite :memory: dan diverifikasi lewat pembacaan kode.
     */
    public function test_kandidat_lebih_tua_dari_lookback_tidak_ditandai_dan_mengikuti_config(): void
    {
        config([
            'schedules.no_show_enforcement' => true,
            'schedules.no_show_tolerance_minutes' => 30,
            'schedules.no_show_lookback_days' => 7,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'Asia/Jakarta'));

        [, $community, $recentSchedule] = $this->makeScheduleSetup([], [
            'date' => '2026-12-13',
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        $oldSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Jadwal Lama Di Luar Lookback',
            'day_of_week' => 'sunday',
            'date' => '2026-12-06',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => true,
            'status' => 'open',
        ]);

        $userRecent = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $userOld = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $pRecent = Participant::create([
            'user_id' => $userRecent->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $recentSchedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDays(2),
        ]);

        $pOld = Participant::create([
            'user_id' => $userOld->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $oldSchedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDays(10),
        ]);

        $this->artisan('schedules:mark-no-shows')->assertSuccessful();

        $this->assertSame('no_show', $pRecent->fresh()->status);
        $this->assertSame('registered', $pOld->fresh()->status);

        // Uji lookback custom via config (2 hari)
        config(['schedules.no_show_lookback_days' => 2]);
        $threeDaysAgoSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Jadwal 3 Hari Lalu',
            'day_of_week' => 'friday',
            'date' => '2026-12-11',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => true,
            'status' => 'open',
        ]);
        $userThreeDaysAgo = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $pThreeDaysAgo = Participant::create([
            'user_id' => $userThreeDaysAgo->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $threeDaysAgoSchedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDays(4),
        ]);

        $this->artisan('schedules:mark-no-shows')->assertSuccessful();
        $this->assertSame('registered', $pThreeDaysAgo->fresh()->status);
    }
}
