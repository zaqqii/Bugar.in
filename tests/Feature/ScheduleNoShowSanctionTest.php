<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduleNoShowSanctionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeVerifiedCommunity(): Community
    {
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);

        return Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Sanksi ' . Str::random(5),
            'slug' => 'komunitas-sanksi-' . Str::random(6),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);
    }

    private function makePastScheduleWithParticipant(Community $community, User $user, string $date): Participant
    {
        $schedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Sesi ' . $date,
            'day_of_week' => 'sunday',
            'date' => $date,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'streak_enabled' => true,
            'status' => 'open',
        ]);

        return Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => Carbon::parse($date . ' 06:00:00', config('app.timezone', 'Asia/Jakarta'))->subDay(),
        ]);
    }

    public function test_sanksi_join_blocked_until_diterapkan_tepat_sekali_saat_mencapai_ambang_config(): void
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $threshold = (int) config('schedules.no_show_threshold', 3);
        $durationMonths = (int) config('schedules.block_duration_months', 1);

        config(['schedules.no_show_enforcement' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', $tz));

        $community = $this->makeVerifiedCommunity();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true, 'join_blocked_until' => null]);

        // Tambah no_show satu per satu sampai mencapai threshold dari config
        for ($i = 1; $i <= $threshold; $i++) {
            $date = Carbon::now($tz)->subDays($threshold - $i + 1)->toDateString();
            $this->makePastScheduleWithParticipant($community, $user, $date);

            $this->artisan('schedules:mark-no-shows')->assertSuccessful();
            $user->refresh();

            if ($i < $threshold) {
                $this->assertNull($user->join_blocked_until, "User seharusnya belum diblokir pada no_show ke-{$i}.");
            } else {
                $this->assertNotNull($user->join_blocked_until, "User seharusnya diblokir pada no_show ke-{$i}.");
                $this->assertTrue(
                    $user->join_blocked_until->equalTo(Carbon::now($tz)->addMonths($durationMonths))
                );
            }
        }

        $firstBlockedUntil = $user->fresh()->join_blocked_until;

        // Jalankan command lagi di waktu berbeda -> join_blocked_until tidak boleh diperpanjang
        Carbon::setTestNow(Carbon::parse('2026-12-14 14:00:00', $tz));
        $this->artisan('schedules:mark-no-shows')->assertSuccessful();
        $this->assertTrue($firstBlockedUntil->equalTo($user->fresh()->join_blocked_until));
    }

    public function test_user_dengan_join_blocked_until_aktif_tidak_berubah_saat_command_dijalankan(): void
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $threshold = (int) config('schedules.no_show_threshold', 3);

        config(['schedules.no_show_enforcement' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', $tz));

        $existingBlockUntil = Carbon::parse('2027-02-01 12:00:00', $tz);
        $community = $this->makeVerifiedCommunity();
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
            'join_blocked_until' => $existingBlockUntil,
        ]);

        for ($i = 1; $i <= $threshold; $i++) {
            $date = Carbon::now($tz)->subDays($i)->toDateString();
            $this->makePastScheduleWithParticipant($community, $user, $date);
        }

        $this->artisan('schedules:mark-no-shows')->assertSuccessful();

        $this->assertTrue($existingBlockUntil->equalTo($user->fresh()->join_blocked_until));
    }
}
