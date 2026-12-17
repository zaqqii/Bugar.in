<?php

namespace Tests\Unit;

use App\Http\Middleware\EnsureCommunityOwner;
use App\Models\CommunityBlock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProviderCommunityBlockAndAccessTest extends TestCase
{
    public function test_community_block_permanent_active_and_expired_states(): void
    {
        $permanent = new CommunityBlock();
        $permanent->blocked_until = null;

        $this->assertTrue($permanent->isPermanent());
        $this->assertTrue($permanent->isActive());
        $this->assertNull($permanent->blockedUntilFormatted());
        $this->assertStringContainsString('telah diblokir', $permanent->blockRejectionMessage());

        $activeTemp = new CommunityBlock();
        $activeTemp->blocked_until = Carbon::now()->addDays(5);

        $this->assertFalse($activeTemp->isPermanent());
        $this->assertTrue($activeTemp->isActive());
        $this->assertNotNull($activeTemp->blockedUntilFormatted());
        $this->assertStringContainsString('WIB', $activeTemp->blockRejectionMessage());

        $expiredTemp = new CommunityBlock();
        $expiredTemp->blocked_until = Carbon::now()->subHour();

        $this->assertFalse($expiredTemp->isPermanent());
        $this->assertFalse($expiredTemp->isActive());
    }

    public function test_ensure_community_owner_middleware_allows_active_owner(): void
    {
        $owner = new User(['role' => 'community_owner', 'is_active' => true]);
        Auth::setUser($owner);

        $middleware = new EnsureCommunityOwner();
        $request = Request::create('/penyedia-komunitas/dashboard', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }

    public function test_ensure_community_owner_middleware_blocks_guest_and_regular_user_with_403(): void
    {
        $middleware = new EnsureCommunityOwner();
        $request = Request::create('/penyedia-komunitas/dashboard', 'GET');

        Auth::logout();
        try {
            $middleware->handle($request, fn () => response('OK', 200));
            $this->fail('Guest seharusnya mendapat 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $regularUser = new User(['role' => 'user', 'is_active' => true]);
        Auth::setUser($regularUser);

        try {
            $middleware->handle($request, fn () => response('OK', 200));
            $this->fail('User biasa seharusnya mendapat 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_ensure_community_owner_middleware_redirects_suspended_owner(): void
    {
        $suspendedOwner = new User(['role' => 'community_owner', 'is_active' => false]);
        Auth::setUser($suspendedOwner);

        $middleware = new EnsureCommunityOwner();
        $request = Request::create('/penyedia-komunitas/dashboard', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/akun-ditangguhkan', (string) $response->headers->get('Location'));
    }
}
