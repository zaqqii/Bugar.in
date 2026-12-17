<?php

namespace Tests\Unit;

use App\Models\Community;
use App\Models\Participant;
use App\Models\Schedule;
use App\Services\CheckinTokenService;
use App\Services\UserLevelService;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class UserLevelPointsAndCheckinTest extends TestCase
{
    public function test_level_from_points_calculates_all_five_tiers_accurately(): void
    {
        $service = new UserLevelService();

        $l1Zero = $service->levelFromPoints(0);
        $this->assertSame(1, $l1Zero['level']);
        $this->assertSame('Pemula', $l1Zero['name']);
        $this->assertSame(2, $l1Zero['next_level']);
        $this->assertSame(200, $l1Zero['points_to_next']);
        $this->assertSame(0, $l1Zero['progress_percentage']);
        $this->assertFalse($l1Zero['is_max']);

        $l1Mid = $service->levelFromPoints(100);
        $this->assertSame(1, $l1Mid['level']);
        $this->assertSame(100, $l1Mid['points_to_next']);
        $this->assertSame(50, $l1Mid['progress_percentage']);

        $l2 = $service->levelFromPoints(200);
        $this->assertSame(2, $l2['level']);
        $this->assertSame('Aktif', $l2['name']);
        $this->assertSame(300, $l2['points_to_next']);

        $l3 = $service->levelFromPoints(500);
        $this->assertSame(3, $l3['level']);
        $this->assertSame('Konsisten', $l3['name']);
        $this->assertSame(500, $l3['points_to_next']);

        $l4 = $service->levelFromPoints(1500);
        $this->assertSame(4, $l4['level']);
        $this->assertSame('Berkembang', $l4['name']);
        $this->assertSame(500, $l4['points_to_next']);
        $this->assertSame(50, $l4['progress_percentage']);

        $l5Max = $service->levelFromPoints(2500);
        $this->assertSame(5, $l5Max['level']);
        $this->assertSame('All-Rounder', $l5Max['name']);
        $this->assertNull($l5Max['next_level']);
        $this->assertSame(0, $l5Max['points_to_next']);
        $this->assertSame(100, $l5Max['progress_percentage']);
        $this->assertTrue($l5Max['is_max']);
    }

    public function test_level_from_points_clamps_negative_points_to_zero(): void
    {
        $service = new UserLevelService();
        $result = $service->levelFromPoints(-50);

        $this->assertSame(1, $result['level']);
        $this->assertSame(0, $result['total_points']);
        $this->assertSame(200, $result['points_to_next']);
    }

    public function test_checkin_token_issue_resolve_and_consume_lifecycle(): void
    {
        Cache::flush();

        $community = new Community(['verification_status' => 'verified']);
        $schedule = new Schedule(['streak_enabled' => true]);
        $schedule->setRelation('community', $community);

        $participant = new Participant([
            'user_id' => 42,
            'participatable_id' => 99,
        ]);
        $participant->id = 7;
        $participant->setRelation('participatable', $schedule);

        $service = new CheckinTokenService();
        $issued = $service->issue($participant);

        $this->assertSame(40, strlen($issued['token']));
        $this->assertGreaterThan(0, $issued['expires_in']);
        $this->assertGreaterThan(0, $issued['rotate_in']);

        $payload = $service->resolve($issued['token']);
        $this->assertNotNull($payload);
        $this->assertSame(42, $payload['user_id']);
        $this->assertSame(7, $payload['participant_id']);
        $this->assertSame(99, $payload['schedule_id']);

        $service->consume($issued['token']);
        $this->assertNull($service->resolve($issued['token']));
    }

    public function test_checkin_token_resolve_rejects_malformed_or_unknown_tokens(): void
    {
        $service = new CheckinTokenService();

        $this->assertNull($service->resolve(''));
        $this->assertNull($service->resolve('short-token'));
        $this->assertNull($service->resolve(str_repeat('a', 40)));
    }

    public function test_checkin_token_issue_throws_when_streak_disabled_or_community_unverified(): void
    {
        $community = new Community(['verification_status' => 'pending']);
        $schedule = new Schedule(['streak_enabled' => true]);
        $schedule->setRelation('community', $community);

        $participant = new Participant(['user_id' => 10, 'participatable_id' => 20]);
        $participant->setRelation('participatable', $schedule);

        $service = new CheckinTokenService();

        $this->expectException(DomainException::class);
        $service->issue($participant);
    }
}
