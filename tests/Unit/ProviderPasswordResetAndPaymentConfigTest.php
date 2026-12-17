<?php

namespace Tests\Unit;

use App\Mail\Transport\BrevoTransport;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class ProviderPasswordResetAndPaymentConfigTest extends TestCase
{
    public function test_reset_password_notification_builds_host_portal_mail(): void
    {
        $host = new User([
            'name' => 'Budi Host',
            'email' => 'host@komunitas.id',
            'role' => 'community_owner',
        ]);

        $mail = (new ResetPasswordNotification('tok-host-789', 'penyedia-komunitas'))->toMail($host);

        $this->assertSame('Atur Ulang Kata Sandi Portal Komunitas — Bugar.in', $mail->subject);
        $this->assertSame('Halo, Budi Host!', $mail->greeting);
        $this->assertStringContainsString('/auth/penyedia-komunitas/reset-password/tok-host-789', (string) $mail->actionUrl);
        $this->assertStringContainsString('Penyedia Komunitas Bugar.in', implode(' ', $mail->introLines));

        $unnamedHost = new User(['name' => '', 'email' => 'host2@komunitas.id', 'role' => 'community_owner']);
        $fallbackMail = (new ResetPasswordNotification('tok-host-000', 'penyedia-komunitas'))->toMail($unnamedHost);
        $this->assertSame('Halo, Host Komunitas!', $fallbackMail->greeting);
    }

    public function test_payment_model_constants_and_payment_config_are_consistent(): void
    {
        $this->assertSame('event_registration', Payment::PURPOSE_EVENT_REGISTRATION);
        $this->assertSame('community_verification', Payment::PURPOSE_COMMUNITY_VERIFICATION);
        $this->assertSame('virtual_account', Payment::METHOD_VIRTUAL_ACCOUNT);
        $this->assertSame('qris', Payment::METHOD_QRIS);
        $this->assertSame('awaiting_proof', Payment::STATUS_AWAITING_PROOF);
        $this->assertSame('proof_uploaded', Payment::STATUS_PROOF_UPLOADED);
        $this->assertSame('approved', Payment::STATUS_APPROVED);
        $this->assertSame('rejected', Payment::STATUS_REJECTED);
        $this->assertSame('expired', Payment::STATUS_EXPIRED);

        $this->assertGreaterThan(0, (int) config('payment.payment_window_hours'));
        $this->assertGreaterThan(0, (int) config('payment.max_proof_attempts'));
        $this->assertIsArray(config('payment.admin_accounts'));
    }

    public function test_brevo_transport_string_name_and_empty_key_guard(): void
    {
        $transport = new BrevoTransport('');
        $this->assertSame('brevo', (string) $transport);

        $email = (new Email())
            ->from(new Address('sender@bugar.in', 'Bugar.in'))
            ->to(new Address('host@komunitas.id', 'Host'))
            ->subject('Test Subject')
            ->text('Test Body');

        $envelope = new Envelope(new Address('sender@bugar.in'), [new Address('host@komunitas.id')]);

        $this->expectException(TransportException::class);
        $transport->send($email, $envelope);
    }

    public function test_brevo_transport_sends_formatted_payload_with_http_fake(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<ok-1>'], 201),
        ]);

        $transport = new BrevoTransport('test-api-key');
        $email = (new Email())
            ->from(new Address('noreply@bugar.in', 'Bugar.in'))
            ->to(new Address('host@komunitas.id', 'Host Klub'))
            ->subject('Verifikasi Komunitas')
            ->html('<p>Halo Host</p>');

        $envelope = new Envelope(new Address('noreply@bugar.in'), [new Address('host@komunitas.id')]);
        $transport->send($email, $envelope);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'test-api-key')
                && ($data['sender']['email'] ?? null) === 'noreply@bugar.in'
                && ($data['to'][0]['email'] ?? null) === 'host@komunitas.id'
                && ($data['subject'] ?? null) === 'Verifikasi Komunitas';
        });
    }
}
