<?php

namespace Tests\Unit;

use App\Services\AttendanceService;
use Mockery;
use Tests\TestCase;

class ProviderScheduleNoShowCommandTest extends TestCase
{
    public function test_mark_no_shows_command_exits_early_when_enforcement_is_disabled(): void
    {
        config(['schedules.no_show_enforcement' => false]);

        $mock = Mockery::mock(AttendanceService::class);
        $mock->shouldNotReceive('markOverdueScheduleNoShows');
        $this->app->instance(AttendanceService::class, $mock);

        $this->artisan('schedules:mark-no-shows')
            ->expectsOutputToContain('nonaktif')
            ->assertExitCode(0);
    }

    public function test_mark_no_shows_command_runs_service_when_enforcement_is_enabled(): void
    {
        config(['schedules.no_show_enforcement' => true]);

        $mock = Mockery::mock(AttendanceService::class);
        $mock->shouldReceive('markOverdueScheduleNoShows')
            ->once()
            ->andReturn([
                'participants_marked' => 3,
                'schedules_processed' => 2,
            ]);
        $this->app->instance(AttendanceService::class, $mock);

        $this->artisan('schedules:mark-no-shows')
            ->expectsOutputToContain('3 peserta ditandai no_show pada 2 jadwal')
            ->assertExitCode(0);
    }
}
