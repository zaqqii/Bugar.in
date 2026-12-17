<?php

namespace Tests\Unit;

use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use App\Services\ProviderStatsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminReportAndVerificationRulesTest extends TestCase
{
    public function test_report_casts_relationships_and_status_maps_are_aligned(): void
    {
        $this->assertSame(
            array_keys(Report::STATUS_LABELS),
            array_keys(Report::STATUS_BADGE_CLASSES)
        );

        $report = new Report([
            'status' => 'under_review',
            'handled_at' => '2026-12-17 10:30:00',
        ]);
        $report->evidence_images = ['reports/evidence/1.jpg', 'reports/evidence/2.jpg'];

        $this->assertInstanceOf(Carbon::class, $report->handled_at);
        $this->assertSame(['reports/evidence/1.jpg', 'reports/evidence/2.jpg'], $report->evidence_images);
        $this->assertTrue(method_exists($report, 'community'));
        $this->assertTrue(method_exists($report, 'reporter'));
        $this->assertTrue(method_exists($report, 'reportable'));
        $this->assertTrue(method_exists($report, 'handler'));
    }

    public function test_community_verification_threshold_and_casts(): void
    {
        $zeroFollowers = new Community([
            'verification_status' => 'pending',
            'followers_count' => 0,
            'average_rating' => '4.75',
            'verified_at' => null,
        ]);
        $this->assertFalse($zeroFollowers->isVerified());
        $this->assertFalse($zeroFollowers->canCreatePaidEvents());
        $this->assertFalse($zeroFollowers->canClaimFreeVerification());
        $this->assertSame(15, $zeroFollowers->followersNeededForVerification());
        $this->assertSame(4.75, $zeroFollowers->average_rating);

        $fourteenFollowers = new Community(['verification_status' => 'pending', 'followers_count' => 14]);
        $this->assertFalse($fourteenFollowers->canClaimFreeVerification());
        $this->assertSame(1, $fourteenFollowers->followersNeededForVerification());

        $verified = new Community([
            'verification_status' => 'verified',
            'followers_count' => 30,
            'verified_at' => '2026-12-01 09:00:00',
        ]);
        $this->assertTrue($verified->isVerified());
        $this->assertTrue($verified->canCreatePaidEvents());
        $this->assertTrue($verified->canClaimFreeVerification());
        $this->assertSame(0, $verified->followersNeededForVerification());
        $this->assertInstanceOf(Carbon::class, $verified->verified_at);
    }

    public function test_provider_stats_available_periods_and_unauthorized_actor_guard(): void
    {
        $periods = ProviderStatsService::availablePeriods();
        foreach (['all', 'today', '7d', '30d', 'this_month', 'last_month', 'this_year', 'custom'] as $key) {
            $this->assertArrayHasKey($key, $periods);
        }

        $community = new Community(['owner_id' => 10]);
        $community->id = 5;

        $nonOwner = new User(['role' => 'community_owner', 'is_active' => true]);
        $nonOwner->id = 99;

        $service = new ProviderStatsService();

        $this->expectException(AuthorizationException::class);
        $service->getCommunityStats($community, ProviderStatsService::PERIOD_ALL, null, null, $nonOwner);
    }
}
