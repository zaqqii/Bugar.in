<?php

/**
 * Catatan Pengujian SQLite:
 * Database sqlite dalam memori (:memory:) tidak menguji kunci baris (lockForUpdate)
 * maupun balapan antar-proses (race conditions). Urutan lock dan perilaku dua klik bersamaan
 * tetap diuji manual di database PostgreSQL (Neon).
 */

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Streak;
use App\Models\User;
use App\Services\PointsAwardService;
use App\Services\UserLevelService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PointsAndLevelTest extends TestCase
{
    use RefreshDatabase;

    protected PointsAwardService $pointsAwardService;
    protected UserLevelService $userLevelService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pointsAwardService = app(PointsAwardService::class);
        $this->userLevelService = app(UserLevelService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); // Reset Carbon mock time
        parent::tearDown();
    }

    // =========================================================================
    // Helper Pembuatan Data Uji (Model::forceFill + save untuk bypass $fillable)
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
            'location' => 'GBK Senayan',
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

    // =========================================================================
    // TES POIN & LEVEL (21 - 24)
    // =========================================================================

    /**
     * 21. awardDailyLogin:
     *     - +config points.daily_login sekali per hari (Asia/Jakarta);
     *     - pemanggilan kedua di hari yang sama 0;
     *     - hari berikutnya (setTestNow +1 hari zona Jakarta) memberi lagi;
     *     - tepat sekitar tengah malam Jakarta (23:59 dan 00:01) dihitung sebagai dua hari berbeda;
     *     - role bukan user menghasilkan 0.
     */
    public function test_award_daily_login_points_rules(): void
    {
        $expectedDaily = (int) config('points.daily_login', 2);

        // 1. Role user: klaim pertama hari ini sukses
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = $this->createUser(['role' => 'user', 'total_points' => 0]);

        $awardedFirst = $this->pointsAwardService->awardDailyLogin($user);
        $this->assertEquals($expectedDaily, $awardedFirst);
        $this->assertEquals($expectedDaily, $user->fresh()->total_points);

        // 2. Pemanggilan kedua di hari yang sama mengembalikan 0 dan saldo tidak bertambah
        $awardedSecond = $this->pointsAwardService->awardDailyLogin($user);
        $this->assertEquals(0, $awardedSecond);
        $this->assertEquals($expectedDaily, $user->fresh()->total_points);

        // 3. Hari berikutnya (setTestNow +1 hari zona Jakarta) memberi poin lagi
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'Asia/Jakarta'));
        $awardedNextDay = $this->pointsAwardService->awardDailyLogin($user);
        $this->assertEquals($expectedDaily, $awardedNextDay);
        $this->assertEquals($expectedDaily * 2, $user->fresh()->total_points);

        // 4. Batas tengah malam Jakarta (23:59 dan 00:01): dihitung dua hari berbeda
        $userMidnight = $this->createUser(['role' => 'user', 'total_points' => 0]);

        // Pukul 23:59 WIB pada 2026-12-05
        Carbon::setTestNow(Carbon::parse('2026-12-05 23:59:00', 'Asia/Jakarta'));
        $awardedBeforeMidnight = $this->pointsAwardService->awardDailyLogin($userMidnight);
        $this->assertEquals($expectedDaily, $awardedBeforeMidnight);

        // Pukul 00:01 WIB pada 2026-12-06 (2 menit kemudian, hari berikutnya)
        Carbon::setTestNow(Carbon::parse('2026-12-06 00:01:00', 'Asia/Jakarta'));
        $awardedAfterMidnight = $this->pointsAwardService->awardDailyLogin($userMidnight);
        $this->assertEquals($expectedDaily, $awardedAfterMidnight);
        $this->assertEquals($expectedDaily * 2, $userMidnight->fresh()->total_points);

        // 5. Role bukan user (community_owner dan admin) menghasilkan 0 dan saldo tetap 0
        $owner = $this->createUser(['role' => 'community_owner', 'total_points' => 0]);
        $this->assertEquals(0, $this->pointsAwardService->awardDailyLogin($owner));
        $this->assertEquals(0, $owner->fresh()->total_points);

        $admin = $this->createUser(['role' => 'admin', 'total_points' => 0]);
        $this->assertEquals(0, $this->pointsAwardService->awardDailyLogin($admin));
        $this->assertEquals(0, $admin->fresh()->total_points);
    }

    /**
     * 22. PointsAwardService::record:
     *     - baris dengan dedupe_key yang sama tidak menulis dua kali;
     *     - users.total_points sama dengan SUM(points);
     *     - saldo tidak negatif;
     *     - balance_after konsisten.
     */
    public function test_points_award_service_record_idempotency_and_balance_integrity(): void
    {
        $user = $this->createUser(['total_points' => 0]);

        // 1. Penulisan pertama dengan dedupe_key sukses
        $dedupeKey = 'test-dedupe-' . uniqid();
        $history1 = $this->pointsAwardService->record(
            user: $user,
            points: 50,
            source: 'manual',
            pointable: $user,
            description: 'Uji tambah 50 poin',
            dedupeKey: $dedupeKey
        );

        $this->assertNotNull($history1);
        $this->assertEquals(50, $history1->points);
        $this->assertEquals(50, $history1->balance_after);
        $this->assertEquals(50, $user->fresh()->total_points);

        // 2. Baris dengan dedupe_key yang sama tidak menulis dua kali (mengembalikan null)
        $historyDuplicate = $this->pointsAwardService->record(
            user: $user,
            points: 50,
            source: 'manual',
            pointable: $user,
            description: 'Uji duplikat dedupe_key',
            dedupeKey: $dedupeKey
        );
        $this->assertNull($historyDuplicate);
        $this->assertEquals(1, PointsHistory::where('dedupe_key', $dedupeKey)->count());

        // 3. Tambahkan transaksi lain tanpa dedupe_key
        $history2 = $this->pointsAwardService->record(
            user: $user,
            points: 30,
            source: 'manual',
            pointable: $user,
            description: 'Uji tambah 30 poin'
        );
        $this->assertNotNull($history2);
        $this->assertEquals(80, $history2->balance_after);
        $this->assertEquals(80, $user->fresh()->total_points);

        // users.total_points sama persis dengan SUM(points_histories.points)
        $sumPoints = (int) PointsHistory::where('user_id', $user->id)->sum('points');
        $this->assertEquals($sumPoints, $user->fresh()->total_points);

        // 4. Saldo tidak boleh negatif (pengurangan lebih besar dari saldo aktif)
        // Saldo saat ini 80, dikurangi 100 -> saldo menjadi 0, balance_after = 0
        $historyDeduction = $this->pointsAwardService->record(
            user: $user,
            points: -100,
            source: 'manual',
            pointable: $user,
            description: 'Uji pengurangan melampaui saldo'
        );
        $this->assertNotNull($historyDeduction);
        $this->assertEquals(-100, $historyDeduction->points);
        $this->assertEquals(0, $historyDeduction->balance_after);
        $this->assertEquals(0, $user->fresh()->total_points);
    }

    /**
     * 23. reverseAttendance (dipanggil langsung):
     *     - menulis baris negatif sekali;
     *     - total_points tidak di bawah 0;
     *     - panggilan kedua tidak menulis lagi.
     */
    public function test_reverse_attendance_rules(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['verification_status' => 'verified']);
        $event = $this->createEvent($community);
        $user = $this->createUser(['total_points' => 0]);
        $participant = $this->createParticipant($user, $event);

        // Berikan poin kehadiran asli (+10 untuk event verified)
        $awardedHistory = $this->pointsAwardService->awardAttendance($participant);
        $this->assertNotNull($awardedHistory);
        $this->assertEquals(10, $awardedHistory->points);
        $this->assertEquals(10, $user->fresh()->total_points);

        // 1. reverseAttendance pertama menulis baris negatif (-10)
        $reversalHistory = $this->pointsAwardService->reverseAttendance($participant, 'Pembatalan presensi');
        $this->assertNotNull($reversalHistory);
        $this->assertEquals(-10, $reversalHistory->points);
        $this->assertEquals(0, $reversalHistory->balance_after);
        $this->assertEquals(0, $user->fresh()->total_points);

        // 2. Panggilan kedua tidak menulis lagi (mengembalikan null)
        $reversalDuplicate = $this->pointsAwardService->reverseAttendance($participant, 'Pembatalan ulang');
        $this->assertNull($reversalDuplicate);
        $this->assertEquals(1, PointsHistory::where('dedupe_key', "attendance-reversal:{$participant->id}")->count());

        // 3. total_points tidak di bawah 0 jika saldo pengguna lebih kecil daripada poin yang dibalik
        $user2 = $this->createUser(['total_points' => 0]);
        $participant2 = $this->createParticipant($user2, $event);

        // Berikan poin kehadiran (+10)
        $this->pointsAwardService->awardAttendance($participant2);
        // Misalkan saldo dikurangi manual menjadi 3 sebelum pembalikan
        $user2->total_points = 3;
        $user2->save();

        // Pembalikan kehadiran (-10) pada saldo 3 -> saldo menjadi 0, bukan -7
        $rev2 = $this->pointsAwardService->reverseAttendance($participant2, 'Koreksi');
        $this->assertNotNull($rev2);
        $this->assertEquals(-10, $rev2->points);
        $this->assertEquals(0, $rev2->balance_after);
        $this->assertEquals(0, $user2->fresh()->total_points);
    }

    /**
     * 24. UserLevelService::progress pada total_points 0, 199, 200, 499, 500, 999, 1000, 1999, 2000, 5000:
     *     - level 1,1,2,2,3,3,4,4,5,5;
     *     - is_max true hanya pada level 5;
     *     - skor streak tidak memengaruhi level (user dengan longest_streak besar dan poin 100 tetap level 1);
     *     - progres persen valid (0 sampai 100).
     */
    public function test_user_level_service_progress_calculations(): void
    {
        $testCases = [
            0    => ['expected_level' => 1, 'is_max' => false],
            199  => ['expected_level' => 1, 'is_max' => false],
            200  => ['expected_level' => 2, 'is_max' => false],
            499  => ['expected_level' => 2, 'is_max' => false],
            500  => ['expected_level' => 3, 'is_max' => false],
            999  => ['expected_level' => 3, 'is_max' => false],
            1000 => ['expected_level' => 4, 'is_max' => false],
            1999 => ['expected_level' => 4, 'is_max' => false],
            2000 => ['expected_level' => 5, 'is_max' => true],
            5000 => ['expected_level' => 5, 'is_max' => true],
        ];

        foreach ($testCases as $points => $expected) {
            $user = $this->createUser(['total_points' => $points]);
            $progress = $this->userLevelService->progress($user);

            $this->assertEquals(
                $expected['expected_level'],
                $progress['level'],
                "Poin {$points} seharusnya berada pada Level {$expected['expected_level']}."
            );

            $this->assertEquals(
                $expected['is_max'],
                $progress['is_max'],
                "Flag is_max pada poin {$points} harus " . ($expected['is_max'] ? 'true' : 'false') . "."
            );

            // Progres persen harus valid antara 0 sampai 100
            $this->assertGreaterThanOrEqual(0, $progress['progress_percentage']);
            $this->assertLessThanOrEqual(100, $progress['progress_percentage']);
        }

        // Skor streak tidak memengaruhi level:
        // User dengan total_points 100 dan longest_streak besar (misal 50) tetap Level 1
        $userWithStreak = $this->createUser(['total_points' => 100]);
        $streak = new Streak();
        $streak->forceFill([
            'user_id' => $userWithStreak->id,
            'sport_category' => 'running',
            'current_streak' => 50,
            'longest_streak' => 50,
            'last_activity_date' => now()->toDateString(),
            'streak_started_at' => now()->subDays(50)->toDateString(),
        ]);
        $streak->save();

        $streakProgress = $this->userLevelService->progress($userWithStreak);
        $this->assertEquals(1, $streakProgress['level'], 'Streak score tidak boleh menaikkan level user.');
        $this->assertEquals(50, $streakProgress['longest_streak']);
        $this->assertEquals(0, $streakProgress['streak_score']);
    }
}
