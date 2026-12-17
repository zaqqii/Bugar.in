<?php

namespace Tests\Unit;

use App\Models\Participant;
use App\Models\Streak;
use App\Models\User;
use App\Services\PointsAwardService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserStreakPointsAndLeaderboardConfigTest extends TestCase
{
    public function test_streak_model_casts_dates_and_defines_user_relation(): void
    {
        $streak = new Streak([
            'user_id' => 1,
            'sport_category' => 'lari',
            'current_streak' => 4,
            'longest_streak' => 8,
            'last_activity_date' => '2026-12-14',
            'streak_started_at' => '2026-11-23',
        ]);

        $this->assertInstanceOf(Carbon::class, $streak->last_activity_date);
        $this->assertInstanceOf(Carbon::class, $streak->streak_started_at);
        $this->assertSame('2026-12-14', $streak->last_activity_date->toDateString());
        $this->assertSame(4, $streak->current_streak);
        $this->assertSame(8, $streak->longest_streak);
        $this->assertTrue(method_exists($streak, 'user'));
    }

    public function test_points_award_service_skips_daily_login_for_non_regular_users(): void
    {
        $service = new PointsAwardService();

        $admin = new User(['role' => 'admin']);
        $owner = new User(['role' => 'community_owner']);

        $this->assertSame(0, $service->awardDailyLogin($admin));
        $this->assertSame(0, $service->awardDailyLogin($owner));
    }

    public function test_points_award_service_returns_null_when_participant_has_unsupported_activity(): void
    {
        $service = new PointsAwardService();

        $participant = new Participant(['user_id' => 1]);
        $participant->setRelation('participatable', null);
        $participant->setRelation('user', new User(['role' => 'user']));

        $this->assertNull($service->awardAttendance($participant));
    }

    public function test_points_and_leaderboard_configuration_invariants(): void
    {
        $daily = (int) config('points.daily_login');
        $schedulePts = (int) config('points.schedule_attendance');
        $eventVerified = (int) config('points.event_attendance_verified');
        $eventUnverified = (int) config('points.event_attendance_unverified');
        $levels = config('points.levels');

        $this->assertGreaterThan(0, $daily);
        $this->assertGreaterThan($daily, $schedulePts);
        $this->assertGreaterThan($eventUnverified, $eventVerified);
        $this->assertCount(5, $levels);
        $this->assertSame(0, $levels[1]['min_points']);
        $this->assertNull($levels[5]['max_points']);

        $this->assertGreaterThan(0, (int) config('leaderboard.top_limit'));
        $this->assertGreaterThan(0, (int) config('leaderboard.max_categories'));
        $this->assertIsArray(config('leaderboard.category_labels'));
    }
}
