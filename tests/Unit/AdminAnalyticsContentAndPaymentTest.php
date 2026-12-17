<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CommunityManagementController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\PaymentSettingController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\UserController;
use App\Models\Content;
use App\Services\AdminPaymentSettingService;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminAnalyticsContentAndPaymentTest extends TestCase
{
    public function test_admin_payment_setting_service_returns_default_and_custom_accounts(): void
    {
        $service = new AdminPaymentSettingService();

        config(['payment.admin_accounts' => []]);
        $defaults = $service->getAccounts();

        $this->assertArrayHasKey('bank_1', $defaults);
        $this->assertArrayHasKey('bank_2', $defaults);
        $this->assertArrayHasKey('qris', $defaults);
        $this->assertSame('BCA', $defaults['bank_1']['bank']);
        $this->assertSame('Mandiri', $defaults['bank_2']['bank']);
        $this->assertSame('QRIS', $defaults['qris']['bank']);

        config([
            'payment.admin_accounts' => [
                'bni' => ['key' => 'bni', 'bank' => 'BNI', 'account' => '11223344', 'name' => 'Bugar Ops', 'qris_image' => null],
                'bri' => ['key' => 'bri', 'bank' => 'BRI', 'account' => '55667788', 'name' => 'Bugar Ops', 'qris_image' => null],
                'qris' => ['key' => 'qris', 'bank' => 'QRIS', 'account' => '99001122', 'name' => 'Bugar Ops', 'qris_image' => 'media/qris.png'],
            ],
        ]);

        $custom = $service->getAccounts();
        $this->assertSame('BNI', $custom['bank_1']['bank']);
        $this->assertSame('BRI', $custom['bank_2']['bank']);
        $this->assertSame('media/qris.png', $custom['qris']['qris_image']);
    }

    public function test_content_model_casts_and_author_relationship(): void
    {
        $content = new Content();
        $content->tags = ['lari', 'hidrasi'];
        $content->published_at = '2026-12-01 08:00:00';

        $this->assertSame(['lari', 'hidrasi'], $content->tags);
        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $content->published_at);
        $this->assertTrue(method_exists($content, 'author'));
        $this->assertTrue(method_exists(Content::class, 'generateUniqueSlug'));
    }

    public function test_admin_console_controllers_and_routes_exist(): void
    {
        $this->assertTrue(method_exists(DashboardController::class, 'index'));
        $this->assertTrue(method_exists(EventController::class, 'index'));
        $this->assertTrue(method_exists(EventController::class, 'show'));
        $this->assertTrue(method_exists(UserController::class, 'index'));
        $this->assertTrue(method_exists(UserController::class, 'show'));
        $this->assertTrue(method_exists(UserController::class, 'suspend'));
        $this->assertTrue(method_exists(UserController::class, 'activate'));
        $this->assertTrue(method_exists(CommunityManagementController::class, 'suspend'));
        $this->assertTrue(method_exists(CommunityManagementController::class, 'activate'));
        $this->assertTrue(method_exists(ReportController::class, 'index'));
        $this->assertTrue(method_exists(ReportController::class, 'show'));
        $this->assertTrue(method_exists(AuditLogController::class, 'index'));
        $this->assertTrue(method_exists(PaymentSettingController::class, 'edit'));
        $this->assertTrue(method_exists(ContentController::class, 'index'));

        foreach ([
            'admin.login',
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
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route {$routeName} harus terdaftar.");
        }
    }
}
