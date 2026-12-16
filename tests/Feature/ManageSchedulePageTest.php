<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManageSchedulePageTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeSchedule(bool $verified, bool $streakEnabled): array
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00', 'Asia/Jakarta'));

        $owner = User::factory()->create(['role' => 'community_owner']);
        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Kelola Jadwal',
            'slug' => 'kelola-jadwal-' . Str::random(8),
            'sport_category' => 'futsal',
            'verification_status' => $verified ? 'verified' : 'pending',
            'is_active' => true,
            'is_public' => true,
        ]);
        $schedule = Schedule::create([
            'community_id' => $community->id,
            'date' => '2026-12-07',
            'title' => 'Latihan Sore',
            'level' => 'all_levels',
            'location' => 'Lapangan Utama',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'capacity' => 12,
            'status' => 'open',
            'is_active' => true,
            'streak_enabled' => $streakEnabled,
        ]);

        return compact('owner', 'community', 'schedule');
    }

    public function test_verified_streak_schedule_shows_checkin_action_on_manage_page(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(true, true);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.jadwal.show', $schedule))
            ->assertOk()
            ->assertSee('Kelola Jadwal')
            ->assertSee('Buka halaman check-in');
    }

    public function test_unverified_community_does_not_show_qr_checkin_action(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(false, true);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.jadwal.show', $schedule))
            ->assertOk()
            ->assertSee('QR tidak tersedia untuk jadwal ini')
            ->assertDontSee('Buka halaman check-in');
    }

    public function test_batasi_kuota_jadwal_berfungsi_dari_penyedia_hingga_batas_slot_user(): void
    {
        ['owner' => $owner, 'community' => $community] = $this->makeSchedule(true, false);
        $date = Carbon::now('Asia/Jakarta')->addDays(2)->toDateString();

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.store'), [
                'title' => 'Latihan Kuota Terbatas',
                'level' => 'all_levels',
                'location' => 'Lapangan Utama',
                'date' => $date,
                'start_time' => '08:00',
                'end_time' => '10:00',
                'capacity_type' => 'limited',
                'capacity' => 2,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $schedule = Schedule::where('community_id', $community->id)
            ->where('title', 'Latihan Kuota Terbatas')
            ->firstOrFail();

        $this->assertSame(2, $schedule->capacity);
        $this->assertSame('open', $schedule->status);
        $this->assertSame(2, $schedule->remainingSlots());

        $u1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $u2 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $u3 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($u1)->post(route('user.schedules.join', $schedule))->assertSessionHas('success');
        $this->assertSame(1, $schedule->fresh()->remainingSlots());

        $this->actingAs($u2)->post(route('user.schedules.join', $schedule))->assertSessionHas('success');
        $this->assertTrue($schedule->fresh()->isFull());
        $this->assertSame('full', $schedule->fresh()->status);

        $this->actingAs($u3)->post(route('user.schedules.join', $schedule))
            ->assertSessionHas('error', 'Mohon maaf, kuota peserta untuk sesi latihan ini sudah penuh.');

        // Tambah kuota menjadi 3 -> status kembali open & u3 bisa gabung
        $this->actingAs($owner)
            ->put(route('penyedia-komunitas.jadwal.update', $schedule), [
                'title' => 'Latihan Kuota Terbatas',
                'level' => 'all_levels',
                'location' => 'Lapangan Utama',
                'date' => $date,
                'start_time' => '08:00',
                'end_time' => '10:00',
                'capacity_type' => 'limited',
                'capacity' => 3,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertSame('open', $schedule->fresh()->status);
        $this->actingAs($u3)->post(route('user.schedules.join', $schedule))->assertSessionHas('success');
        $this->assertTrue($schedule->fresh()->isFull());
    }
}
