<?php

namespace Tests\Unit;

use App\Http\Controllers\Auth\AdminAuthController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminAuthAndSecurityRoutesTest extends TestCase
{
    public function test_admin_auth_controller_has_login_and_logout_methods(): void
    {
        $this->assertTrue(method_exists(AdminAuthController::class, 'showLogin'));
        $this->assertTrue(method_exists(AdminAuthController::class, 'login'));
        $this->assertTrue(method_exists(AdminAuthController::class, 'logout'));
    }

    public function test_admin_login_post_route_is_rate_limited(): void
    {
        $loginPost = Route::getRoutes()->getByName('admin.login.post');
        $this->assertNotNull($loginPost);
        $this->assertContains('throttle:login', $loginPost->gatherMiddleware());
    }

    public function test_admin_sensitive_routes_enforce_active_user_and_admin_middleware(): void
    {
        $adminRoutes = [
            'admin.dashboard',
            'admin.users.index',
            'admin.users.show',
            'admin.users.suspend',
            'admin.users.activate',
            'admin.communities.index',
            'admin.communities.show',
            'admin.communities.suspend',
            'admin.communities.activate',
            'admin.events.index',
            'admin.events.show',
            'admin.reports.index',
            'admin.reports.show',
            'admin.audit-logs.index',
            'admin.verifications.index',
            'admin.payment-settings.edit',
            'admin.contents.index',
            'admin.logout',
        ];

        foreach ($adminRoutes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route {$routeName} harus terdaftar.");

            $middleware = $route->gatherMiddleware();
            $this->assertContains('active_user', $middleware, "Route {$routeName} wajib middleware active_user.");
            $this->assertContains('admin', $middleware, "Route {$routeName} wajib middleware admin.");
        }
    }
}
