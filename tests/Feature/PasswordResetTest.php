<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_pengguna_dan_penyedia_menautkan_lupa_kata_sandi(): void
    {
        $userLogin = $this->get(route('auth.user.login'));
        $userLogin->assertOk();
        $userLogin->assertSee(route('auth.user.password.request'), false);

        $hostLogin = $this->get(route('auth.penyedia-komunitas.login'));
        $hostLogin->assertOk();
        $hostLogin->assertSee(route('auth.penyedia-komunitas.password.request'), false);
    }

    public function test_halaman_lupa_kata_sandi_pengguna_dan_penyedia_dapat_dibuka(): void
    {
        $userForgot = $this->get(route('auth.user.password.request'));
        $userForgot->assertOk();
        $userForgot->assertSee('Lupa Kata Sandi?');
        $userForgot->assertSee(route('auth.user.password.email'), false);

        $hostForgot = $this->get(route('auth.penyedia-komunitas.password.request'));
        $hostForgot->assertOk();
        $hostForgot->assertSee('Lupa Kata Sandi?');
        $hostForgot->assertSee(route('auth.penyedia-komunitas.password.email'), false);
    }

    public function test_kirim_tautan_reset_untuk_pengguna_aktif_mengirim_notifikasi(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'role'      => 'user',
            'email'     => 'member@bugar.test',
            'password'  => Hash::make('sandiLama123'),
            'is_active' => true,
        ]);

        $response = $this->post(route('auth.user.password.email'), [
            'email' => 'MEMBER@bugar.test',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $mail = $notification->toMail($user);

            return $notification->audience === 'user'
                && str_contains($mail->actionUrl, '/auth/user/reset-password/' . $notification->token)
                && str_contains($mail->actionUrl, urlencode($user->email));
        });

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'member@bugar.test',
        ]);
    }

    public function test_kirim_tautan_reset_untuk_penyedia_aktif_mengirim_notifikasi(): void
    {
        Notification::fake();

        $owner = User::factory()->create([
            'role'      => 'community_owner',
            'email'     => 'host@komunitas.test',
            'password'  => Hash::make('sandiLama123'),
            'is_active' => true,
        ]);

        $response = $this->post(route('auth.penyedia-komunitas.password.email'), [
            'email' => 'HOST@komunitas.test',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        Notification::assertSentTo($owner, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($owner) {
            $mail = $notification->toMail($owner);

            return $notification->audience === 'penyedia-komunitas'
                && str_contains($mail->actionUrl, '/auth/penyedia-komunitas/reset-password/' . $notification->token)
                && str_contains($mail->actionUrl, urlencode($owner->email));
        });

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'host@komunitas.test',
        ]);
    }

    public function test_isolasi_role_akun_nonaktif_admin_dan_email_tidak_terdaftar(): void
    {
        Notification::fake();

        User::factory()->create(['role' => 'user', 'email' => 'member@bugar.test', 'is_active' => true]);
        User::factory()->create(['role' => 'community_owner', 'email' => 'host@komunitas.test', 'is_active' => true]);
        User::factory()->create(['role' => 'admin', 'email' => 'admin@bugar.test', 'is_active' => true]);
        User::factory()->create(['role' => 'user', 'email' => 'suspended.user@bugar.test', 'is_active' => false]);
        User::factory()->create(['role' => 'community_owner', 'email' => 'suspended.host@komunitas.test', 'is_active' => false]);

        // Endpoint penyedia menolak user biasa, admin, suspended, dan email tidak terdaftar
        foreach (['member@bugar.test', 'admin@bugar.test', 'suspended.host@komunitas.test', 'tidakada@bugar.test'] as $email) {
            $this->post(route('auth.penyedia-komunitas.password.email'), ['email' => $email])
                ->assertRedirect()
                ->assertSessionHas('status');
        }

        // Endpoint user menolak penyedia, admin, suspended, dan email tidak terdaftar
        foreach (['host@komunitas.test', 'admin@bugar.test', 'suspended.user@bugar.test', 'tidakada@bugar.test'] as $email) {
            $this->post(route('auth.user.password.email'), ['email' => $email])
                ->assertRedirect()
                ->assertSessionHas('status');
        }

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_reset_kata_sandi_pengguna_berhasil_dan_bisa_login_kembali(): void
    {
        $user = User::factory()->create([
            'role'           => 'user',
            'email'          => 'member.reset@bugar.test',
            'password'       => Hash::make('sandiLama123'),
            'remember_token' => 'token-lama-user',
            'is_active'      => true,
        ]);

        $token = Password::broker()->createToken($user);

        $this->get(route('auth.user.password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]))->assertOk()->assertSee('Buat Kata Sandi Baru');

        $response = $this->post(route('auth.user.password.update'), [
            'token'                 => $token,
            'email'                 => $user->email,
            'password'              => 'sandiBaruUser123',
            'password_confirmation' => 'sandiBaruUser123',
        ]);

        $response->assertRedirect(route('auth.user.login'));
        $response->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('sandiBaruUser123', $user->password));
        $this->assertNotSame('token-lama-user', $user->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->post(route('auth.user.login.post'), [
            'form_type' => 'login',
            'login'     => $user->email,
            'password'  => 'sandiBaruUser123',
        ])->assertRedirect(route('user.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_reset_kata_sandi_penyedia_berhasil_dan_bisa_login_kembali(): void
    {
        $owner = User::factory()->create([
            'role'           => 'community_owner',
            'email'          => 'host.reset@komunitas.test',
            'password'       => Hash::make('sandiLama123'),
            'remember_token' => 'token-lama-host',
            'is_active'      => true,
        ]);

        $token = Password::broker()->createToken($owner);

        $this->get(route('auth.penyedia-komunitas.password.reset', [
            'token' => $token,
            'email' => $owner->email,
        ]))->assertOk()->assertSee('Buat Kata Sandi Baru');

        $response = $this->post(route('auth.penyedia-komunitas.password.update'), [
            'token'                 => $token,
            'email'                 => $owner->email,
            'password'              => 'sandiBaruHost456',
            'password_confirmation' => 'sandiBaruHost456',
        ]);

        $response->assertRedirect(route('auth.penyedia-komunitas.login'));
        $response->assertSessionHas('success');

        $owner->refresh();
        $this->assertTrue(Hash::check('sandiBaruHost456', $owner->password));
        $this->assertNotSame('token-lama-host', $owner->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $owner->email]);

        $this->post(route('auth.penyedia-komunitas.login.post'), [
            'form_type' => 'login',
            'email'     => $owner->email,
            'password'  => 'sandiBaruHost456',
        ])->assertRedirect(route('penyedia-komunitas.dashboard'));

        $this->assertAuthenticatedAs($owner);
    }

    public function test_reset_ditolak_jika_token_palsu_atau_lintas_role(): void
    {
        $user = User::factory()->create([
            'role'      => 'user',
            'email'     => 'member.cross@bugar.test',
            'password'  => Hash::make('sandiUser123'),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'role'      => 'admin',
            'email'     => 'admin.blocked@bugar.test',
            'password'  => Hash::make('adminAsli123'),
            'is_active' => true,
        ]);

        $userToken = Password::broker()->createToken($user);
        $adminToken = Password::broker()->createToken($admin);

        // Token user dipakai di endpoint penyedia -> ditolak
        $this->post(route('auth.penyedia-komunitas.password.update'), [
            'token'                 => $userToken,
            'email'                 => $user->email,
            'password'              => 'sandiBaru999',
            'password_confirmation' => 'sandiBaru999',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('sandiUser123', $user->fresh()->password));

        // Token admin dipakai di endpoint user -> ditolak
        $this->post(route('auth.user.password.update'), [
            'token'                 => $adminToken,
            'email'                 => $admin->email,
            'password'              => 'hackedAdmin123',
            'password_confirmation' => 'hackedAdmin123',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('adminAsli123', $admin->fresh()->password));
    }

    public function test_validasi_kata_sandi_baru_dan_konfirmasi(): void
    {
        $this->post(route('auth.user.password.update'), [
            'token'                 => 'dummy-token',
            'email'                 => 'member@bugar.test',
            'password'              => '1234',
            'password_confirmation' => 'berbeda',
        ])->assertSessionHasErrors(['password']);
    }

    public function test_kegagalan_pengiriman_email_reset_membersihkan_token_dan_tidak_crash(): void
    {
        config([
            'mail.default' => 'brevo',
            'services.brevo.key' => '',
        ]);

        $user = User::factory()->create([
            'role'      => 'user',
            'email'     => 'gagal.kirim@bugar.test',
            'is_active' => true,
        ]);

        $response = $this->post(route('auth.user.password.email'), [
            'email' => $user->email,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);
    }
}
