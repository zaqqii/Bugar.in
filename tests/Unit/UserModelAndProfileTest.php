<?php

namespace Tests\Unit;

use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\UserAuthController;
use App\Http\Controllers\User\CommunityController;
use App\Http\Controllers\User\EducationController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ReportController;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserModelAndProfileTest extends TestCase
{
    public function test_role_and_suspension_helpers(): void
    {
        $regularUser = new User(['role' => 'user', 'is_active' => true]);
        $ownerUser = new User(['role' => 'community_owner', 'is_active' => true]);
        $adminUser = new User(['role' => 'admin', 'is_active' => true]);
        $suspendedUser = new User(['role' => 'user', 'is_active' => false]);

        $this->assertFalse($regularUser->isAdmin());
        $this->assertFalse($regularUser->isCommunityOwner());
        $this->assertFalse($regularUser->isSuspended());

        $this->assertTrue($ownerUser->isCommunityOwner());
        $this->assertFalse($ownerUser->isAdmin());

        $this->assertTrue($adminUser->isAdmin());
        $this->assertFalse($adminUser->isCommunityOwner());

        $this->assertTrue($suspendedUser->isSuspended());
    }

    public function test_join_block_status_and_formatted_date(): void
    {
        $unblocked = new User(['join_blocked_until' => null]);
        $this->assertFalse($unblocked->isJoinBlocked());
        $this->assertNull($unblocked->joinBlockedUntilFormatted());

        $expiredBlock = new User(['join_blocked_until' => Carbon::now()->subHour()]);
        $this->assertFalse($expiredBlock->isJoinBlocked());
        $this->assertNotNull($expiredBlock->joinBlockedUntilFormatted());

        $activeBlock = new User(['join_blocked_until' => Carbon::now()->addDays(3)]);
        $this->assertTrue($activeBlock->isJoinBlocked());
        $this->assertNotEmpty($activeBlock->joinBlockedUntilFormatted());
    }

    public function test_avatar_url_accessor_handles_null_absolute_and_storage_paths(): void
    {
        $noAvatar = new User(['avatar' => null]);
        $this->assertNull($noAvatar->avatar_url);

        $externalAvatar = new User(['avatar' => 'https://example.com/avatar.png']);
        $this->assertSame('https://example.com/avatar.png', $externalAvatar->avatar_url);

        $localStorageAvatar = new User(['avatar' => '/storage/users/avatars/test.jpg']);
        $this->assertStringEndsWith('/storage/users/avatars/test.jpg', (string) $localStorageAvatar->avatar_url);
    }

    public function test_available_sports_catalog_contains_expected_structure_and_items(): void
    {
        $sports = User::availableSports();

        $this->assertNotEmpty($sports);

        $ids = array_column($sports, 'id');
        foreach (['lari', 'badminton', 'futsal', 'basket', 'padel', 'yoga', 'other'] as $expectedId) {
            $this->assertContains($expectedId, $ids);
        }

        foreach ($sports as $sport) {
            $this->assertArrayHasKey('id', $sport);
            $this->assertArrayHasKey('label', $sport);
            $this->assertArrayHasKey('category', $sport);
            $this->assertArrayHasKey('aliases', $sport);
            $this->assertIsArray($sport['aliases']);
        }
    }

    public function test_user_portal_and_auth_routes_and_controllers_exist(): void
    {
        $this->assertTrue(method_exists(UserAuthController::class, 'showForm'));
        $this->assertTrue(method_exists(UserAuthController::class, 'login'));
        $this->assertTrue(method_exists(UserAuthController::class, 'register'));
        $this->assertTrue(method_exists(PasswordResetController::class, 'sendResetLinkEmail'));
        $this->assertTrue(method_exists(ProfileController::class, 'edit'));
        $this->assertTrue(method_exists(ProfileController::class, 'update'));
        $this->assertTrue(method_exists(ProfileController::class, 'saveOnboardingSports'));
        $this->assertTrue(method_exists(CommunityController::class, 'explore'));
        $this->assertTrue(method_exists(CommunityController::class, 'show'));
        $this->assertTrue(method_exists(EducationController::class, 'index'));
        $this->assertTrue(method_exists(EducationController::class, 'show'));
        $this->assertTrue(method_exists(ReportController::class, 'index'));

        foreach ([
            'auth.user.login',
            'auth.user.register',
            'auth.user.password.request',
            'user.dashboard',
            'user.profile.edit',
            'user.onboarding.sports',
            'user.explore',
            'user.communities.show',
            'user.edukasi.index',
            'user.edukasi.show',
            'user.history.activities',
            'user.history.points',
            'user.reports.index',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route {$routeName} harus terdaftar.");
        }
    }
}
