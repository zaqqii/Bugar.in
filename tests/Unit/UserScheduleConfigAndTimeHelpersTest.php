<?php

namespace Tests\Unit;

use App\Models\Schedule;
use Carbon\Carbon;
use Tests\TestCase;

class UserScheduleConfigAndTimeHelpersTest extends TestCase
{
    public function test_schedules_configuration_values_are_sensible(): void
    {
        $this->assertGreaterThan(0, (int) config('schedules.cancel_deadline_hours'));
        $this->assertGreaterThan(0, (int) config('schedules.max_active_bookings'));
        $this->assertGreaterThan(0, (int) config('schedules.no_show_threshold'));
        $this->assertGreaterThan(0, (int) config('schedules.no_show_window_days'));
        $this->assertGreaterThan(0, (int) config('schedules.no_show_tolerance_minutes'));
        $this->assertGreaterThan(0, (int) config('schedules.checkin_window_before_minutes'));
        $this->assertGreaterThan(
            (int) config('schedules.checkin_token_rotate_seconds'),
            (int) config('schedules.checkin_token_ttl_seconds')
        );
        $this->assertGreaterThan(0, (int) config('schedules.default_event_duration_minutes'));
    }

    public function test_schedule_time_range_started_and_finished_helpers(): void
    {
        $futureSchedule = new Schedule([
            'date' => Carbon::now('Asia/Jakarta')->addDays(3)->toDateString(),
            'start_time' => '07:00:00',
            'end_time' => '09:00:00',
        ]);

        $this->assertFalse($futureSchedule->isStarted());
        $this->assertFalse($futureSchedule->isFinished());
        $this->assertSame('07:00', $futureSchedule->startsAt()->format('H:i'));
        $this->assertSame('09:00', $futureSchedule->endsAt()->format('H:i'));

        $pastSchedule = new Schedule([
            'date' => Carbon::now('Asia/Jakarta')->subDays(2)->toDateString(),
            'start_time' => '07:00:00',
            'end_time' => '09:00:00',
        ]);

        $this->assertTrue($pastSchedule->isStarted());
        $this->assertTrue($pastSchedule->isFinished());
    }

    public function test_schedule_day_label_resolves_from_date_and_fallback_day_of_week(): void
    {
        // 2026-12-17 adalah hari Kamis
        $dated = new Schedule([
            'date' => '2026-12-17',
            'start_time' => '07:00:00',
            'end_time' => '08:00:00',
        ]);
        $this->assertSame('Kamis', $dated->dayLabel());

        $fallback = new Schedule(['date' => null, 'day_of_week' => 'sunday']);
        $this->assertSame('Minggu', $fallback->dayLabel());
    }
}
