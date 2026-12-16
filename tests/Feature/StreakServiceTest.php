<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\Streak;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\StreakService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StreakServiceTest extends TestCase
{
    use RefreshDatabase;

    protected StreakService $streakService;
    protected AttendanceService $attendanceService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->streakService = app(StreakService::class);
        $this->attendanceService = app(AttendanceService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Helper Pembuatan Data Uji (forceFill + save)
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

    private function createSchedule(Community $community, array $attributes = []): Schedule
    {
        $schedule = new Schedule();
        $schedule->forceFill(array_merge([
            'community_id' => $community->id,
            'title' => 'Jadwal ' . uniqid(),
            'date' => '2026-11-30',
            'day_of_week' => 'monday',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'capacity' => 30,
            'status' => 'open',
            'is_recurring' => false,
            'is_active' => true,
            'streak_enabled' => true,
        ], $attributes));
        $schedule->save();

        return $schedule;
    }

    private function createEvent(Community $community, array $attributes = []): Event
    {
        $event = new Event();
        $event->forceFill(array_merge([
            'community_id' => $community->id,
            'title' => 'Event ' . uniqid(),
            'slug' => 'event-' . uniqid(),
            'type' => 'gathering',
            'sport_category' => $community->sport_category ?? 'running',
            'location' => 'Stadion Gelora',
            'event_date' => '2026-11-30',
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

    private function createParticipant(User $user, $participatable, array $attributes = []): Participant
    {
        $participant = new Participant();
        $participant->forceFill(array_merge([
            'user_id' => $user->id,
            'participatable_type' => get_class($participatable),
            'participatable_id' => $participatable->id,
            'status' => 'registered',
            'registered_at' => now(),
        ], $attributes));
        $participant->save();

        return $participant;
    }

    private function createAttendance(Participant $participant, User $markedBy, array $attributes = []): Attendance
    {
        $attendance = new Attendance();
        $attendance->forceFill(array_merge([
            'participant_id' => $participant->id,
            'marked_by' => $markedBy->id,
            'method' => 'manual',
            'check_in_at' => now(),
        ], $attributes));
        $attendance->save();

        return $attendance;
    }

    // =========================================================================
    // 12 TES WAJIB RF-08
    // =========================================================================

    /**
     * (1) check-in valid pertama membuat baris global dengan current = 1 dan longest = 1.
     */
    public function test_first_activity_creates_global_streak_row_with_current_1_and_longest_1(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));

        $user = $this->createUser();
        $this->assertDatabaseMissing('streaks', ['user_id' => $user->id]);

        $streak = $this->streakService->recordWeeklyAttendance($user, 'running');

        $this->assertInstanceOf(Streak::class, $streak);
        $this->assertEquals('global', $streak->sport_category);
        $this->assertEquals(1, $streak->current_streak);
        $this->assertEquals(1, $streak->longest_streak);
        $this->assertEquals('2026-11-25', Carbon::parse($streak->last_activity_date)->toDateString());
        $this->assertEquals('2026-11-23', Carbon::parse($streak->streak_started_at)->toDateString());

        $this->assertDatabaseHas('streaks', [
            'user_id' => $user->id,
            'sport_category' => 'global',
            'current_streak' => 1,
            'longest_streak' => 1,
        ]);
    }

    /**
     * (2) check-in kedua dalam minggu yang sama tidak mengubah current atau longest.
     */
    public function test_second_activity_in_same_week_does_not_change_streak(): void
    {
        // Kegiatan 1: Rabu 25 Nov 2026 (Minggu 23-29 Nov)
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
        $user = $this->createUser();
        $streak1 = $this->streakService->recordWeeklyAttendance($user);
        $this->assertEquals(1, $streak1->current_streak);
        $this->assertEquals(1, $streak1->longest_streak);

        // Kegiatan 2: Jumat 27 Nov 2026 (Minggu yang sama)
        Carbon::setTestNow(Carbon::parse('2026-11-27 15:00:00', 'Asia/Jakarta'));
        $streak2 = $this->streakService->recordWeeklyAttendance($user);

        $this->assertEquals(1, $streak2->current_streak);
        $this->assertEquals(1, $streak2->longest_streak);
        $this->assertEquals('2026-11-27', Carbon::parse($streak2->last_activity_date)->toDateString());

        $this->assertEquals(1, Streak::where('user_id', $user->id)->where('sport_category', 'global')->count());
    }

    /**
     * (3) check-in di minggu berikutnya menaikkan current dan longest.
     */
    public function test_activity_in_following_week_increments_current_and_longest(): void
    {
        // Minggu 1: Rabu 25 Nov 2026
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
        $user = $this->createUser();
        $this->streakService->recordWeeklyAttendance($user);

        // Minggu 2: Selasa 01 Des 2026 (Minggu berikutnya: 30 Nov - 06 Des)
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $streak2 = $this->streakService->recordWeeklyAttendance($user);

        $this->assertEquals(2, $streak2->current_streak);
        $this->assertEquals(2, $streak2->longest_streak);
        $this->assertEquals('2026-12-01', Carbon::parse($streak2->last_activity_date)->toDateString());
    }

    /**
     * (4) melewatkan satu minggu penuh lalu kegiatan lagi mengembalikan current ke 1 sementara longest tetap.
     */
    public function test_skipping_full_week_resets_current_to_1_while_longest_retains(): void
    {
        // Minggu 1 (02-08 Nov 2026)
        Carbon::setTestNow(Carbon::parse('2026-11-04 09:00:00', 'Asia/Jakarta'));
        $user = $this->createUser();
        $this->streakService->recordWeeklyAttendance($user);

        // Minggu 2 (09-15 Nov 2026)
        Carbon::setTestNow(Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta'));
        $streak2 = $this->streakService->recordWeeklyAttendance($user);
        $this->assertEquals(2, $streak2->current_streak);
        $this->assertEquals(2, $streak2->longest_streak);

        // Minggu 3 (16-22 Nov 2026): Dilewatkan penuh! Tidak ada kegiatan.

        // Minggu 4 (23-29 Nov 2026): Ada kegiatan lagi pada 25 Nov
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
        $streak4 = $this->streakService->recordWeeklyAttendance($user);

        $this->assertEquals(1, $streak4->current_streak);
        $this->assertEquals(2, $streak4->longest_streak);
        $this->assertEquals('2026-11-23', Carbon::parse($streak4->streak_started_at)->toDateString());
        $this->assertEquals('2026-11-25', Carbon::parse($streak4->last_activity_date)->toDateString());
    }

    /**
     * (5) batas minggu zona Jakarta: kegiatan Minggu 23:59 dan Senin 00:01 jatuh di dua minggu berbeda.
     */
    public function test_jakarta_week_boundary_sunday_2359_and_monday_0001_are_different_weeks(): void
    {
        // Minggu 29 Nov 2026 pukul 23:59:00 WIB (akhir pekan 23-29 Nov)
        Carbon::setTestNow(Carbon::parse('2026-11-29 23:59:00', 'Asia/Jakarta'));
        $user = $this->createUser();
        $streak1 = $this->streakService->recordWeeklyAttendance($user);
        $this->assertEquals(1, $streak1->current_streak);

        // Senin 30 Nov 2026 pukul 00:01:00 WIB (awal pekan baru 30 Nov - 06 Des)
        Carbon::setTestNow(Carbon::parse('2026-11-30 00:01:00', 'Asia/Jakarta'));
        $streak2 = $this->streakService->recordWeeklyAttendance($user);

        $this->assertEquals(2, $streak2->current_streak);
        $this->assertEquals(2, $streak2->longest_streak);
        $this->assertEquals('2026-11-30', Carbon::parse($streak2->last_activity_date)->toDateString());
    }

    /**
     * (6) kegiatan pada instan UTC yang di Jakarta sudah hari Senin dihitung minggu Senin tersebut.
     */
    public function test_utc_instant_that_is_monday_in_jakarta_is_counted_in_monday_week(): void
    {
        // Minggu sebelumnya: Kamis 26 Nov 2026 10:00 WIB
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00', 'Asia/Jakarta'));
        $user = $this->createUser();
        $streak1 = $this->streakService->recordWeeklyAttendance($user);
        $this->assertEquals(1, $streak1->current_streak);

        // Instan UTC: 2026-11-29 18:00:00 UTC -> di Asia/Jakarta adalah 2026-11-30 01:00:00 WIB (Senin pagi!)
        Carbon::setTestNow(Carbon::parse('2026-11-29 18:00:00', 'UTC'));
        $streak2 = $this->streakService->recordWeeklyAttendance($user);

        // Harus masuk ke minggu baru (pekan Senin 30 Nov) -> current_streak naik menjadi 2
        $this->assertEquals(2, $streak2->current_streak);
        $this->assertEquals(2, $streak2->longest_streak);
        $this->assertEquals('2026-11-30', Carbon::parse($streak2->last_activity_date)->toDateString());
    }

    /**
     * (7) komunitas belum verified tidak membuat baris global;
     *     jadwal tanpa streak_enabled tidak membuat baris global;
     *     event dari komunitas verified menghitung.
     */
    public function test_unverified_community_or_schedule_without_streak_enabled_does_not_create_global_streak_but_verified_event_does(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:30:00', 'Asia/Jakarta'));

        // Kasus A: Komunitas belum verified + Jadwal streak_enabled
        $ownerA = $this->createUser(['role' => 'community_owner']);
        $commA = $this->createCommunity($ownerA, ['verification_status' => 'pending']);
        $schA = $this->createSchedule($commA, ['streak_enabled' => true, 'date' => '2026-12-01']);
        $userA = $this->createUser();
        $pA = $this->createParticipant($userA, $schA);
        $this->attendanceService->checkIn($pA, $ownerA, 'qr_scan');
        $this->assertDatabaseMissing('streaks', ['user_id' => $userA->id, 'sport_category' => 'global']);

        // Kasus B: Komunitas verified + Jadwal streak_enabled = false
        $ownerB = $this->createUser(['role' => 'community_owner']);
        $commB = $this->createCommunity($ownerB, ['verification_status' => 'verified']);
        $schB = $this->createSchedule($commB, ['streak_enabled' => false, 'date' => '2026-12-01']);
        $userB = $this->createUser();
        $pB = $this->createParticipant($userB, $schB);
        $this->attendanceService->checkIn($pB, $ownerB, 'qr_scan');
        $this->assertDatabaseMissing('streaks', ['user_id' => $userB->id, 'sport_category' => 'global']);

        // Kasus C: Komunitas verified + Event
        $ownerC = $this->createUser(['role' => 'community_owner']);
        $commC = $this->createCommunity($ownerC, ['verification_status' => 'verified']);
        $eventC = $this->createEvent($commC, ['event_date' => '2026-12-01']);
        $userC = $this->createUser();
        $pC = $this->createParticipant($userC, $eventC);
        $this->attendanceService->checkIn($pC, $ownerC, 'manual');
        $this->assertDatabaseHas('streaks', [
            'user_id' => $userC->id,
            'sport_category' => 'global',
            'current_streak' => 1,
        ]);
    }

    /**
     * (8) streak tidak menulis points_histories dan tidak mengubah users.total_points.
     */
    public function test_streak_does_not_write_points_histories_and_does_not_change_user_total_points(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));

        $user = $this->createUser(['total_points' => 150]);
        $initialHistoryCount = PointsHistory::count();

        $this->streakService->recordWeeklyAttendance($user);

        $this->assertEquals($initialHistoryCount, PointsHistory::count());
        $this->assertEquals(150, $user->fresh()->total_points);
    }

    /**
     * (9) baris lama per kategori dan 'daily' tidak berubah (nilai dan jumlahnya sama sebelum dan sesudah)
     *     dan tidak memengaruhi hasil.
     */
    public function test_legacy_sport_category_and_daily_rows_are_not_changed_and_do_not_affect_result(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
        $user = $this->createUser();

        // Buat baris legacy lama
        $legacyRunning = new Streak();
        $legacyRunning->forceFill([
            'user_id' => $user->id,
            'sport_category' => 'running',
            'current_streak' => 7,
            'longest_streak' => 14,
            'last_activity_date' => '2026-11-20',
            'streak_started_at' => '2026-10-01',
        ]);
        $legacyRunning->save();

        $legacyDaily = new Streak();
        $legacyDaily->forceFill([
            'user_id' => $user->id,
            'sport_category' => 'daily',
            'current_streak' => 3,
            'longest_streak' => 5,
            'last_activity_date' => '2026-11-22',
            'streak_started_at' => '2026-11-19',
        ]);
        $legacyDaily->save();

        // Panggil streakService dengan cabor running
        $globalStreak = $this->streakService->recordWeeklyAttendance($user, 'running');

        // Pastikan baris 'global' berdiri sendiri
        $this->assertEquals('global', $globalStreak->sport_category);
        $this->assertEquals(1, $globalStreak->current_streak);
        $this->assertEquals(1, $globalStreak->longest_streak);

        // Pastikan baris legacy TIDAK berubah nilai maupun keberadaannya
        $freshRunning = Streak::where('user_id', $user->id)->where('sport_category', 'running')->first();
        $this->assertNotNull($freshRunning);
        $this->assertEquals(7, $freshRunning->current_streak);
        $this->assertEquals(14, $freshRunning->longest_streak);
        $this->assertEquals('2026-11-20', Carbon::parse($freshRunning->last_activity_date)->toDateString());

        $freshDaily = Streak::where('user_id', $user->id)->where('sport_category', 'daily')->first();
        $this->assertNotNull($freshDaily);
        $this->assertEquals(3, $freshDaily->current_streak);
        $this->assertEquals(5, $freshDaily->longest_streak);
        $this->assertEquals('2026-11-22', Carbon::parse($freshDaily->last_activity_date)->toDateString());

        // Total baris streaks untuk user ini adalah 3 (running, daily, global)
        $this->assertEquals(3, Streak::where('user_id', $user->id)->count());
    }

    /**
     * (10) inisialisasi dari riwayat: user dengan beberapa attendance valid di minggu beruntun
     *      dan satu celah menghasilkan current dan longest yang benar, dan menjalankannya dua kali
     *      tidak menggandakan.
     */
    public function test_initialize_from_history_computes_correct_current_and_longest_across_gaps_and_idempotent(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $comm = $this->createCommunity($owner, ['verification_status' => 'verified']);
        $user = $this->createUser();

        // Minggu 1: 02-08 Nov 2026 (ada 2 kegiatan)
        $sch1a = $this->createSchedule($comm, ['date' => '2026-11-03', 'streak_enabled' => true]);
        $p1a = $this->createParticipant($user, $sch1a, ['status' => 'attended']);
        $this->createAttendance($p1a, $owner, ['check_in_at' => Carbon::parse('2026-11-03 08:00:00', 'Asia/Jakarta')]);

        $sch1b = $this->createSchedule($comm, ['date' => '2026-11-05', 'streak_enabled' => true]);
        $p1b = $this->createParticipant($user, $sch1b, ['status' => 'attended']);
        $this->createAttendance($p1b, $owner, ['check_in_at' => Carbon::parse('2026-11-05 08:00:00', 'Asia/Jakarta')]);

        // Minggu 2: 09-15 Nov 2026 (ada 1 kegiatan) -> run 2
        $sch2 = $this->createSchedule($comm, ['date' => '2026-11-10', 'streak_enabled' => true]);
        $p2 = $this->createParticipant($user, $sch2, ['status' => 'attended']);
        $this->createAttendance($p2, $owner, ['check_in_at' => Carbon::parse('2026-11-10 08:00:00', 'Asia/Jakarta')]);

        // Minggu 3: 16-22 Nov 2026 (GAP / Kosong)

        // Minggu 4: 23-29 Nov 2026 (ada 1 kegiatan) -> run 1
        $sch4 = $this->createSchedule($comm, ['date' => '2026-11-24', 'streak_enabled' => true]);
        $p4 = $this->createParticipant($user, $sch4, ['status' => 'attended']);
        $this->createAttendance($p4, $owner, ['check_in_at' => Carbon::parse('2026-11-24 08:00:00', 'Asia/Jakarta')]);

        // Minggu 5: 30 Nov - 06 Des 2026 (Minggu sekarang, ada 1 kegiatan) -> run 2
        $sch5 = $this->createSchedule($comm, ['date' => '2026-11-30', 'streak_enabled' => true]);
        $p5 = $this->createParticipant($user, $sch5, ['status' => 'attended']);
        $this->createAttendance($p5, $owner, ['check_in_at' => Carbon::parse('2026-11-30 08:00:00', 'Asia/Jakarta')]);

        // Waktu uji saat ini: Minggu 5 (30 Nov 2026 12:00 WIB)
        Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'Asia/Jakarta'));

        // Panggilan inisialisasi pertama
        $streak = $this->streakService->initializeFromHistory($user);

        $this->assertEquals(2, $streak->current_streak); // Minggu 4 + Minggu 5 = 2
        $this->assertEquals(2, $streak->longest_streak); // Max dari (Minggu 1-2 = 2, Minggu 4-5 = 2) = 2
        $this->assertEquals('2026-11-30', Carbon::parse($streak->last_activity_date)->toDateString());

        // Panggilan inisialisasi kedua (idempoten)
        $streakAgain = $this->streakService->initializeFromHistory($user);
        $this->assertEquals($streak->id, $streakAgain->id);
        $this->assertEquals(1, Streak::where('user_id', $user->id)->where('sport_category', 'global')->count());
    }

    /**
     * (11) summary(): current_weeks bernilai 0 bila minggu terakhir lebih lama dari satu minggu
     *      sebelum minggu ini, tetap hidup bila minggu lalu, this_week_done benar, strip 8 minggu benar,
     *      dan summary tidak menulis ke database (jumlah baris streaks tidak berubah).
     */
    public function test_summary_evaluates_active_streak_correctly_and_does_not_write_to_database(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00', 'Asia/Jakarta')); // Senin pekan 30 Nov - 06 Des
        $user = $this->createUser();

        // 11a: Belum ada baris streaks di DB. Panggil summary.
        $initialRows = Streak::count();
        $summaryEmpty = $this->streakService->summary($user);
        $this->assertEquals(0, $summaryEmpty['current_weeks']);
        $this->assertEquals(0, $summaryEmpty['longest_weeks']);
        $this->assertFalse($summaryEmpty['this_week_done']);
        $this->assertCount(8, $summaryEmpty['recent_weeks']);
        $this->assertEquals($initialRows, Streak::count(), 'summary() tidak boleh menulis ke tabel streaks');

        // 11b: Baris streak tersimpan dengan last_activity_date > 1 minggu lalu (misal 10 Nov 2026)
        $streak = new Streak();
        $streak->forceFill([
            'user_id' => $user->id,
            'sport_category' => 'global',
            'current_streak' => 4,
            'longest_streak' => 4,
            'last_activity_date' => '2026-11-10', // 20 hari lalu (lebih dari 1 minggu sebelumnya)
            'streak_started_at' => '2026-10-20',
        ]);
        $streak->save();

        $summaryExpired = $this->streakService->summary($user);
        $this->assertEquals(0, $summaryExpired['current_weeks'], 'Streak mati karena lewat > 1 minggu');
        $this->assertEquals(4, $summaryExpired['longest_weeks'], 'Longest streak tetap bertahan');
        $this->assertFalse($summaryExpired['this_week_done']);

        // 11c: Last activity di minggu lalu (misal 26 Nov 2026 - Kamis pekan 23-29 Nov)
        $streak->last_activity_date = '2026-11-26';
        $streak->save();

        $summaryLastWeek = $this->streakService->summary($user);
        $this->assertEquals(4, $summaryLastWeek['current_weeks'], 'Streak masih hidup karena minggu ini belum selesai');
        $this->assertFalse($summaryLastWeek['this_week_done']);

        // 11d: Last activity di minggu ini (misal 30 Nov 2026)
        $streak->last_activity_date = '2026-11-30';
        $streak->save();

        $summaryThisWeek = $this->streakService->summary($user);
        $this->assertEquals(4, $summaryThisWeek['current_weeks']);
        $this->assertTrue($summaryThisWeek['this_week_done'], 'Sudah ada kegiatan minggu ini');

        // 11e: Validasi struktur recent_weeks (8 elemen dengan key week_start, label, has_activity, is_current)
        $recentWeeks = $summaryThisWeek['recent_weeks'];
        $this->assertCount(8, $recentWeeks);
        $lastWeekItem = end($recentWeeks);
        $this->assertTrue($lastWeekItem['is_current']);
        $this->assertTrue($lastWeekItem['has_activity']);
        $this->assertArrayHasKey('week_start', $lastWeekItem);
        $this->assertArrayHasKey('label', $lastWeekItem);

        // Pastikan tidak ada penambahan baris database dari pemanggilan summary
        $this->assertEquals($initialRows + 1, Streak::count());
    }

    /**
     * (12) satu user tidak memengaruhi user lain.
     */
    public function test_one_user_streak_does_not_affect_another_user(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));

        $user1 = $this->createUser();
        $user2 = $this->createUser();

        $streak1 = $this->streakService->recordWeeklyAttendance($user1);
        $this->assertEquals(1, $streak1->current_streak);

        $summary2 = $this->streakService->summary($user2);
        $this->assertEquals(0, $summary2['current_weeks']);
        $this->assertFalse($summary2['this_week_done']);

        // User 2 check in di minggu berikutnya
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00', 'Asia/Jakarta'));
        $streak2 = $this->streakService->recordWeeklyAttendance($user2);
        $this->assertEquals(1, $streak2->current_streak);

        // Streak User 1 summary di minggu baru tanpa check-in
        $summary1 = $this->streakService->summary($user1);
        $this->assertEquals(1, $summary1['current_weeks'], 'User 1 masih hidup dari minggu lalu');
        $this->assertFalse($summary1['this_week_done']);
    }
}
