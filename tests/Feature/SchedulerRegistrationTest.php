<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchedulerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_command_schedules_mark_no_shows_terdaftar_tiap_lima_menit_dengan_without_overlapping(): void
    {
        /** @var ConsoleSchedule $schedule */
        $schedule = app(ConsoleSchedule::class);

        $event = collect($schedule->events())->first(function ($item) {
            return str_contains((string) $item->command, 'schedules:mark-no-shows');
        });

        $this->assertNotNull($event, 'Command schedules:mark-no-shows harus terdaftar di scheduler.');
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping, 'Scheduler schedules:mark-no-shows wajib memakai withoutOverlapping.');
    }

    public function test_command_tidak_mengubah_data_saat_no_show_enforcement_false(): void
    {
        config(['schedules.no_show_enforcement' => false]);

        $tz = config('app.timezone', 'Asia/Jakarta');
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', $tz));

        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);
        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Scheduler ' . Str::random(5),
            'slug' => 'komunitas-scheduler-' . Str::random(6),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        $schedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Sesi Uji Flag Mati',
            'day_of_week' => 'sunday',
            'date' => '2026-12-13',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => true,
            'status' => 'open',
        ]);

        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => now()->subDays(2),
        ]);

        $this->artisan('schedules:mark-no-shows')->assertSuccessful();

        $this->assertSame('registered', $participant->fresh()->status);
        $this->assertSame('open', $schedule->fresh()->status);
    }
}
