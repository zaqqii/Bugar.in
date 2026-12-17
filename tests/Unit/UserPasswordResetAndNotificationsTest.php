<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\UserAnnouncement;
use App\Notifications\ResetPasswordNotification;
use App\Support\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserPasswordResetAndNotificationsTest extends TestCase
{
    public function test_reset_password_notification_builds_mail_for_regular_user(): void
    {
        $user = new User([
            'name' => 'Rina Atlet',
            'email' => 'rina@example.com',
            'role' => 'user',
        ]);

        $notification = new ResetPasswordNotification('tok-user-123', 'user');

        $this->assertSame(['mail'], $notification->via($user));

        $mail = $notification->toMail($user);
        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertSame('Atur Ulang Kata Sandi Akun — Bugar.in', $mail->subject);
        $this->assertSame('Halo, Rina Atlet!', $mail->greeting);
        $this->assertSame('Atur Ulang Kata Sandi', $mail->actionText);
        $this->assertStringContainsString('/auth/user/reset-password/tok-user-123', (string) $mail->actionUrl);
        $this->assertStringContainsString('email=rina%40example.com', (string) $mail->actionUrl);
    }

    public function test_reset_password_notification_uses_fallback_greeting_when_user_name_empty(): void
    {
        $user = new User([
            'name' => '',
            'email' => 'anon@example.com',
            'role' => 'user',
        ]);

        $mail = (new ResetPasswordNotification('tok-anon-456', 'user'))->toMail($user);

        $this->assertSame('Halo, Sobat Bugar!', $mail->greeting);
    }

    public function test_user_announcement_model_casts_table_and_relation(): void
    {
        $announcement = new UserAnnouncement([
            'type' => NotificationType::EVENT_REMINDER,
            'title' => 'Pengingat Lari Pagi',
            'body' => 'Mulai pukul 06:00 WIB',
            'data' => ['event_id' => 12, 'venue' => 'GBK'],
            'read_at' => '2026-12-17 07:00:00',
        ]);

        $this->assertSame('notifications', $announcement->getTable());
        $this->assertSame(['event_id' => 12, 'venue' => 'GBK'], $announcement->data);
        $this->assertInstanceOf(Carbon::class, $announcement->read_at);
        $this->assertTrue(method_exists($announcement, 'notifiable'));
    }

    public function test_notification_type_constants_cover_expected_events(): void
    {
        $this->assertSame('announcement', NotificationType::ANNOUNCEMENT);
        $this->assertSame('event_published', NotificationType::EVENT_PUBLISHED);
        $this->assertSame('event_cancelled', NotificationType::EVENT_CANCELLED);
        $this->assertSame('event_reminder', NotificationType::EVENT_REMINDER);
        $this->assertSame('schedule_reminder', NotificationType::SCHEDULE_REMINDER);
        $this->assertSame('schedule_cancelled', NotificationType::SCHEDULE_CANCELLED);
    }
}
