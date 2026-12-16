<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetEmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_forgot_password_renders_custom_html_email_and_reset_link_works(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'name' => 'Rifat Tester',
            'email' => 'rifat@example.com',
            'role' => 'user',
            'is_active' => true,
            'password' => Hash::make('old-password-123'),
        ]);

        $this->post(route('auth.user.password.email'), [
            'email' => 'rifat@example.com',
        ])->assertRedirect();

        $sentNotification = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$sentNotification) {
            $sentNotification = $notification;

            return true;
        });

        $this->assertNotNull($sentNotification);

        $mailMessage = $sentNotification->toMail($user);
        $html = $mailMessage->render();

        $expectedUrl = route('auth.user.password.reset', [
            'token' => $sentNotification->token,
            'email' => $user->email,
        ]);

        $this->assertStringContainsString('Bugar<span style="color:#67E8F9;">.in</span>', $html);
        $this->assertStringContainsString('Rifat Tester', $html);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $html);
        $this->assertStringContainsString('60 menit', $html);
        $this->assertStringContainsString(e($expectedUrl), $html);

        // Buka halaman reset password dari link di email
        $this->get($expectedUrl)
            ->assertOk()
            ->assertSee('Buat Kata Sandi Baru')
            ->assertSee('rifat@example.com');

        // Submit kata sandi baru
        $this->post(route('auth.user.password.update'), [
            'token' => $sentNotification->token,
            'email' => 'rifat@example.com',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertRedirect(route('auth.user.login'));

        $user->refresh();
        $this->assertTrue(Hash::check('new-password-456', $user->password));
    }

    public function test_penyedia_forgot_password_uses_penyedia_reset_route(): void
    {
        Notification::fake();

        $host = User::factory()->create([
            'name' => 'Host Komunitas',
            'email' => 'host@example.com',
            'role' => 'community_owner',
            'is_active' => true,
        ]);

        $this->post(route('auth.penyedia-komunitas.password.email'), [
            'email' => 'host@example.com',
        ])->assertRedirect();

        $sentNotification = null;
        Notification::assertSentTo($host, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$sentNotification) {
            $sentNotification = $notification;

            return true;
        });

        $this->assertNotNull($sentNotification);
        $html = $sentNotification->toMail($host)->render();

        $expectedUrl = route('auth.penyedia-komunitas.password.reset', [
            'token' => $sentNotification->token,
            'email' => $host->email,
        ]);

        $this->assertStringContainsString(e($expectedUrl), $html);
        $this->get($expectedUrl)->assertOk();
    }
}
