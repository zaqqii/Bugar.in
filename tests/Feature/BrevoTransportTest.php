<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class BrevoTransportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_notification_sends_via_brevo_https_api(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<msg-123@brevo>'], 201),
        ]);

        config([
            'mail.default' => 'brevo',
            'mail.from.address' => 'bugarin.notifikasi@gmail.com',
            'mail.from.name' => 'Bugar.in',
            'services.brevo.key' => 'xkeysib-test-key',
        ]);

        $user = User::factory()->create([
            'name' => 'Rifat Brevo',
            'email' => 'rifat@example.com',
            'role' => 'user',
            'is_active' => true,
        ]);

        $user->notify(new ResetPasswordNotification('sample-token-123', 'user'));

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'xkeysib-test-key')
                && ($data['sender']['email'] ?? null) === 'bugarin.notifikasi@gmail.com'
                && ($data['sender']['name'] ?? null) === 'Bugar.in'
                && ($data['to'][0]['email'] ?? null) === 'rifat@example.com'
                && str_contains((string) ($data['subject'] ?? ''), 'Atur Ulang Kata Sandi')
                && str_contains((string) ($data['htmlContent'] ?? ''), 'sample-token-123');
        });
    }

    public function test_brevo_transport_throws_exception_when_api_fails(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['message' => 'unauthorized'], 401),
        ]);

        config([
            'mail.default' => 'brevo',
            'mail.from.address' => 'bugarin.notifikasi@gmail.com',
            'mail.from.name' => 'Bugar.in',
            'services.brevo.key' => 'invalid-key',
        ]);

        $user = User::factory()->create([
            'email' => 'rifat@example.com',
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->expectException(TransportException::class);

        $user->notify(new ResetPasswordNotification('sample-token-123', 'user'));
    }
}
