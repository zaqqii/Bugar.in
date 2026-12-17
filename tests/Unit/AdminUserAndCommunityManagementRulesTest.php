<?php

namespace Tests\Unit;

use App\Models\Community;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminUserAndCommunityManagementRulesTest extends TestCase
{
    public function test_user_hidden_attributes_never_expose_password_or_remember_token(): void
    {
        $user = new User([
            'name' => 'Admin Target',
            'email' => 'target@bugar.in',
            'password' => 'secret-password-123',
            'sports' => ['lari', 'padel'],
            'sparring_open' => true,
            'is_active' => true,
        ]);
        $user->remember_token = 'sensitive-token-xyz';

        $array = $user->toArray();

        $this->assertArrayNotHasKey('password', $array);
        $this->assertArrayNotHasKey('remember_token', $array);
        $this->assertSame(['lari', 'padel'], $user->sports);
        $this->assertTrue($user->sparring_open);
        $this->assertTrue($user->is_active);
    }

    public function test_community_model_casts_and_core_relationships_for_admin_inspection(): void
    {
        $community = new Community([
            'name' => 'Jakarta Runners',
            'sport_category' => 'lari',
            'is_active' => true,
            'is_public' => true,
            'verification_fee' => '150000',
            'verification_requested_at' => '2026-12-10 10:00:00',
            'average_rating' => '4.9',
        ]);
        $community->suspended_at = '2026-12-15 12:00:00';

        $this->assertTrue($community->is_active);
        $this->assertTrue($community->is_public);
        $this->assertSame('150000.00', $community->verification_fee);
        $this->assertSame(4.9, $community->average_rating);
        $this->assertInstanceOf(Carbon::class, $community->verification_requested_at);
        $this->assertInstanceOf(Carbon::class, $community->suspended_at);

        foreach (['owner', 'members', 'followers', 'events', 'payments', 'schedules', 'blocks'] as $relation) {
            $this->assertTrue(method_exists($community, $relation), "Relasi Community::{$relation} harus ada.");
        }
    }
}
