<?php

namespace Tests\Feature;

use App\Exceptions\CheckinException;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class SecurityFinalTest extends TestCase
{
    use RefreshDatabase;

    private function mockSocialiteUser(string $id, string $email, string $name = 'Google User'): void
    {
        $socialiteUser = Mockery::mock(SocialiteUser::class);
        $socialiteUser->shouldReceive('getId')->andReturn($id);
        $socialiteUser->shouldReceive('getEmail')->andReturn($email);
        $socialiteUser->shouldReceive('getName')->andReturn($name);
        $socialiteUser->shouldReceive('getAvatar')->andReturn(null);

        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_sec01_google_oauth_state_validation(): void
    {
        $this->mockSocialiteUser('gid-state-1', 'stateuser@example.com');

        // Missing state
        $this->get('/auth/google/callback')->assertRedirect(route('auth.user.login'));

        // Invalid state
        $invalidState = base64_encode(json_encode(['nonce' => 'wrong-nonce', 'role' => 'community_owner']));
        $this->withSession(['google_oauth_state' => ['nonce' => 'real-nonce', 'role' => 'user']])
            ->get('/auth/google/callback?state=' . $invalidState)
            ->assertRedirect(route('auth.user.login'));

        // Valid state works once, then cannot be reused
        $validState = base64_encode(json_encode(['nonce' => 'real-nonce', 'role' => 'user']));
        $this->withSession(['google_oauth_state' => ['nonce' => 'real-nonce', 'role' => 'user']])
            ->get('/auth/google/callback?state=' . $validState)
            ->assertRedirect(route('auth.user.google-complete'));

        // Reuse same state fails because session()->pull() consumed it
        $this->get('/auth/google/callback?state=' . $validState)
            ->assertRedirect(route('auth.user.login'));
    }

    public function test_sec02_google_account_cannot_login_or_register_manually_or_reset_password(): void
    {
        $googleUser = User::factory()->create([
            'email' => 'googleonly@example.com',
            'google_id' => 'gid-123',
            'password' => null,
            'role' => 'user',
            'is_active' => true,
        ]);

        // Manual login rejected with generic message
        $this->post(route('auth.user.login.post'), [
            'login' => 'GOOGLEONLY@example.com',
            'password' => 'anything123',
        ])->assertSessionHasErrors(['login' => 'Email atau password salah.']);
        $this->assertGuest();

        // Manual registration rejected (case-insensitive)
        $this->post(route('auth.user.register.post'), [
            'nama' => 'Budi Santoso',
            'username' => 'budi_santoso',
            'email' => 'GOOGLEONLY@example.com',
            'whatsapp' => '081234567890',
            'gender' => 'male',
            'date_of_birth' => '1995-01-01',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
        ])->assertSessionHasErrors(['email' => 'Email sudah digunakan.']);

        // Password reset does not create token for Google account
        $this->post('/auth/user/forgot-password', [
            'email' => 'googleonly@example.com',
        ])->assertSessionHas('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'googleonly@example.com']);
    }

    public function test_sec02_manual_account_cannot_use_google_login_and_data_unchanged(): void
    {
        $manualUser = User::factory()->create([
            'email' => 'manual@example.com',
            'google_id' => null,
            'password' => Hash::make('SecretPass123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->mockSocialiteUser('gid-attacker', 'MANUAL@example.com');
        $state = base64_encode(json_encode(['nonce' => 'n1', 'role' => 'user']));

        $this->withSession(['google_oauth_state' => ['nonce' => 'n1', 'role' => 'user']])
            ->get('/auth/google/callback?state=' . $state)
            ->assertRedirect(route('auth.user.login'))
            ->assertSessionHas('error', 'Email ini terdaftar dengan login manual. Silakan masuk memakai email dan password.');

        $manualUser->refresh();
        $this->assertNull($manualUser->google_id);
        $this->assertTrue(Hash::check('SecretPass123', $manualUser->password));
    }

    public function test_sec02_new_google_user_has_null_password_and_admin_rejected(): void
    {
        $this->mockSocialiteUser('gid-new-1', 'NewGoogle@example.com', 'New Google');
        $state = base64_encode(json_encode(['nonce' => 'n2', 'role' => 'user']));

        $this->withSession(['google_oauth_state' => ['nonce' => 'n2', 'role' => 'user']])
            ->get('/auth/google/callback?state=' . $state)
            ->assertRedirect(route('auth.user.google-complete'));

        $this->post(route('auth.user.google-complete.post'), [
            'username' => 'new_google_user',
            'whatsapp' => '081234567891',
            'gender' => 'male',
            'date_of_birth' => '1998-05-05',
            'terms' => '1',
        ])->assertRedirect(route('user.onboarding.sports'));

        $created = User::where('email', 'newgoogle@example.com')->first();
        $this->assertNotNull($created);
        $this->assertNull($created->password);
        $this->assertSame('gid-new-1', $created->google_id);

        $this->app['auth']->guard()->logout();
        $this->flushSession();

        // Admin rejected from Google Login
        User::factory()->create([
            'email' => 'admin@example.com',
            'google_id' => 'gid-admin',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->mockSocialiteUser('gid-admin', 'admin@example.com');
        $state2 = base64_encode(json_encode(['nonce' => 'n3', 'role' => 'user']));
        $this->withSession(['google_oauth_state' => ['nonce' => 'n3', 'role' => 'user']])
            ->get('/auth/google/callback?state=' . $state2)
            ->assertRedirect(route('auth.user.login'))
            ->assertSessionHas('error', 'Akun admin tidak dapat masuk menggunakan Google Login.');
    }

    public function test_sec03_checkin_internal_error_hides_exception_message_but_keeps_checkin_exception(): void
    {
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);
        $community = Community::forceCreate([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Test',
            'slug' => 'komunitas-test',
            'sport_category' => 'lari',
            'city' => 'Jakarta Selatan',
            'is_active' => true,
            'is_public' => true,
            'verification_status' => 'verified',
        ]);
        $schedule = Schedule::forceCreate([
            'community_id' => $community->id,
            'title' => 'Lari Pagi',
            'day_of_week' => 'Senin',
            'date' => now()->toDateString(),
            'start_time' => '07:00',
            'end_time' => '08:00',
            'location' => 'GBK',
            'is_active' => true,
        ]);

        $mockService = Mockery::mock(AttendanceService::class);
        $mockService->shouldReceive('checkInByToken')
            ->once()
            ->andThrow(new \RuntimeException('SQLSTATE[42P01]: secret internal table'));
        $this->app->instance(AttendanceService::class, $mockService);

        $this->actingAs($owner)
            ->postJson(route('penyedia-komunitas.jadwal.checkin.scan', $schedule), ['qr_token' => 'dummy'])
            ->assertStatus(500)
            ->assertJsonMissing(['message' => 'SQLSTATE[42P01]: secret internal table'])
            ->assertJson(['success' => false, 'error_code' => 'system_error']);

        // CheckinException message is preserved
        $mockService2 = Mockery::mock(AttendanceService::class);
        $mockService2->shouldReceive('checkInByToken')
            ->once()
            ->andThrow(new CheckinException('QR Code sudah kedaluwarsa.', 'expired_qr', 422));
        $this->app->instance(AttendanceService::class, $mockService2);

        $this->actingAs($owner)
            ->postJson(route('penyedia-komunitas.jadwal.checkin.scan', $schedule), ['qr_token' => 'dummy'])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'message' => 'QR Code sudah kedaluwarsa.']);
    }

    public function test_sec05_legacy_social_routes_removed_and_google_route_active(): void
    {
        $this->assertFalse(Route::has('auth.social.redirect'));
        $this->assertFalse(Route::has('auth.social.google.callback'));
        $this->assertTrue(Route::has('auth.google.redirect'));
        $this->assertTrue(Route::has('auth.google.callback'));
    }

    public function test_suspended_account_redirects_to_suspended_page_and_wrong_password_does_not_leak(): void
    {
        $suspendedUser = User::factory()->create([
            'email' => 'suspended@example.com',
            'password' => Hash::make('ValidPass123'),
            'role' => 'user',
            'is_active' => false,
            'suspended_reason' => 'Pelanggaran berulang',
        ]);

        // Wrong password -> generic error, not suspended page
        $this->post(route('auth.user.login.post'), [
            'login' => 'suspended@example.com',
            'password' => 'WrongPass',
        ])->assertSessionHasErrors(['login' => 'Email atau password salah.']);

        // Valid password -> redirected to account.suspended with reason
        $this->post(route('auth.user.login.post'), [
            'login' => 'suspended@example.com',
            'password' => 'ValidPass123',
        ])->assertRedirect(route('account.suspended'))
            ->assertSessionHas('suspended_reason', 'Pelanggaran berulang');

        // Suspended page renders required text and mailto link
        $this->withSession(['suspended_reason' => 'Pelanggaran berulang'])
            ->get(route('account.suspended'))
            ->assertOk()
            ->assertSee('Akun Anda ditangguhkan karena diduga tidak sesuai dengan Syarat dan Ketentuan Layanan Bugar.in.')
            ->assertSee('mailto:bugarin.notifikasi@gmail.com');
    }
}
