<?php

namespace Tests\Unit;

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AdminAccessMiddlewareTest extends TestCase
{
    public function test_ensure_admin_redirects_guest_to_admin_login(): void
    {
        Auth::logout();

        $middleware = new EnsureAdmin();
        $request = Request::create('/admin/dashboard', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/admin/login', (string) $response->headers->get('Location'));
    }

    public function test_ensure_admin_rejects_non_admin_user_and_allows_active_admin(): void
    {
        $middleware = new EnsureAdmin();
        $request = Request::create('/admin/dashboard', 'GET');

        $regularUser = new User(['role' => 'user', 'is_active' => true]);
        Auth::setUser($regularUser);

        $nonAdminResponse = $middleware->handle($request, fn () => response('OK', 200));
        $this->assertSame(302, $nonAdminResponse->getStatusCode());
        $this->assertStringContainsString('/admin/login', (string) $nonAdminResponse->headers->get('Location'));

        $admin = new User(['role' => 'admin', 'is_active' => true]);
        Auth::setUser($admin);

        $adminResponse = $middleware->handle($request, fn () => response('ADMIN_OK', 200));
        $this->assertSame(200, $adminResponse->getStatusCode());
        $this->assertSame('ADMIN_OK', $adminResponse->getContent());
    }

    public function test_ensure_user_is_active_allows_active_user_and_blocks_suspended_web_request(): void
    {
        $middleware = new EnsureUserIsActive();

        $activeUser = new User(['role' => 'user', 'is_active' => true]);
        Auth::setUser($activeUser);

        $okResponse = $middleware->handle(Request::create('/user/dashboard', 'GET'), fn () => response('ACTIVE', 200));
        $this->assertSame(200, $okResponse->getStatusCode());

        $suspendedUser = new User(['role' => 'user', 'is_active' => false]);
        $suspendedUser->suspended_reason = 'Melanggar aturan komunitas berulang kali';
        Auth::setUser($suspendedUser);

        $webResponse = $middleware->handle(Request::create('/user/dashboard', 'GET'), fn () => response('ACTIVE', 200));
        $this->assertSame(302, $webResponse->getStatusCode());
        $this->assertStringContainsString('/akun-ditangguhkan', (string) $webResponse->headers->get('Location'));
    }

    public function test_ensure_user_is_active_returns_403_json_for_suspended_api_or_ajax_request(): void
    {
        $suspendedUser = new User(['role' => 'user', 'is_active' => false]);
        $suspendedUser->suspended_reason = 'Pelanggaran berat terhadap etika olahraga';
        Auth::setUser($suspendedUser);

        $middleware = new EnsureUserIsActive();
        $jsonRequest = Request::create('/user/dashboard', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $response = $middleware->handle($jsonRequest, fn () => response('ACTIVE', 200));

        $this->assertSame(403, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame('Akun Anda sedang ditangguhkan.', $payload['message']);
        $this->assertSame('Pelanggaran berat terhadap etika olahraga', $payload['reason']);
    }
}
