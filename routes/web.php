<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Auth\UserAuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PenyediaKomunitasAuthController;
use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\PenyediaKomunitas\ReportController as PenyediaReportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\User\DashboardController;
use App\Http\Controllers\PenyediaKomunitas\DashboardController as PenyediaDashboardController;
use App\Http\Controllers\User\CommunityController;
use App\Http\Controllers\PenyediaKomunitas\EventController;
use App\Http\Controllers\Admin\CommunityVerificationController;
use App\Http\Controllers\Admin\ContentController as AdminContentController;
use App\Http\Controllers\Admin\PaymentSettingController as AdminPaymentSettingController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\User\EducationController;
use App\Models\Community;
use App\Models\Schedule;
use App\Http\Controllers\Admin\CommunityManagementController;
use App\Http\Controllers\Auth\GoogleAuthController;

// === PEMBAYARAN (PAY-02, PAY-03) ===
Route::get('/payments/{payment}/proof', [\App\Http\Controllers\PaymentProofController::class, 'show'])
    ->middleware(['auth', 'active_user'])
    ->name('payments.proof');
Route::get('/reports/{report}/evidence/{index}', [\App\Http\Controllers\ReportEvidenceController::class, 'show'])
    ->whereNumber('index')
    ->middleware(['auth', 'active_user', 'throttle:60,1'])
    ->name('reports.evidence');
Route::put('/penyedia-komunitas/akun/pembayaran', [\App\Http\Controllers\PenyediaKomunitas\AkunController::class, 'updatePaymentSettings'])
    ->middleware(['auth', 'active_user', 'community_owner'])
    ->name('penyedia-komunitas.akun.update-payment-settings');

// Halaman Legal (Kebijakan Privasi & Ketentuan Layanan)
Route::view('/kebijakan-privasi', 'legal.privacy')->name('legal.privacy');
Route::view('/ketentuan-layanan', 'legal.terms')->name('legal.terms');

// Halaman Akun Ditangguhkan (AKN-01)
Route::view('/akun-ditangguhkan', 'auth.account-suspended')->name('account.suspended');

// Landing Page
Route::get('/', [LandingController::class, 'index'])->name('landing');

// Halaman pilih role
Route::get('/auth/selection', function () {
    return view('auth.selection');
})->name('auth.selection');

Route::get('/auth/{audience}/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])
    ->where(['audience' => 'user|penyedia-komunitas', 'provider' => 'google'])
    ->name('auth.social.redirect');
Route::get('/auth/social/google/callback', [SocialAuthController::class, 'googleCallback'])
    ->name('auth.social.google.callback');

// ============================================================
// ADMIN AUTH & CONSOLE ROUTES
// ============================================================
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:login')->name('login.post');

    Route::middleware(['active_user', 'admin'])->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::post('/users/{id}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::patch('/users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
        Route::patch('/users/{user}/activate', [AdminUserController::class, 'activate'])->name('users.activate');
        Route::post('/communities/{id}/verify', [AdminDashboardController::class, 'approveVerification'])->name('communities.verify');
        Route::post('/communities/{id}/reject', [AdminDashboardController::class, 'rejectVerification'])->name('communities.reject');
        Route::post('/communities/{id}/toggle-status', [AdminDashboardController::class, 'toggleCommunityStatus'])->name('communities.toggle-status');

        // Manajemen Laporan Pengguna (AD-05 Bagian Admin)
        Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{id}', [AdminReportController::class, 'show'])->name('reports.show');
        Route::post('/reports/{id}/dismiss', [AdminReportController::class, 'dismiss'])->name('reports.dismiss');
        Route::post('/reports/{id}/resolve', [AdminReportController::class, 'resolve'])->name('reports.resolve');
        Route::post('/reports/{id}/warn-community', [AdminReportController::class, 'warnCommunity'])->name('reports.community.warn');
        Route::post('/reports/{id}/status', [AdminReportController::class, 'updateStatus'])->name('reports.update-status');
        Route::post('/reports/community/{id}/toggle-status', [AdminReportController::class, 'toggleCommunityStatus'])->name('reports.community.toggle-status');
        Route::post('/reports/user/{id}/toggle-status', [AdminReportController::class, 'toggleUserStatus'])->name('reports.user.toggle-status');

        // Audit Logs (AD-07)
        Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/recent-activity', [AdminAuditLogController::class, 'recentActivity'])->name('audit-logs.recent-activity');

        Route::get('/communities', [CommunityManagementController::class, 'index'])->name('communities.index');
        Route::get('/communities/{community}', [CommunityManagementController::class, 'show'])->name('communities.show');
        Route::get('/events', [AdminEventController::class, 'index'])->name('events.index');
        Route::get('/events/{event}', [AdminEventController::class, 'show'])->name('events.show');
        Route::patch('/communities/{community}/toggle-active', [CommunityManagementController::class, 'toggleActive'])->name('communities.toggle-active');
        Route::patch('/communities/{community}/suspend', [CommunityManagementController::class, 'suspend'])->name('communities.suspend');
        Route::patch('/communities/{community}/activate', [CommunityManagementController::class, 'activate'])->name('communities.activate');
        Route::patch('/communities/{community}/revoke-verification', [CommunityManagementController::class, 'revokeVerification'])->name('communities.revoke-verification');
        Route::get('/verifications', [CommunityVerificationController::class, 'index'])->name('verifications.index');
        Route::patch('/verifications/{community}/approve', [CommunityVerificationController::class, 'approve'])->name('verifications.approve');
        Route::patch('/verifications/{community}/reject', [CommunityVerificationController::class, 'reject'])->name('verifications.reject');
        Route::get('/pembayaran-verifikasi', [AdminPaymentSettingController::class, 'edit'])->name('payment-settings.edit');
        Route::put('/pembayaran-verifikasi', [AdminPaymentSettingController::class, 'update'])->name('payment-settings.update');
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
    });

    Route::prefix('contents')->name('contents.')->middleware(['active_user', 'admin'])->group(function () {
    Route::get('/', [AdminContentController::class, 'index'])->name('index');
    Route::get('/create', [AdminContentController::class, 'create'])->name('create');
    Route::post('/', [AdminContentController::class, 'store'])->name('store');
    Route::get('/{content}/edit', [AdminContentController::class, 'edit'])->name('edit');
    Route::put('/{content}', [AdminContentController::class, 'update'])->name('update');
    Route::delete('/{content}', [AdminContentController::class, 'destroy'])->name('destroy');
    Route::patch('/{content}/toggle-publish', [AdminContentController::class, 'togglePublish'])->name('toggle-publish');
    });
});

