<?php

namespace Tests\Unit;

use App\Models\Event;
use Carbon\Carbon;
use Tests\TestCase;

class ProviderEventRegistrationAndAttendanceWindowTest extends TestCase
{
    public function test_attendance_window_calculates_checkin_and_noshow_boundaries(): void
    {
        $incomplete = new Event(['event_date' => null, 'start_time' => null]);
        $this->assertNull($incomplete->attendanceWindow());

        $event = new Event([
            'timezone' => 'WIB',
            'event_date' => '2026-09-20',
            'start_time' => '08:00:00',
            'end_time' => '11:00:00',
        ]);

        $window = $event->attendanceWindow();
        $this->assertNotNull($window);
        $this->assertSame('Asia/Jakarta', $window['timezone']);
        $this->assertSame('2026-09-20 07:30:00', $window['checkin_start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-20 08:00:00', $window['noshow_start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-21 11:00:00', $window['checkin_end']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-21 11:00:00', $window['noshow_end']->format('Y-m-d H:i:s'));
    }

    public function test_registration_deadline_expands_midnight_date_to_end_of_day(): void
    {
        $noDeadline = new Event(['registration_close_at' => null]);
        $this->assertNull($noDeadline->registrationDeadline());

        $dateOnly = new Event([
            'registration_close_at' => Carbon::parse('2026-09-18 00:00:00', 'Asia/Jakarta'),
        ]);
        $this->assertSame('2026-09-18 23:59:59', $dateOnly->registrationDeadline()?->format('Y-m-d H:i:s'));

        $specificTime = new Event([
            'registration_close_at' => Carbon::parse('2026-09-18 15:30:00', 'Asia/Jakarta'),
        ]);
        $this->assertSame('2026-09-18 15:30:00', $specificTime->registrationDeadline()?->format('Y-m-d H:i:s'));
    }

    public function test_is_registration_closed_and_is_finished_evaluate_status_and_deadlines(): void
    {
        $this->assertTrue((new Event(['status' => 'registration_closed']))->isRegistrationClosed());
        $this->assertTrue((new Event(['status' => 'cancelled']))->isRegistrationClosed());
        $this->assertFalse((new Event(['status' => 'draft']))->isRegistrationClosed());

        $openPublished = new Event([
            'status' => 'published',
            'event_date' => Carbon::now('Asia/Jakarta')->addDays(10)->toDateString(),
            'start_time' => '07:00:00',
            'end_time' => '10:00:00',
            'registration_close_at' => Carbon::now('Asia/Jakarta')->addDays(5),
        ]);
        $this->assertFalse($openPublished->isFinished());
        $this->assertFalse($openPublished->isRegistrationClosed());

        $expiredPublished = new Event([
            'status' => 'published',
            'event_date' => Carbon::now('Asia/Jakarta')->addDays(10)->toDateString(),
            'start_time' => '07:00:00',
            'end_time' => '10:00:00',
            'registration_close_at' => Carbon::now('Asia/Jakarta')->subHour(),
        ]);
        $this->assertTrue($expiredPublished->isRegistrationClosed());
    }
}
