<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParticipantBlockExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeCommunitySetup(): array
    {
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);
        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Blokir ' . Str::random(5),
            'slug' => 'komunitas-blokir-' . Str::random(6),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        $schedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Sesi Pagi',
            'day_of_week' => 'sunday',
            'date' => now()->addDays(2)->toDateString(),
            'start_time' => '06:00',
            'end_time' => '08:00',
            'location' => 'GBK',
            'capacity' => 20,
            'is_active' => true,
            'status' => 'open',
        ]);

        $event = Event::create([
            'community_id' => $community->id,
            'title' => 'Event Lari ' . Str::random(4),
            'slug' => 'event-lari-' . Str::random(6),
            'type' => 'fun_match',
            'event_date' => now()->addDays(5)->toDateString(),
            'registration_close_at' => now()->addDays(4)->toDateString(),
            'start_time' => '06:00',
            'location' => 'Monas',
            'capacity' => 20,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
        ]);

        return [$owner, $community, $schedule, $event];
    }

    public function test_blokir_aktif_menolak_join_schedule_event_dan_komunitas_dengan_waktu_berakhir(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community, $schedule, $event] = $this->makeCommunitySetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true, 'join_blocked_until' => null]);

        $block = new CommunityBlock();
        $block->forceFill([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'blocked_by' => $owner->id,
            'reason' => 'Terlambat berulang kali',
            'blocked_until' => now()->addDay(),
        ])->save();

        $expectedUntil = $block->blockedUntilFormatted();

        $schedResp = $this->actingAs($user)->post(route('user.schedules.join', $schedule));
        $schedResp->assertSessionHas('error');
        $this->assertStringContainsString($expectedUntil, session('error'));

        $eventResp = $this->actingAs($user)->post(route('user.events.join', $event));
        $eventResp->assertSessionHas('error');
        $this->assertStringContainsString($expectedUntil, session('error'));

        $commResp = $this->actingAs($user)->post(route('user.communities.join', $community->id));
        $commResp->assertSessionHas('error');
        $this->assertStringContainsString($expectedUntil, session('error'));
    }

    public function test_blokir_kedaluwarsa_mengizinkan_join_kembali(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community, $schedule, $event] = $this->makeCommunitySetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $block = new CommunityBlock();
        $block->forceFill([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'blocked_by' => $owner->id,
            'reason' => 'Blokir 1 hari',
            'blocked_until' => now()->addDay(),
        ])->save();

        // Setelah 1 hari berlalu
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:01'));

        $this->actingAs($user)->post(route('user.schedules.join', $schedule))->assertSessionHas('success');
        $this->actingAs($user)->post(route('user.communities.join', $community->id))->assertSessionHas('success');

        // Event pada hari berbeda agar tidak bentrok jadwal
        $otherDayEvent = Event::create([
            'community_id' => $community->id,
            'title' => 'Event Hari Lain',
            'slug' => 'event-hari-lain-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => now()->addDays(7)->toDateString(),
            'registration_close_at' => now()->addDays(6)->toDateString(),
            'start_time' => '06:00',
            'location' => 'Monas',
            'capacity' => 20,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('user.events.join', $otherDayEvent))->assertSessionHas('success');
    }

    public function test_blokir_lama_tanpa_blocked_until_tetap_menolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community, $schedule, $event] = $this->makeCommunitySetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $block = new CommunityBlock();
        $block->forceFill([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'blocked_by' => $owner->id,
            'reason' => 'Blokir permanen lama',
            'blocked_until' => null,
        ])->save();

        // Jauh di masa depan tetap ditolak dengan pesan umum
        Carbon::setTestNow(Carbon::parse('2027-01-01 10:00:00'));
        $schedule->update(['date' => '2027-02-01']);
        $event->update(['event_date' => '2027-02-05', 'registration_close_at' => '2027-02-04']);

        $resp = $this->actingAs($user)->post(route('user.schedules.join', $schedule));
        $resp->assertSessionHas('error', 'Anda tidak dapat bergabung karena telah diblokir dari komunitas ini.');

        $this->actingAs($user)->post(route('user.events.join', $event))
            ->assertSessionHas('error', 'Anda tidak dapat bergabung karena telah diblokir dari komunitas ini.');
    }

    public function test_blokir_ulang_memperbarui_baris_yang_sama_tanpa_duplikat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community, $schedule, $event] = $this->makeCommunitySetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        // Blokir kedaluwarsa sebelumnya
        $existingBlock = new CommunityBlock();
        $existingBlock->forceFill([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'blocked_by' => $owner->id,
            'reason' => 'Alasan lama',
            'blocked_until' => now()->subHours(2),
        ])->save();

        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // Blokir lagi lewat event -> memperbarui baris yang sama dan menjadi aktif 1 hari ke depan
        $this->actingAs($owner)->post(route('penyedia-komunitas.events.participants.block', [$event, $participant]), [
            'reason' => 'Alasan baru',
        ])->assertSessionHas('success');

        $this->assertSame(1, CommunityBlock::where('community_id', $community->id)->where('user_id', $user->id)->count());

        $existingBlock->refresh();
        $this->assertSame('Alasan baru', $existingBlock->reason);
        $this->assertTrue($existingBlock->isActive());
        $this->assertTrue($existingBlock->blocked_until->equalTo(Carbon::parse('2026-12-10 10:00:00')));
    }

    public function test_blokir_event_memakai_blocked_until_1_hari_dan_tidak_membatalkan_event_yang_sudah_ada(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community, , $event] = $this->makeCommunitySetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true, 'join_blocked_until' => null]);

        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        $eventPaid = Event::create([
            'community_id' => $community->id,
            'title' => 'Event Berbayar Lain',
            'slug' => 'event-berbayar-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => now()->addDays(8)->toDateString(),
            'registration_close_at' => now()->addDays(7)->toDateString(),
            'start_time' => '06:00',
            'location' => 'Monas',
            'capacity' => 20,
            'registration_fee' => 50000,
            'status' => 'published',
            'is_active' => true,
        ]);

        $waitingPaymentParticipant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $eventPaid->id,
            'status' => 'waiting_payment',
            'registered_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('penyedia-komunitas.events.participants.block', [$event, $participant]), [
            'reason' => 'Mengganggu peserta lain',
        ])->assertSessionHas('success');

        $block = CommunityBlock::where('community_id', $community->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($block->blocked_until->equalTo(Carbon::parse('2026-12-10 10:00:00')));

        // Pendaftaran event yang sudah ada TIDAK dibatalkan (K2b)
        $this->assertSame('registered', $participant->fresh()->status);
        $this->assertSame('waiting_payment', $waitingPaymentParticipant->fresh()->status);

        // users.join_blocked_until tidak berubah
        $this->assertNull($user->fresh()->join_blocked_until);

        // Audit log tercatat
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $owner->id,
            'action' => 'community.participant_blocked',
            'auditable_type' => CommunityBlock::class,
            'auditable_id' => $block->id,
        ]);
    }

    public function test_blokir_jadwal_tetap_membatalkan_jadwal_mendatang_dan_mengisi_blocked_until_1_hari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community, $schedule, $event] = $this->makeCommunitySetup();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true, 'join_blocked_until' => null]);

        $participant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        $eventParticipant = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('penyedia-komunitas.jadwal.participants.block', [$schedule, $participant]), [
            'reason' => 'Tidak tertib saat latihan',
        ])->assertSessionHas('success');

        $block = CommunityBlock::where('community_id', $community->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($block->blocked_until->equalTo(Carbon::parse('2026-12-10 10:00:00')));
        $this->assertSame('cancelled', $participant->fresh()->status);
        $this->assertSame('registered', $eventParticipant->fresh()->status);
        $this->assertNull($user->fresh()->join_blocked_until);
    }

    public function test_penyedia_lain_dan_participant_salah_sesi_atau_event_ditolak(): void
    {
        [$owner1, , $schedule1, $event1] = $this->makeCommunitySetup();
        [$owner2, , $schedule2, $event2] = $this->makeCommunitySetup();

        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $eventParticipant1 = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event1->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        $schedParticipant1 = Participant::create([
            'user_id' => $user->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $schedule1->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // Penyedia lain mencoba memblokir peserta komunitas 1
        $this->actingAs($owner2)
            ->post(route('penyedia-komunitas.events.participants.block', [$event1, $eventParticipant1]))
            ->assertForbidden();

        $this->actingAs($owner2)
            ->post(route('penyedia-komunitas.jadwal.participants.block', [$schedule1, $schedParticipant1]))
            ->assertForbidden();

        // Participant dari event / jadwal yang salah -> 404
        $this->actingAs($owner2)
            ->post(route('penyedia-komunitas.events.participants.block', [$event2, $eventParticipant1]))
            ->assertNotFound();

        $this->actingAs($owner2)
            ->post(route('penyedia-komunitas.jadwal.participants.block', [$schedule2, $schedParticipant1]))
            ->assertNotFound();
    }

    public function test_unblock_hanya_untuk_komunitas_sendiri_dan_daftar_blokir_hanya_tampilkan_aktif(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner1, $community1] = $this->makeCommunitySetup();
        [$owner2] = $this->makeCommunitySetup();

        $activeUser = User::factory()->create(['role' => 'user', 'name' => 'User Blokir Aktif']);
        $permanentUser = User::factory()->create(['role' => 'user', 'name' => 'User Blokir Tetap']);
        $expiredUser = User::factory()->create(['role' => 'user', 'name' => 'User Blokir Kedaluwarsa']);

        $activeBlock = new CommunityBlock();
        $activeBlock->forceFill([
            'community_id' => $community1->id,
            'user_id' => $activeUser->id,
            'blocked_by' => $owner1->id,
            'reason' => 'Aktif',
            'blocked_until' => now()->addDay(),
        ])->save();

        $permanentBlock = new CommunityBlock();
        $permanentBlock->forceFill([
            'community_id' => $community1->id,
            'user_id' => $permanentUser->id,
            'blocked_by' => $owner1->id,
            'reason' => 'Permanen',
            'blocked_until' => null,
        ])->save();

        $expiredBlock = new CommunityBlock();
        $expiredBlock->forceFill([
            'community_id' => $community1->id,
            'user_id' => $expiredUser->id,
            'blocked_by' => $owner1->id,
            'reason' => 'Kedaluwarsa',
            'blocked_until' => now()->subMinute(),
        ])->save();

        // Daftar blokir hanya menampilkan blokir aktif dan permanen
        $listResp = $this->actingAs($owner1)->get(route('penyedia-komunitas.jadwal.blocks'));
        $listResp->assertOk();
        $listResp->assertSee('User Blokir Aktif');
        $listResp->assertSee('User Blokir Tetap');
        $listResp->assertDontSee('User Blokir Kedaluwarsa');

        // Penyedia lain tidak bisa membuka blokir komunitas 1
        $this->actingAs($owner2)
            ->delete(route('penyedia-komunitas.jadwal.unblock', $activeBlock))
            ->assertForbidden();

        // Pemilik komunitas 1 bisa membuka blokir baik yang aktif maupun yang kedaluwarsa
        $this->actingAs($owner1)
            ->delete(route('penyedia-komunitas.jadwal.unblock', $expiredBlock))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('community_blocks', ['id' => $expiredBlock->id]);

        $this->actingAs($owner1)
            ->delete(route('penyedia-komunitas.jadwal.unblock', $activeBlock))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('community_blocks', ['id' => $activeBlock->id]);
    }

    public function test_is_user_blocked_memperhitungkan_masa_berlaku(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, $community] = $this->makeCommunitySetup();
        $active = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $expired = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $permanent = User::factory()->create(['role' => 'user', 'is_active' => true]);

        foreach ([[$active, now()->addDay()], [$expired, now()->subMinute()], [$permanent, null]] as [$u, $until]) {
            $b = new CommunityBlock();
            $b->forceFill([
                'community_id' => $community->id,
                'user_id' => $u->id,
                'blocked_by' => $owner->id,
                'reason' => 'Uji',
                'blocked_until' => $until,
            ])->save();
        }

        $this->assertTrue($community->isUserBlocked($active));
        $this->assertFalse($community->isUserBlocked($expired));
        $this->assertTrue($community->isUserBlocked($permanent));
    }
}
