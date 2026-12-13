<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManageSchedulePageStageBTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeSchedule(bool $streakEnabled = true): array
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));

        $owner = User::factory()->create([
            'role' => 'community_owner',
            'is_active' => true,
        ]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Kelola Jadwal',
            'slug' => 'kelola-jadwal-' . Str::random(8),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        $schedule = Schedule::create([
            'community_id' => $community->id,
            'date' => '2026-12-01',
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

    private function addParticipant(Schedule $schedule, array $attributes = []): Participant
    {
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        return Participant::create(array_merge([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => Carbon::now('Asia/Jakarta'),
        ], $attributes));
    }

    public function test_kelola_jadwal_menampilkan_tidak_hadir_hanya_untuk_peserta_eligible(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(true);
        $registered = $this->addParticipant($schedule);
        $attended = $this->addParticipant($schedule, ['status' => 'attended']);

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.jadwal.show', $schedule));

        $response->assertOk()
            ->assertSee(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $registered]), false)
            ->assertDontSee(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $attended]), false);
    }

    public function test_kelola_jadwal_tidak_menampilkan_tidak_hadir_jika_streak_nonaktif(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(false);
        $participant = $this->addParticipant($schedule);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.jadwal.show', $schedule))
            ->assertOk()
            ->assertDontSee(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $participant]), false);
    }

    public function test_checkin_scanner_memanggil_endpoint_no_show_dan_menampilkan_no_show(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(true);
        $participant = $this->addParticipant($schedule, ['status' => 'no_show']);

        $this->actingAs($owner)
            ->get(route('penyedia-komunitas.jadwal.checkin', $schedule))
            ->assertOk()
            ->assertSee('doMarkNoShow(p)')
            ->assertSee('/checkin/no-show/__participant__')
            ->assertSee('no_show')
            ->assertDontSee('belum didukung oleh AttendanceService');
    }

    public function test_status_blokir_aktif_dan_legacy_ditampilkan_dan_tombol_blokir_disembunyikan(): void
    {
        ['owner' => $owner, 'community' => $community, 'schedule' => $schedule] = $this->makeSchedule();
        $temporary = $this->addParticipant($schedule);
        $permanent = $this->addParticipant($schedule);

        $until = Carbon::now('Asia/Jakarta')->addDay();
        foreach ([[$temporary, $until], [$permanent, null]] as [$participant, $blockedUntil]) {
            $block = new CommunityBlock();
            $block->forceFill([
                'community_id' => $community->id,
                'user_id' => $participant->user_id,
                'blocked_by' => $owner->id,
                'reason' => 'Pelanggaran aturan komunitas',
                'blocked_until' => $blockedUntil,
            ])->save();
        }

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.jadwal.show', $schedule));

        $response->assertOk()
            ->assertSee('Diblokir sampai ' . $temporary->user->communityBlocks()->first()->blockedUntilFormatted(), false)
            ->assertSee('Diblokir tanpa batas waktu')
            ->assertDontSee(route('penyedia-komunitas.jadwal.participants.block', [$schedule, $temporary]), false)
            ->assertDontSee(route('penyedia-komunitas.jadwal.participants.block', [$schedule, $permanent]), false);
    }

    public function test_no_show_dari_kelola_jadwal_menggunakan_backend_dan_pesan_flashnya(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(true);
        $participant = $this->addParticipant($schedule);
        Carbon::setTestNow(Carbon::parse('2026-12-01 18:00:00', 'Asia/Jakarta'));

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $participant]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Peserta ' . $participant->user->name . ' berhasil ditandai Tidak Hadir.');

        $this->assertSame('no_show', $participant->fresh()->status);
    }

    public function test_pesan_error_backend_tidak_hadir_ditampilkan_di_halaman_kelola(): void
    {
        ['owner' => $owner, 'schedule' => $schedule] = $this->makeSchedule(true);
        $participant = $this->addParticipant($schedule);
        $message = 'Penandaan tidak hadir belum dibuka sebelum sesi dimulai pukul 18:00 WIB.';

        $this->actingAs($owner)
            ->from(route('penyedia-komunitas.jadwal.show', $schedule))
            ->post(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $participant]))
            ->assertRedirect(route('penyedia-komunitas.jadwal.show', $schedule))
            ->assertSessionHas('error', $message);

        $this->get(route('penyedia-komunitas.jadwal.show', $schedule))
            ->assertOk()
            ->assertSee($message);
    }

    public function test_penyedia_komunitas_lain_tidak_dapat_memblokir_atau_menandai_tidak_hadir(): void
    {
        ['schedule' => $schedule] = $this->makeSchedule(true);
        $participant = $this->addParticipant($schedule);
        $otherProvider = User::factory()->create([
            'role' => 'community_owner',
            'is_active' => true,
        ]);

        $this->actingAs($otherProvider)
            ->post(route('penyedia-komunitas.jadwal.participants.block', [$schedule, $participant]))
            ->assertForbidden();

        $this->actingAs($otherProvider)
            ->post(route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $participant]))
            ->assertForbidden();
    }
}
