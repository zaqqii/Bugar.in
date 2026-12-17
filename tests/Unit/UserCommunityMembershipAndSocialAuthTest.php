<?php

namespace Tests\Unit;

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Models\CommunityMember;
use App\Models\UserSocialAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserCommunityMembershipAndSocialAuthTest extends TestCase
{
    public function test_community_member_model_disables_timestamps_and_casts_dates(): void
    {
        $member = new CommunityMember([
            'user_id' => 5,
            'community_id' => 9,
            'status' => 'active',
            'joined_at' => '2026-10-01 08:00:00',
            'left_at' => null,
        ]);

        $this->assertFalse($member->timestamps);
        $this->assertInstanceOf(Carbon::class, $member->joined_at);
        $this->assertNull($member->left_at);
        $this->assertSame('active', $member->status);
        $this->assertTrue(method_exists($member, 'user'));
        $this->assertTrue(method_exists($member, 'community'));
    }

    public function test_user_social_account_model_fillable_and_relation(): void
    {
        $social = new UserSocialAccount([
            'user_id' => 3,
            'provider' => 'google',
            'provider_user_id' => 'google-sub-12345',
            'email' => 'atlet@gmail.com',
        ]);

        $this->assertSame('google', $social->provider);
        $this->assertSame('google-sub-12345', $social->provider_user_id);
        $this->assertSame('atlet@gmail.com', $social->email);
        $this->assertTrue(method_exists($social, 'user'));
    }

    public function test_user_social_oauth_controllers_and_routes_exist(): void
    {
        $this->assertTrue(method_exists(GoogleAuthController::class, 'redirect'));
        $this->assertTrue(method_exists(GoogleAuthController::class, 'callback'));
        $this->assertTrue(method_exists(GoogleAuthController::class, 'showUserCompleteForm'));
        $this->assertTrue(method_exists(GoogleAuthController::class, 'storeUserComplete'));
        $this->assertTrue(method_exists(SocialAuthController::class, 'redirect'));
        $this->assertTrue(method_exists(SocialAuthController::class, 'googleCallback'));

        foreach ([
            'auth.google.redirect',
            'auth.google.callback',
            'auth.user.google-complete',
            'auth.user.google-complete.post',
            'auth.social.redirect',
            'auth.social.google.callback',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route {$routeName} harus terdaftar.");
        }
    }
}
