<?php

namespace Tests\Unit;

use App\Http\Controllers\Auth\PenyediaKomunitasAuthController;
use App\Http\Controllers\PenyediaKomunitas\DashboardController;
use App\Models\Payment;
use App\Services\ProviderStatsService;
use App\Support\IndonesiaCities;
use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

class ProviderStatsAndRevenueTest extends TestCase
{
    public function test_revenue_split_10_90_and_rounding_half_up(): void
    {
        $service = new ProviderStatsService();

        $zero = $service->calculateRevenueSplit(0);
        $this->assertSame(0, $zero['platform_share']);
        $this->assertSame(0, $zero['provider_share']);

        $exact = $service->calculateRevenueSplit(250000);
        $this->assertSame(250000, $exact['gross_revenue']);
        $this->assertSame(0.10, $exact['platform_fee_rate']);
        $this->assertSame(25000, $exact['platform_share']);
        $this->assertSame(225000, $exact['provider_share']);

        // 555 * 0.10 = 55.5 -> round half up = 56, provider = 555 - 56 = 499
        $rounded = $service->calculateRevenueSplit(555);
        $this->assertSame(56, $rounded['platform_share']);
        $this->assertSame(499, $rounded['provider_share']);
        $this->assertSame($rounded['gross_revenue'], $rounded['platform_share'] + $rounded['provider_share']);
    }

    public function test_revenue_split_rejects_negative_amount(): void
    {
        $service = new ProviderStatsService();

        $this->expectException(InvalidArgumentException::class);
        $service->calculateRevenueSplit(-1000);
    }

    public function test_resolve_period_range_supports_presets_and_custom_range(): void
    {
        $service = new ProviderStatsService();

        $all = $service->resolvePeriodRange(ProviderStatsService::PERIOD_ALL);
        $this->assertSame('all', $all['key']);
        $this->assertNull($all['start_at']);
        $this->assertNull($all['end_at']);

        $today = $service->resolvePeriodRange(ProviderStatsService::PERIOD_TODAY);
        $this->assertSame('today', $today['key']);
        $this->assertSame($today['start_date'], $today['end_date']);

        $custom = $service->resolvePeriodRange(ProviderStatsService::PERIOD_CUSTOM, '2026-01-01', '2026-01-31');
        $this->assertSame('custom', $custom['key']);
        $this->assertSame('2026-01-01', $custom['start_date']);
        $this->assertSame('2026-01-31', $custom['end_date']);
    }

    public function test_resolve_period_range_rejects_invalid_period_and_inverted_dates(): void
    {
        $service = new ProviderStatsService();

        try {
            $service->resolvePeriodRange('invalid_period');
            $this->fail('Seharusnya melempar InvalidArgumentException untuk periode tidak dikenal.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak dikenali', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $service->resolvePeriodRange(ProviderStatsService::PERIOD_CUSTOM, '2026-05-10', '2026-05-01');
    }

    public function test_payment_review_sla_deadline_and_expiration(): void
    {
        config(['payment.review_sla_hours' => 24]);

        $noProof = new Payment();
        $noProof->proof_uploaded_at = null;
        $this->assertNull($noProof->reviewDeadlineAt());
        $this->assertFalse($noProof->isReviewSlaExpired());

        $freshProof = new Payment();
        $freshProof->proof_uploaded_at = Carbon::now()->subHours(2);
        $this->assertNotNull($freshProof->reviewDeadlineAt());
        $this->assertFalse($freshProof->isReviewSlaExpired());

        $expiredProof = new Payment();
        $expiredProof->proof_uploaded_at = Carbon::now()->subHours(30);
        $this->assertTrue($expiredProof->isReviewSlaExpired());
    }

    public function test_indonesia_cities_and_provider_routes_exist(): void
    {
        $byProvince = IndonesiaCities::byProvince();
        $allCities = IndonesiaCities::all();

        $this->assertNotEmpty($byProvince);
        $this->assertNotEmpty($allCities);
        $this->assertStringContainsString(', ', $allCities[0]);

        $this->assertTrue(method_exists(PenyediaKomunitasAuthController::class, 'showForm'));
        $this->assertTrue(method_exists(DashboardController::class, 'statistik'));

        foreach ([
            'auth.penyedia-komunitas.login',
            'auth.penyedia-komunitas.register',
            'auth.penyedia-komunitas.password.request',
            'penyedia-komunitas.dashboard',
            'penyedia-komunitas.jadwal.index',
            'penyedia-komunitas.events.index',
            'penyedia-komunitas.pembayaran.index',
            'penyedia-komunitas.statistik.index',
            'penyedia-komunitas.laporan.index',
            'penyedia-komunitas.akun.index',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route {$routeName} harus terdaftar.");
        }
    }
}
