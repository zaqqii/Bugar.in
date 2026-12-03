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
use App\Services\LeaderboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaderboardServiceTest extends TestCase
{
    use RefreshDatabase;

    protected LeaderboardService $leaderboardService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->leaderboardService = app(LeaderboardService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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
            'sport_category' => 'futsal',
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
            'location' => 'Lapangan Utama',
            'event_date' => now()->toDateString(),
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

    private function createSchedule(Community $community, array $attributes = []): Schedule
    {
        $schedule = new Schedule();
        $schedule->forceFill(array_merge([
            'community_id' => $community->id,
            'title' => 'Jadwal ' . uniqid(),
            'date' => now()->toDateString(),
            'day_of_week' => 'tuesday',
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

    private function createParticipant(User $user, Event|Schedule $participatable, array $attributes = []): Participant
    {
        $participant = new Participant();
        $participant->forceFill(array_merge([
            'user_id' => $user->id,
            'participatable_type' => get_class($participatable),
            'participatable_id' => $participatable->id,
            'status' => 'attended',
            'registered_at' => now(),
        ], $attributes));
        $participant->save();

        return $participant;
    }

    private function createAttendance(Participant $participant, ?User $marker = null, mixed $checkInAt = null): Attendance
    {
        $attendance = new Attendance();
        $attendance->forceFill([
            'participant_id' => $participant->id,
            'marked_by' => $marker?->id,
            'check_in_at' => $checkInAt ?? now(),
            'method' => 'manual',
        ]);
        $attendance->save();

        return $attendance;
    }

    /**
     * 1. Peringkat dalam satu cabang diurutkan berdasarkan jumlah kehadiran attended.
     */
    public function test_ranks_users_by_attended_count_within_a_sport(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'futsal']);
        $userLow = $this->createUser(['name' => 'Andi']);
        $userMid = $this->createUser(['name' => 'Budi']);
        $userTop = $this->createUser(['name' => 'Citra']);

        foreach (range(1, 3) as $i) {
            $s = $this->createSchedule($community, ['date' => now()->subDays($i)->toDateString()]);
            $this->createAttendance($this->createParticipant($userTop, $s), $owner, now()->subDays($i));
        }

        foreach (range(1, 2) as $i) {
            $s = $this->createSchedule($community, ['date' => now()->subDays($i)->toDateString()]);
            $this->createAttendance($this->createParticipant($userMid, $s), $owner, now()->subDays($i));
        }

        $s1 = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($userLow, $s1), $owner, now());

        $result = $this->leaderboardService->build($userMid);

        $this->assertCount(1, $result['categories']);
        $futsal = $result['categories'][0];
        $this->assertSame('futsal', $futsal['key']);
        $this->assertSame('Futsal', $futsal['label']);
        $this->assertSame(6, $futsal['total_attendances']);

        $this->assertSame([
            [$userTop->id, 1, 3],
            [$userMid->id, 2, 2],
            [$userLow->id, 3, 1],
        ], array_map(fn ($e) => [$e['user_id'], $e['position'], $e['count']], $futsal['entries']));

        $this->assertSame(2, $futsal['viewer']['position']);
        $this->assertSame(2, $futsal['viewer']['count']);
        $this->assertTrue($futsal['viewer']['in_top']);
    }

    /**
     * 2. Status registered, cancelled, no_show, waiting_payment tidak dihitung,
     *    termasuk peserta yang punya baris attendance tetapi status participant bukan attended.
     */
    public function test_excludes_non_attended_statuses_even_if_attendance_row_exists(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'lari']);
        $validUser = $this->createUser(['name' => 'Valid User']);
        $otherUser = $this->createUser(['name' => 'Other User']);

        $validSchedule = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($validUser, $validSchedule, ['status' => 'attended']), $owner);

        foreach (['registered', 'cancelled', 'no_show', 'waiting_payment'] as $idx => $badStatus) {
            $s = $this->createSchedule($community, ['date' => now()->subDays($idx + 1)->toDateString()]);
            $p = $this->createParticipant($otherUser, $s, ['status' => $badStatus]);
            $this->createAttendance($p, $owner, now()->subDays($idx + 1));
        }

        // Juga peserta terdaftar tanpa attendance
        $sNoAtt = $this->createSchedule($community, ['date' => now()->subDays(6)->toDateString()]);
        $this->createParticipant($otherUser, $sNoAtt, ['status' => 'registered']);

        $result = $this->leaderboardService->build($otherUser);

        $this->assertCount(1, $result['categories']);
        $entries = $result['categories'][0]['entries'];
        $this->assertCount(1, $entries);
        $this->assertSame($validUser->id, $entries[0]['user_id']);
        $this->assertSame(1, $entries[0]['count']);
        $this->assertNull($result['categories'][0]['viewer']);
    }

    /**
     * 3. total_points tinggi dan login harian tidak mengubah urutan peringkat.
     */
    public function test_high_total_points_and_daily_login_do_not_affect_ranking(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'badminton']);

        $highPointsUser = $this->createUser(['name' => 'Richie Points', 'total_points' => 50000]);
        $activeUser = $this->createUser(['name' => 'Rajin Hadir', 'total_points' => 10]);

        foreach (range(1, 5) as $day) {
            $ph = new PointsHistory();
            $ph->forceFill([
                'user_id' => $highPointsUser->id,
                'points' => 2,
                'source' => 'other',
                'pointable_type' => User::class,
                'pointable_id' => $highPointsUser->id,
                'description' => 'Login harian',
                'balance_after' => 50000,
                'created_at' => now()->subDays($day),
                'updated_at' => now()->subDays($day),
            ]);
            $ph->save();
        }

        // activeUser punya 2 kehadiran, highPointsUser hanya 1
        $s1 = $this->createSchedule($community, ['date' => now()->subDays(1)->toDateString()]);
        $s2 = $this->createSchedule($community, ['date' => now()->subDays(2)->toDateString()]);
        $this->createAttendance($this->createParticipant($activeUser, $s1), $owner, now()->subDays(1));
        $this->createAttendance($this->createParticipant($activeUser, $s2), $owner, now()->subDays(2));
        $this->createAttendance($this->createParticipant($highPointsUser, $s1), $owner, now()->subDays(1));

        $result = $this->leaderboardService->build($activeUser);
        $entries = $result['categories'][0]['entries'];

        $this->assertSame($activeUser->id, $entries[0]['user_id']);
        $this->assertSame(2, $entries[0]['count']);
        $this->assertSame($highPointsUser->id, $entries[1]['user_id']);
        $this->assertSame(1, $entries[1]['count']);
    }

    /**
     * 4. Streak panjang tidak mengubah urutan peringkat.
     */
    public function test_long_streak_does_not_affect_ranking(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'lari']);

        $longStreakUser = $this->createUser(['name' => 'Streak King']);
        $moreAttendedUser = $this->createUser(['name' => 'More Attended']);

        $streak = new Streak();
        $streak->forceFill([
            'user_id' => $longStreakUser->id,
            'sport_category' => 'global',
            'current_streak' => 52,
            'longest_streak' => 100,
        ]);
        $streak->save();

        $s1 = $this->createSchedule($community);
        $s2 = $this->createSchedule($community, ['date' => now()->subDay()->toDateString()]);
        $this->createAttendance($this->createParticipant($moreAttendedUser, $s1), $owner);
        $this->createAttendance($this->createParticipant($moreAttendedUser, $s2), $owner, now()->subDay());
        $this->createAttendance($this->createParticipant($longStreakUser, $s1), $owner);

        $result = $this->leaderboardService->build($longStreakUser);
        $entries = $result['categories'][0]['entries'];

        $this->assertSame($moreAttendedUser->id, $entries[0]['user_id']);
        $this->assertSame($longStreakUser->id, $entries[1]['user_id']);
    }

    /**
     * 5. Cabang olahraga terpisah: kehadiran basket tidak masuk futsal.
     */
    public function test_sports_categories_are_isolated(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $futsalCommunity = $this->createCommunity($owner, ['sport_category' => 'futsal']);
        $basketCommunity = $this->createCommunity($owner, ['sport_category' => 'basket']);

        $user = $this->createUser(['name' => 'Multi Sport']);
        $sFutsal = $this->createSchedule($futsalCommunity);
        $sBasket1 = $this->createSchedule($basketCommunity);
        $sBasket2 = $this->createSchedule($basketCommunity, ['date' => now()->subDay()->toDateString()]);

        $this->createAttendance($this->createParticipant($user, $sFutsal), $owner);
        $this->createAttendance($this->createParticipant($user, $sBasket1), $owner);
        $this->createAttendance($this->createParticipant($user, $sBasket2), $owner, now()->subDay());

        $result = $this->leaderboardService->build($user);

        $this->assertCount(2, $result['categories']);
        $this->assertSame('basket', $result['categories'][0]['key']);
        $this->assertSame(2, $result['categories'][0]['entries'][0]['count']);
        $this->assertSame('futsal', $result['categories'][1]['key']);
        $this->assertSame(1, $result['categories'][1]['entries'][0]['count']);
        $this->assertSame('basket', $result['default_category']);
    }

    /**
     * 6. Event dengan sport_category terisi memakai kategori event,
     *    event tanpa sport_category memakai kategori komunitas, dan jadwal memakai kategori komunitas.
     */
    public function test_event_category_override_fallback_and_schedule_category(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'sepeda']);

        $user = $this->createUser(['name' => 'Kategori Tester']);

        $eventWithOwnCategory = $this->createEvent($community, ['sport_category' => 'padel']);
        $eventNullCategory = $this->createEvent($community, ['sport_category' => null]);
        $eventBlankCategory = $this->createEvent($community, ['sport_category' => '   ']);
        $schedule = $this->createSchedule($community);

        $this->createAttendance($this->createParticipant($user, $eventWithOwnCategory), $owner);
        $this->createAttendance($this->createParticipant($user, $eventNullCategory), $owner);
        $this->createAttendance($this->createParticipant($user, $eventBlankCategory), $owner);
        $this->createAttendance($this->createParticipant($user, $schedule), $owner);

        $result = $this->leaderboardService->build($user);
        $byKey = collect($result['categories'])->keyBy('key');

        $this->assertSame(3, $byKey['sepeda']['total_attendances']);
        $this->assertSame(1, $byKey['padel']['total_attendances']);
    }

    /**
     * 7. Normalisasi huruf besar-kecil dan spasi ("Futsal", " futsal ") menjadi satu cabang.
     */
    public function test_normalizes_case_and_whitespace_for_categories(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $comm1 = $this->createCommunity($owner, ['sport_category' => 'Futsal']);
        $comm2 = $this->createCommunity($owner, ['sport_category' => ' futsal ']);

        $user = $this->createUser(['name' => 'Normalisasi User']);
        $s1 = $this->createSchedule($comm1);
        $e1 = $this->createEvent($comm2, ['sport_category' => '  FUTSAL']);

        $this->createAttendance($this->createParticipant($user, $s1), $owner);
        $this->createAttendance($this->createParticipant($user, $e1), $owner);

        $result = $this->leaderboardService->build($user);

        $this->assertCount(1, $result['categories']);
        $this->assertSame('futsal', $result['categories'][0]['key']);
        $this->assertSame('Futsal', $result['categories'][0]['label']);
        $this->assertSame(2, $result['categories'][0]['entries'][0]['count']);
    }

    /**
     * 8. Periode: 31 hari lalu tidak dihitung, tepat batas awal hari 30 hari lalu dihitung,
     *    dan period_days = null menghitung semua waktu.
     */
    public function test_respects_rolling_period_boundary_and_null_all_time(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 15, 30, 0, 'Asia/Jakarta'));

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'renang']);
        $user = $this->createUser(['name' => 'Perenang']);

        // Batas awal hari 30 hari lalu = 2026-12-01 00:00:00
        $onBoundary = Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Jakarta');
        $beforeBoundary = Carbon::create(2026, 11, 30, 23, 59, 59, 'Asia/Jakarta'); // 31 hari lalu (sebelum batas)

        $sBoundary = $this->createSchedule($community, ['date' => '2026-12-01']);
        $sOld = $this->createSchedule($community, ['date' => '2026-11-30']);

        $this->createAttendance($this->createParticipant($user, $sBoundary), $owner, $onBoundary);
        $this->createAttendance($this->createParticipant($user, $sOld), $owner, $beforeBoundary);

        config(['leaderboard.period_days' => 30]);
        $rollingResult = $this->leaderboardService->build($user);

        $this->assertSame('2026-12-01', $rollingResult['period']['start_date']);
        $this->assertSame('30 hari terakhir', $rollingResult['period']['label']);
        $this->assertSame(1, $rollingResult['categories'][0]['entries'][0]['count']);

        config(['leaderboard.period_days' => null]);
        $allTimeResult = $this->leaderboardService->build($user);

        $this->assertNull($allTimeResult['period']['days']);
        $this->assertNull($allTimeResult['period']['start_date']);
        $this->assertSame('Semua waktu', $allTimeResult['period']['label']);
        $this->assertSame(2, $allTimeResult['categories'][0]['entries'][0]['count']);
    }

    /**
     * 9. Batas 10 teratas dan posisi pengguna sendiri di luar 10 besar muncul dengan peringkat dan jumlah tepat.
     */
    public function test_limits_top_entries_and_includes_viewer_rank_outside_top_ten(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'lari']);

        // 11 pengguna dengan >= 2 kehadiran
        for ($i = 1; $i <= 11; $i++) {
            $u = $this->createUser(['name' => sprintf('Pelari %02d', $i)]);
            $count = 15 - $i; // 14 down to 4
            for ($c = 1; $c <= $count; $c++) {
                $s = $this->createSchedule($community, ['date' => now()->subDays($c)->toDateString()]);
                $this->createAttendance($this->createParticipant($u, $s), $owner, now()->subDays($c));
            }
        }

        // Viewer berada di peringkat ke-12 dengan 1 kehadiran
        $viewer = $this->createUser(['name' => 'Zebra Viewer']);
        $sViewer = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($viewer, $sViewer), $owner);

        $result = $this->leaderboardService->build($viewer);
        $lari = $result['categories'][0];

        $this->assertCount(10, $lari['entries']);
        $this->assertSame(1, $lari['entries'][0]['position']);
        $this->assertSame(10, $lari['entries'][9]['position']);
        $this->assertNotNull($lari['viewer']);
        $this->assertSame(12, $lari['viewer']['position']);
        $this->assertSame(1, $lari['viewer']['count']);
        $this->assertFalse($lari['viewer']['in_top']);
    }

    /**
     * 10. Seri diurutkan berdasarkan nama menaik, lalu id pengguna menaik.
     */
    public function test_tie_breaks_by_name_ascending_then_user_id_ascending(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'tenis']);

        $userB = $this->createUser(['name' => 'Bagas']);
        $userSameFirst = $this->createUser(['name' => 'Aldi']);
        $userSameSecond = $this->createUser(['name' => 'Aldi']);

        $schedule = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($userB, $schedule), $owner);
        $this->createAttendance($this->createParticipant($userSameSecond, $schedule), $owner);
        $this->createAttendance($this->createParticipant($userSameFirst, $schedule), $owner);

        $result = $this->leaderboardService->build($userB);
        $entries = $result['categories'][0]['entries'];

        $this->assertSame([
            [$userSameFirst->id, 1],
            [$userSameSecond->id, 2],
            [$userB->id, 3],
        ], array_map(fn ($e) => [$e['user_id'], $e['position']], $entries));
    }

    /**
     * 11. Pengguna tidak aktif dan role bukan user tidak muncul di leaderboard.
     */
    public function test_excludes_inactive_and_non_user_roles(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $admin = $this->createUser(['role' => 'admin']);
        $inactive = $this->createUser(['role' => 'user', 'is_active' => false]);
        $validUser = $this->createUser(['role' => 'user', 'is_active' => true, 'name' => 'Aktif User']);

        $community = $this->createCommunity($owner, ['sport_category' => 'yoga']);
        $schedule = $this->createSchedule($community);

        $this->createAttendance($this->createParticipant($owner, $schedule), $owner);
        $this->createAttendance($this->createParticipant($admin, $schedule), $owner);
        $this->createAttendance($this->createParticipant($inactive, $schedule), $owner);
        $this->createAttendance($this->createParticipant($validUser, $schedule), $owner);

        $result = $this->leaderboardService->build($inactive);
        $entries = $result['categories'][0]['entries'];

        $this->assertCount(1, $entries);
        $this->assertSame($validUser->id, $entries[0]['user_id']);
        $this->assertNull($result['categories'][0]['viewer']);
    }

    /**
     * 12. Config require_verified = true mengecualikan komunitas yang belum verified.
     */
    public function test_require_verified_flag_excludes_unverified_communities(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $verifiedComm = $this->createCommunity($owner, ['sport_category' => 'voli', 'verification_status' => 'verified']);
        $pendingComm = $this->createCommunity($owner, ['sport_category' => 'voli', 'verification_status' => 'pending']);

        $user = $this->createUser(['name' => 'Pemain Voli']);
        $sVerified = $this->createSchedule($verifiedComm);
        $sPending = $this->createSchedule($pendingComm);

        $this->createAttendance($this->createParticipant($user, $sVerified), $owner);
        $this->createAttendance($this->createParticipant($user, $sPending), $owner);

        config(['leaderboard.require_verified' => false]);
        $unfiltered = $this->leaderboardService->build($user);
        $this->assertSame(2, $unfiltered['categories'][0]['entries'][0]['count']);

        config(['leaderboard.require_verified' => true]);
        $verifiedOnly = $this->leaderboardService->build($user);
        $this->assertSame(1, $verifiedOnly['categories'][0]['entries'][0]['count']);
    }

    /**
     * 13. Ketika tidak ada kehadiran sama sekali, mengembalikan struktur kosong tanpa error.
     */
    public function test_returns_empty_structure_when_no_attendances_exist(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $user = $this->createUser();
        $result = $this->leaderboardService->build($user);

        $this->assertSame([], $result['categories']);
        $this->assertNull($result['default_category']);
        $this->assertSame(30, $result['period']['days']);
        $this->assertSame('30 hari terakhir', $result['period']['label']);
    }

    /**
     * 14. Hasil tidak memuat email, total_points, level, atau streak.
     */
    public function test_result_does_not_expose_email_points_level_or_streak(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'hiking']);
        $user = $this->createUser([
            'name' => 'Pendaki Aman',
            'email' => 'secret_pendaki@example.com',
            'total_points' => 9876,
        ]);

        $schedule = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($user, $schedule), $owner);

        $result = $this->leaderboardService->build($user);
        $entry = $result['categories'][0]['entries'][0];
        $viewer = $result['categories'][0]['viewer'];

        foreach (['email', 'total_points', 'level', 'current_streak', 'longest_streak', 'username'] as $forbiddenKey) {
            $this->assertArrayNotHasKey($forbiddenKey, $entry);
            $this->assertArrayNotHasKey($forbiddenKey, $viewer);
        }

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret_pendaki@example.com', $encoded);
        $this->assertStringNotContainsString('9876', $encoded);
    }

    /**
     * 15. Satu pengguna dengan attendance jadwal dan event di cabang sama dijumlahkan.
     */
    public function test_sums_schedule_and_event_attendances_in_same_sport(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'gym']);
        $user = $this->createUser(['name' => 'Gym Member']);

        $schedule = $this->createSchedule($community);
        $event = $this->createEvent($community, ['sport_category' => 'gym']);

        $this->createAttendance($this->createParticipant($user, $schedule), $owner);
        $this->createAttendance($this->createParticipant($user, $event), $owner);

        $result = $this->leaderboardService->build($user);

        $this->assertCount(1, $result['categories']);
        $this->assertSame(2, $result['categories'][0]['entries'][0]['count']);
        $this->assertSame(2, $result['categories'][0]['total_attendances']);
    }

    /**
     * 16. Maksimal 6 cabang ditampilkan menurut total kehadiran terbanyak pada periode.
     */
    public function test_limits_to_max_six_categories_sorted_by_total_attendances(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $user = $this->createUser(['name' => 'All Sport User']);

        $sportsWithCounts = [
            'futsal' => 8,
            'lari' => 7,
            'basket' => 6,
            'badminton' => 5,
            'renang' => 4,
            'padel' => 3,
            'tenis' => 2,
            'yoga' => 1,
        ];

        foreach ($sportsWithCounts as $sport => $count) {
            $comm = $this->createCommunity($owner, ['sport_category' => $sport]);
            for ($i = 1; $i <= $count; $i++) {
                $s = $this->createSchedule($comm, ['date' => now()->subDays($i)->toDateString()]);
                $this->createAttendance($this->createParticipant($user, $s), $owner, now()->subDays($i));
            }
        }

        $result = $this->leaderboardService->build($user);

        $this->assertCount(6, $result['categories']);
        $this->assertSame(
            ['futsal', 'lari', 'basket', 'badminton', 'renang', 'padel'],
            array_column($result['categories'], 'key')
        );
    }

    /**
     * Tambahan: Kegiatan yang sudah di-soft-delete tetap dihitung karena kehadiran sudah terjadi.
     */
    public function test_soft_deleted_activities_remain_counted(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'futsal']);
        $user = $this->createUser(['name' => 'Peserta Arsip']);

        $event = $this->createEvent($community, ['sport_category' => 'futsal']);
        $this->createAttendance($this->createParticipant($user, $event), $owner);
        $event->delete();

        $result = $this->leaderboardService->build($user);

        $this->assertCount(1, $result['categories']);
        $this->assertSame(1, $result['categories'][0]['entries'][0]['count']);
    }

    /**
     * HTTP 1. GET /user/dashboard merender leaderboard saat memiliki data.
     */
    public function test_dashboard_http_renders_leaderboard_with_data(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'futsal']);
        $topUser = $this->createUser(['name' => 'Juara Futsal']);
        $viewer = $this->createUser(['name' => 'Peserta Biasa']);

        foreach (range(1, 2) as $i) {
            $s = $this->createSchedule($community, ['date' => now()->subDays($i)->toDateString()]);
            $this->createAttendance($this->createParticipant($topUser, $s), $owner, now()->subDays($i));
        }

        $sViewer = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($viewer, $sViewer), $owner);

        $response = $this->actingAs($viewer)->get(route('user.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Leaderboard Cabang Olahraga');
        $response->assertSee('Periode: 30 hari terakhir');
        $response->assertDontSee('Leaderboard User Overall');

        $leaderboard = $response->viewData('leaderboard');
        $this->assertCount(1, $leaderboard['categories']);
        $this->assertSame('futsal', $leaderboard['default_category']);
        $this->assertSame([$topUser->id, $viewer->id], array_column($leaderboard['categories'][0]['entries'], 'user_id'));

        $html = $response->getContent();
        $this->assertStringContainsString('Juara Futsal', $html);
        $this->assertStringContainsString('Futsal', $html);
    }

    /**
     * HTTP 2. GET /user/dashboard merender empty state saat leaderboard kosong.
     */
    public function test_dashboard_http_renders_empty_state_when_leaderboard_is_empty(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $viewer = $this->createUser(['name' => 'User Baru']);

        $response = $this->actingAs($viewer)->get(route('user.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Leaderboard Cabang Olahraga');
        $response->assertSee('Belum ada kehadiran pada periode ini');

        $leaderboard = $response->viewData('leaderboard');
        $this->assertSame([], $leaderboard['categories']);
        $this->assertNull($leaderboard['default_category']);
    }

    /**
     * HTTP 3. GET /user/dashboard menyertakan posisi viewer saat berada di luar Top 10.
     */
    public function test_dashboard_http_renders_viewer_outside_top_ten(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'lari']);

        for ($i = 1; $i <= 11; $i++) {
            $u = $this->createUser(['name' => sprintf('Pelari %02d', $i)]);
            $count = 15 - $i;
            for ($c = 1; $c <= $count; $c++) {
                $s = $this->createSchedule($community, ['date' => now()->subDays($c)->toDateString()]);
                $this->createAttendance($this->createParticipant($u, $s), $owner, now()->subDays($c));
            }
        }

        $viewer = $this->createUser(['name' => 'Zebra Luar Top Sepuluh']);
        $sViewer = $this->createSchedule($community);
        $this->createAttendance($this->createParticipant($viewer, $sViewer), $owner);

        $response = $this->actingAs($viewer)->get(route('user.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Posisimu di luar 10 besar');

        $leaderboard = $response->viewData('leaderboard');
        $lari = $leaderboard['categories'][0];
        $this->assertCount(10, $lari['entries']);
        $this->assertSame(12, $lari['viewer']['position']);
        $this->assertSame(1, $lari['viewer']['count']);
        $this->assertFalse($lari['viewer']['in_top']);

        $html = $response->getContent();
        $this->assertStringContainsString('Zebra Luar Top Sepuluh', $html);
        $this->assertStringContainsString('Posisimu di luar 10 besar', $html);
    }

    /**
     * HTTP 4. Payload leaderboard pada HTML GET /user/dashboard tidak mengekspos
     * email, username, total_points, level, atau streak.
     */
    public function test_dashboard_http_leaderboard_payload_does_not_expose_sensitive_user_data(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['sport_category' => 'basket']);

        $rival = $this->createUser([
            'name' => 'Rival Basket',
            'username' => 'rival_secret_handle',
            'email' => 'rival_secret_email@example.com',
            'total_points' => 99441,
        ]);

        $rivalStreak = new Streak();
        $rivalStreak->forceFill([
            'user_id' => $rival->id,
            'sport_category' => 'global',
            'current_streak' => 44,
            'longest_streak' => 88,
        ]);
        $rivalStreak->save();

        $viewer = $this->createUser([
            'name' => 'Viewer Aman',
            'username' => 'viewer_secret_handle',
            'email' => 'viewer_secret_email@example.com',
            'total_points' => 550,
        ]);

        $s1 = $this->createSchedule($community);
        $s2 = $this->createSchedule($community, ['date' => now()->subDay()->toDateString()]);
        $this->createAttendance($this->createParticipant($rival, $s1), $owner);
        $this->createAttendance($this->createParticipant($rival, $s2), $owner, now()->subDay());
        $this->createAttendance($this->createParticipant($viewer, $s1), $owner);

        $response = $this->actingAs($viewer)->get(route('user.dashboard'));
        $response->assertStatus(200);

        $html = $response->getContent();
        $matched = preg_match('/leaderboardData:\s*JSON\.parse\(\'(.*?)\'\),\s*(?:leaderboardFailedAvatars|get leaderboardCategories)/s', $html, $matches);
        if ($matched !== 1) {
            $matched = preg_match('/leaderboardData:\s*(\{.*?\}),\s*(?:leaderboardFailedAvatars|get leaderboardCategories)/s', $html, $matches);
            $this->assertSame(1, $matched, 'Payload leaderboardData harus ditemukan di halaman dashboard.');
            $embeddedPayload = $matches[1];
        } else {
            $embeddedPayload = json_decode('"' . str_replace(["\\'", '"'], ["'", '\\"'], $matches[1]) . '"', true, 512, JSON_THROW_ON_ERROR);
        }

        $decoded = json_decode($embeddedPayload, true, 512, JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($decoded['categories']);

        foreach (['rival_secret_handle', 'rival_secret_email@example.com', '99441', 'viewer_secret_handle', 'viewer_secret_email@example.com', '"email"', '"username"', '"total_points"', '"level"', '"current_streak"', '"longest_streak"'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $embeddedPayload);
        }
    }

    /**
     * Pemetaan label tampilan untuk kategori khusus (martial & other) tanpa mengubah key database.
     */
    public function test_maps_special_category_display_labels_without_changing_keys(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $martialComm = $this->createCommunity($owner, ['sport_category' => 'martial']);
        $otherComm = $this->createCommunity($owner, ['sport_category' => 'other']);
        $user = $this->createUser(['name' => 'Peserta Khusus']);

        $sMartial1 = $this->createSchedule($martialComm);
        $sMartial2 = $this->createSchedule($martialComm, ['date' => now()->subDay()->toDateString()]);
        $sOther = $this->createSchedule($otherComm);

        $this->createAttendance($this->createParticipant($user, $sMartial1), $owner);
        $this->createAttendance($this->createParticipant($user, $sMartial2), $owner, now()->subDay());
        $this->createAttendance($this->createParticipant($user, $sOther), $owner);

        $result = $this->leaderboardService->build($user);
        $byKey = collect($result['categories'])->keyBy('key');

        $this->assertSame('martial', $byKey['martial']['key']);
        $this->assertSame('Bela Diri', $byKey['martial']['label']);
        $this->assertSame('other', $byKey['other']['key']);
        $this->assertSame('Olahraga Lainnya', $byKey['other']['label']);

        $response = $this->actingAs($user)->get(route('user.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Leaderboard Olahraga');
    }
}
