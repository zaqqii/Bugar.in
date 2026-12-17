<?php

namespace Tests\Unit;

use App\Http\Controllers\PenyediaKomunitas\AkunController;
use App\Http\Controllers\PenyediaKomunitas\EventController;
use App\Http\Controllers\PenyediaKomunitas\JadwalController;
use App\Http\Controllers\PenyediaKomunitas\ParticipantProfileController;
use App\Http\Controllers\PenyediaKomunitas\PembayaranController;
use App\Http\Controllers\PenyediaKomunitas\ReportController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProviderManagementControllersAndRoutesTest extends TestCase
{
    public function test_provider_controllers_expose_expected_management_actions(): void
    {
        foreach (['index', 'create', 'store', 'show', 'edit', 'update', 'destroy', 'checkinView', 'checkinScan', 'checkinManual', 'markNoShow', 'cancel', 'cancelSeries', 'blocksIndex', 'unblock'] as $method) {
            $this->assertTrue(method_exists(JadwalController::class, $method), "JadwalController::{$method} harus ada.");
        }

        foreach (['index', 'create', 'store', 'show', 'edit', 'update', 'destroy', 'publish', 'closeRegistration', 'cancel', 'checkinManual', 'markNoShow', 'blockParticipant'] as $method) {
            $this->assertTrue(method_exists(EventController::class, $method), "EventController::{$method} harus ada.");
        }

        foreach (['index', 'approve', 'reject'] as $method) {
            $this->assertTrue(method_exists(PembayaranController::class, $method), "PembayaranController::{$method} harus ada.");
        }

        foreach (['index', 'updateProfile', 'updateCommunity', 'verify', 'updatePaymentSettings', 'submitVerificationProof'] as $method) {
            $this->assertTrue(method_exists(AkunController::class, $method), "AkunController::{$method} harus ada.");
        }

        $this->assertTrue(method_exists(ReportController::class, 'index'));
        $this->assertTrue(method_exists(ReportController::class, 'show'));
        $this->assertTrue(method_exists(ReportController::class, 'storeParticipant'));
        $this->assertTrue(method_exists(ParticipantProfileController::class, 'show'));
    }

    public function test_provider_protected_routes_require_community_owner_middleware(): void
    {
        $routes = [
            'penyedia-komunitas.dashboard',
            'penyedia-komunitas.jadwal.index',
            'penyedia-komunitas.jadwal.blocks',
            'penyedia-komunitas.events.index',
            'penyedia-komunitas.pembayaran.index',
            'penyedia-komunitas.statistik.index',
            'penyedia-komunitas.laporan.index',
            'penyedia-komunitas.peserta.profil.show',
            'penyedia-komunitas.akun.index',
            'penyedia-komunitas.akun.update-payment-settings',
        ];

        foreach ($routes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route {$routeName} harus terdaftar.");

            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains('active_user', $middleware);
            $this->assertContains('community_owner', $middleware);
        }
    }
}
