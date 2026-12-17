<?php

namespace Tests\Unit;

use App\Http\Controllers\LandingController;
use App\Http\Controllers\PaymentProofController;
use App\Http\Controllers\ReportEvidenceController;
use App\Http\Controllers\User\PaymentController;
use App\Http\Controllers\User\ReportController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserPaymentAndReportingRoutesTest extends TestCase
{
    public function test_user_payment_and_reporting_controllers_have_expected_methods(): void
    {
        $this->assertTrue(method_exists(LandingController::class, 'index'));
        $this->assertTrue(method_exists(PaymentController::class, 'show'));
        $this->assertTrue(method_exists(PaymentController::class, 'store'));
        $this->assertTrue(method_exists(PaymentProofController::class, 'show'));
        $this->assertTrue(method_exists(ReportEvidenceController::class, 'show'));
        $this->assertTrue(method_exists(ReportController::class, 'index'));
        $this->assertTrue(method_exists(ReportController::class, 'createCommunity'));
        $this->assertTrue(method_exists(ReportController::class, 'storeCommunity'));
        $this->assertTrue(method_exists(ReportController::class, 'createUser'));
        $this->assertTrue(method_exists(ReportController::class, 'storeUser'));
    }

    public function test_user_payment_reporting_and_public_routes_are_registered(): void
    {
        foreach ([
            'landing',
            'auth.selection',
            'account.suspended',
            'payments.proof',
            'reports.evidence',
            'user.payments.show',
            'user.payments.store',
            'user.reports.index',
            'user.reports.community.create',
            'user.reports.community.store',
            'user.reports.user.create',
            'user.reports.user.store',
            'user.participation.cancel',
            'user.announcements.read',
            'user.logout',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route {$routeName} harus terdaftar.");
        }
    }

    public function test_user_protected_routes_apply_auth_and_active_user_middleware(): void
    {
        foreach (['user.dashboard', 'user.reports.index', 'user.payments.show'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route);

            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains('active_user', $middleware);
        }
    }
}