// ============================================================
// GOOGLE OAUTH ROUTES (Shared / Role-aware)
// ============================================================
Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// ============================================================
// USER AUTH ROUTES
// ============================================================
Route::prefix('auth/user')->name('auth.user.')->group(function () {
    Route::get('/register', [UserAuthController::class, 'showForm'])->name('register');
    Route::get('/login', function () {
        return app(UserAuthController::class)->showForm('login');
    })->name('login');
    Route::post('/register', [UserAuthController::class, 'register'])->middleware('throttle:register')->name('register.post');
    Route::post('/login', [UserAuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
    Route::get('/forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])
        ->defaults('audience', 'user')
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])
        ->defaults('audience', 'user')
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])
        ->defaults('audience', 'user')
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->defaults('audience', 'user')
        ->middleware('throttle:password-reset')
        ->name('password.update');
    Route::get('/google-complete', [GoogleAuthController::class, 'showUserCompleteForm'])->name('google-complete');
    Route::post('/google-complete', [GoogleAuthController::class, 'storeUserComplete'])->name('google-complete.post');
});

use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ReportController as UserReportController;
use App\Http\Controllers\PenyediaKomunitas\EventController as PenyediaEventController;
use App\Http\Controllers\PenyediaKomunitas\AkunController as PenyediaAkunController;
use App\Http\Controllers\PenyediaKomunitas\JadwalController as PenyediaJadwalController;

