<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $audience = 'user',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expireMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);
        $isHost = $this->audience === 'penyedia-komunitas';

        $resetRoute = $isHost
            ? 'auth.penyedia-komunitas.password.reset'
            : 'auth.user.password.reset';

        $resetUrl = route($resetRoute, [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $subject = $isHost
            ? 'Atur Ulang Kata Sandi Portal Komunitas — Bugar.in'
            : 'Atur Ulang Kata Sandi Akun — Bugar.in';

        $accountLabel = $isHost ? 'Penyedia Komunitas Bugar.in' : 'Bugar.in';
        $fallbackGreeting = $isHost ? 'Host Komunitas' : 'Sobat Bugar';

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Halo, ' . ($notifiable->name ?: $fallbackGreeting) . '!')
            ->line("Kami menerima permintaan untuk mengatur ulang kata sandi akun {$accountLabel} kamu.")
            ->action('Atur Ulang Kata Sandi', $resetUrl)
            ->line("Tautan atur ulang kata sandi ini hanya berlaku selama {$expireMinutes} menit.")
            ->line('Jika kamu tidak pernah meminta pengaturan ulang kata sandi, abaikan email ini. Kata sandi akun kamu tidak akan berubah.')
            ->salutation("Salam bugar,\nTim Bugar.in");
    }
}