// ============================================================
// USER DASHBOARD & PROFILE ROUTES
// ============================================================
Route::prefix('user')->name('user.')->middleware(['auth', 'active_user'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    // === PEMBAYARAN (PAY-04) ===
    Route::get('/payments/{participant}', [\App\Http\Controllers\User\PaymentController::class, 'show'])->name('payments.show');
    Route::post('/payments/{participant}/proof', [\App\Http\Controllers\User\PaymentController::class, 'store'])->middleware('throttle:20,1')->name('payments.store');
    Route::get('/onboarding/sports', [ProfileController::class, 'showOnboardingSports'])->name('onboarding.sports');
    Route::post('/onboarding/sports', [ProfileController::class, 'saveOnboardingSports'])->name('onboarding.sports.store');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/explore', [CommunityController::class, 'explore'])->name('explore');
    Route::get('/communities/{id}', [CommunityController::class, 'show'])->name('communities.show');
    Route::post('/communities/{community}/follow', [DashboardController::class, 'followCommunity'])->name('communities.follow');
    Route::delete('/communities/{community}/unfollow', [DashboardController::class, 'unfollowCommunity'])->name('communities.unfollow');
    Route::post('/communities/{id}/join', [CommunityController::class, 'join'])->middleware('throttle:join')->name('communities.join');
    Route::delete('/communities/{id}/leave', [CommunityController::class, 'leave'])->name('communities.leave');
    Route::get('/schedules/{schedule}/availability', [DashboardController::class, 'scheduleAvailability'])->name('schedules.availability');
    Route::post('/schedules/{schedule}/join', [DashboardController::class, 'joinSchedule'])->middleware('throttle:join')->name('schedules.join');
    Route::post('/events/{event}/join', [DashboardController::class, 'joinEvent'])->middleware('throttle:join')->name('events.join');
    Route::post('/participation/cancel', [DashboardController::class, 'cancelParticipation'])->name('participation.cancel');
    Route::post('/schedules/{schedule}/checkin-token', [DashboardController::class, 'getCheckinToken'])->middleware('throttle:30,1')->name('schedules.checkin-token');
    Route::get('/schedules/{schedule}/checkin-status', [DashboardController::class, 'getCheckinStatus'])->middleware('throttle:60,1')->name('schedules.checkin-status');
    Route::post('/rewards/{reward}/redeem', [DashboardController::class, 'redeemReward'])->name('rewards.redeem');
    Route::post('/announcements/{announcement}/read', [DashboardController::class, 'readAnnouncement'])->name('announcements.read');
    Route::get('/riwayat/aktivitas', [DashboardController::class, 'verifiedActivitiesHistory'])->name('history.activities');
    Route::get('/riwayat/poin', [DashboardController::class, 'pointsHistoryIndex'])->name('history.points');

    // Fitur Pelaporan Sisi User
    Route::get('/reports', [UserReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/community/{community}', [UserReportController::class, 'createCommunity'])->name('reports.community.create');
    Route::post('/reports/community/{community}', [UserReportController::class, 'storeCommunity'])->middleware('throttle:6,1')->name('reports.community.store');
    Route::get('/reports/user/{user}', [UserReportController::class, 'createUser'])->name('reports.user.create');
    Route::post('/reports/user/{user}', [UserReportController::class, 'storeUser'])->middleware('throttle:6,1')->name('reports.user.store');

    Route::prefix('edukasi')->name('edukasi.')->group(function () {
        Route::get('/', [EducationController::class, 'index'])->name('index');
        Route::get('/{content:slug}', [EducationController::class, 'show'])->name('show');
    });
    Route::post('/logout', [UserAuthController::class, 'logout'])->name('logout');
});

// ============================================================
// PENYEDIA KOMUNITAS AUTH ROUTES (publik)
// ============================================================
Route::prefix('auth/penyedia-komunitas')->name('auth.penyedia-komunitas.')->group(function () {
    Route::get('/register', [PenyediaKomunitasAuthController::class, 'showForm'])->name('register');
    Route::get('/login', function () {
        return app(PenyediaKomunitasAuthController::class)->showForm('login');
    })->name('login');
    Route::post('/register', [PenyediaKomunitasAuthController::class, 'register'])->middleware('throttle:register')->name('register.post');
    Route::post('/login', [PenyediaKomunitasAuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
    Route::get('/forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])
        ->defaults('audience', 'penyedia-komunitas')
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])
        ->defaults('audience', 'penyedia-komunitas')
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])
        ->defaults('audience', 'penyedia-komunitas')
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->defaults('audience', 'penyedia-komunitas')
        ->middleware('throttle:password-reset')
        ->name('password.update');
    Route::get('/google-complete', [GoogleAuthController::class, 'showPenyediaCompleteForm'])->name('google-complete');
    Route::post('/google-complete', [GoogleAuthController::class, 'storePenyediaComplete'])->name('google-complete.post');
});

// ============================================================
// PENYEDIA KOMUNITAS ROUTES (protected, role: community_owner)
// ============================================================
Route::prefix('penyedia-komunitas')->name('penyedia-komunitas.')->middleware(['auth', 'active_user', 'community_owner'])->group(function () {
    Route::get('/dashboard', [PenyediaDashboardController::class, 'index'])->name('dashboard');
    // === PEMBAYARAN (PAY-05) ===
    Route::get('/pembayaran', [\App\Http\Controllers\PenyediaKomunitas\PembayaranController::class, 'index'])->name('pembayaran.index');
    Route::post('/pembayaran/{payment}/setujui', [\App\Http\Controllers\PenyediaKomunitas\PembayaranController::class, 'approve'])->name('pembayaran.approve');
    Route::post('/pembayaran/{payment}/tolak', [\App\Http\Controllers\PenyediaKomunitas\PembayaranController::class, 'reject'])->name('pembayaran.reject');
    Route::view('/komunitas', 'penyedia-komunitas.komunitas.index')->name('komunitas.index');
    Route::get('/jadwal', [PenyediaJadwalController::class, 'index'])->name('jadwal.index');
    Route::get('/jadwal/create', [PenyediaJadwalController::class, 'create'])->name('jadwal.create');
    Route::post('/jadwal', [PenyediaJadwalController::class, 'store'])->name('jadwal.store');
    Route::get('/jadwal/blokir', [PenyediaJadwalController::class, 'blocksIndex'])->name('jadwal.blocks');
    Route::delete('/jadwal/blokir/{block}', [PenyediaJadwalController::class, 'unblock'])->name('jadwal.unblock');
    Route::get('/jadwal/{schedule}', [PenyediaJadwalController::class, 'show'])->name('jadwal.show');
    Route::get('/jadwal/{schedule}/checkin', [PenyediaJadwalController::class, 'checkinView'])->name('jadwal.checkin');
    Route::get('/jadwal/{schedule}/checkin/participants', [PenyediaJadwalController::class, 'checkinParticipantsJson'])->name('jadwal.checkin.participants');
    Route::post('/jadwal/{schedule}/checkin/scan', [PenyediaJadwalController::class, 'checkinScan'])->middleware('throttle:60,1')->name('jadwal.checkin.scan');
    Route::post('/jadwal/{schedule}/checkin/manual/{participant}', [PenyediaJadwalController::class, 'checkinManual'])->middleware('throttle:60,1')->name('jadwal.checkin.manual');
    Route::post('/jadwal/{schedule}/checkin/no-show/{participant}', [PenyediaJadwalController::class, 'markNoShow'])->middleware('throttle:60,1')->name('jadwal.checkin.no-show');
    Route::get('/jadwal/{schedule}/edit', [PenyediaJadwalController::class, 'edit'])->name('jadwal.edit');
    Route::put('/jadwal/{schedule}', [PenyediaJadwalController::class, 'update'])->name('jadwal.update');
    Route::delete('/jadwal/{schedule}', [PenyediaJadwalController::class, 'destroy'])->name('jadwal.destroy');
    Route::patch('/jadwal/{schedule}/toggle-active', [PenyediaJadwalController::class, 'toggleActive'])->name('jadwal.toggle-active');
    Route::patch('/jadwal/{schedule}/toggle-streak', [PenyediaJadwalController::class, 'toggleStreak'])->name('jadwal.toggle-streak');
    Route::patch('/jadwal/{schedule}/cancel', [PenyediaJadwalController::class, 'cancel'])->name('jadwal.cancel');
    Route::patch('/jadwal/{schedule}/cancel-series', [PenyediaJadwalController::class, 'cancelSeries'])->name('jadwal.cancel-series');
    Route::delete('/jadwal/{schedule}/participants/{participant}', [PenyediaJadwalController::class, 'removeParticipant'])->name('jadwal.participants.remove');
    Route::post('/jadwal/{schedule}/participants/{participant}/block', [PenyediaJadwalController::class, 'blockParticipant'])->name('jadwal.participants.block');
    Route::get('/events', [PenyediaEventController::class, 'index'])->name('events.index');
    Route::get('/events/create', [PenyediaEventController::class, 'create'])->name('events.create');
    Route::post('/events', [PenyediaEventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}/edit', [PenyediaEventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event}', [PenyediaEventController::class, 'update'])->name('events.update');
    Route::post('/events/{event}/publish', [PenyediaEventController::class, 'publish'])->name('events.publish');
    Route::post('/events/{event}/close-registration', [PenyediaEventController::class, 'closeRegistration'])->name('events.close-registration');
    Route::post('/events/{event}/cancel', [PenyediaEventController::class, 'cancel'])->name('events.cancel');
    Route::delete('/events/{event}', [PenyediaEventController::class, 'destroy'])->name('events.destroy');

    // === PESERTA EVENT (UI-EVT-01) ===
    Route::get('/events/{event}', [PenyediaEventController::class, 'show'])->name('events.show');

    // === ATTENDANCE EVENT (RF-10a) ===
    Route::post('/events/{event}/checkin/manual/{participant}', [PenyediaEventController::class, 'checkinManual'])->middleware('throttle:60,1')->name('events.checkin.manual');
    Route::post('/events/{event}/mark-no-show/{participant}', [PenyediaEventController::class, 'markNoShow'])->middleware('throttle:60,1')->name('events.mark-no-show');
    Route::post('/events/{event}/participants/{participant}/block', [PenyediaEventController::class, 'blockParticipant'])->middleware('throttle:30,1')->name('events.participants.block');
    Route::get('/statistik', [PenyediaDashboardController::class, 'statistik'])->name('statistik.index');

   // Laporan Anggota Komunitas & Pelaporan Peserta oleh Penyedia
    Route::get('/laporan', [PenyediaReportController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/{id}', [PenyediaReportController::class, 'show'])->name('laporan.show');
    Route::post('/laporan/peserta/{user}', [PenyediaReportController::class, 'storeParticipant'])
        ->middleware('throttle:6,1')
        ->name('laporan.peserta.store');

    // Profil Peserta Read-Only untuk Penyedia
    Route::get('/peserta/{user}/profil', [\App\Http\Controllers\PenyediaKomunitas\ParticipantProfileController::class, 'show'])
        ->name('peserta.profil.show');

    Route::get('/akun', [PenyediaAkunController::class, 'index'])->name('akun.index');
    Route::put('/akun/profil', [PenyediaAkunController::class, 'updateProfile'])->name('akun.update-profile');
    Route::put('/akun/komunitas', [PenyediaAkunController::class, 'updateCommunity'])->name('akun.update-community');
    Route::post('/akun/verifikasi', [PenyediaAkunController::class, 'verify'])->name('akun.verify');
    // === PEMBAYARAN (PAY-06) ===
    Route::post('/akun/verifikasi/{payment}/bukti', [PenyediaAkunController::class, 'submitVerificationProof'])
        ->middleware('throttle:20,1')
        ->name('akun.verification-proof');
    Route::post('/logout', [PenyediaKomunitasAuthController::class, 'logout'])->name('logout');
});

// ============================================================
// MEDIA STREAMING ROUTE (Cloudflare R2 with Fast Local Disk Cache)
// ============================================================
Route::get('/media/{path}', function (string $path) {
    $normalizedPath = str_replace('\\', '/', ltrim($path, '/'));

    // Tolak segmen berbahaya: kosong, '.', dan '..'
    foreach (explode('/', $normalizedPath) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            abort(404);
        }
    }

    // Hanya direktori aset publik yang boleh dilayani lewat /media
    $allowedPrefixes = [
        'communities/covers/',
        'communities/logos/',
        'communities/payment-qris/',
        'contents/covers/',
        'events/covers/',
        'events/qris/',
        'users/avatars/',
    ];

    $allowed = false;
    foreach ($allowedPrefixes as $prefix) {
        if (str_starts_with($normalizedPath, $prefix)) {
            $allowed = true;
            break;
        }
    }
    abort_unless($allowed, 404);

    // Pakai path yang sudah divalidasi untuk semua kode di bawahnya
    $path = $normalizedPath;

    $cachedFile = public_path('media/' . $path);

    // 1. Jika sudah ada di cache lokal public/media, kirim langsung (super cepat ~1ms)
    if (file_exists($cachedFile)) {
        return response()->file($cachedFile, [
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }

    // 2. Jika ada di local storage/app/public, cache dan kirim
    $localPublic = storage_path('app/public/' . $path);
    if (file_exists($localPublic)) {
        @mkdir(dirname($cachedFile), 0755, true);
        @copy($localPublic, $cachedFile);
        return response()->file($localPublic, [
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }

    // 3. Tarik dari Cloudflare R2 (public atau private bucket), simpan ke public/media/ agar request berikutnya instan
    try {
        $disk = null;
        if (\Illuminate\Support\Facades\Storage::disk('s3')->exists($path)) {
            $disk = 's3';
        } elseif (\Illuminate\Support\Facades\Storage::disk('r2_private')->exists($path)) {
            $disk = 'r2_private';
        }

        if ($disk) {
            $file = \Illuminate\Support\Facades\Storage::disk($disk)->get($path);
            @mkdir(dirname($cachedFile), 0755, true);
            @file_put_contents($cachedFile, $file);

            $mime = \Illuminate\Support\Facades\Storage::disk($disk)->mimeType($path) ?? 'image/jpeg';
            return response($file, 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=604800, immutable',
            ]);
        }
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::warning("Media streaming error for [{$path}]: " . $e->getMessage());
    }

    abort(404);
})->where('path', '.*')->name('media.show');
