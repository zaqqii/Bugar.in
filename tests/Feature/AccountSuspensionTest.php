<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Community;
use App\Models\Event;
use App\Models\Schedule;
use App\Models\User;
use App\Services\SuspensionService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class AccountSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    private function makeCommunityWithOwner(bool $communityActive = true, bool $ownerActive = true): array
    {
        $owner = User::factory()->create([
            'role' => 'community_owner',
            'password' => Hash::make('password123'),
            'is_active' => $ownerActive,
        ]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Uji ' . Str::random(5),
            'slug' => 'komunitas-uji-' . Str::random(6),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => $communityActive,
            'is_public' => true,
        ]);

        return [$owner, $community];
    }

    public function test_login_ditolak_untuk_akun_nonaktif_user_penyedia_dan_admin(): void
    {
        $reason = 'Melanggar ketentuan komunitas berulang kali.';

        $user = User::factory()->create([
            'role' => 'user',
            'password' => Hash::make('password123'),
            'is_active' => false,
            'suspended_reason' => $reason,
            'suspended_at' => now(),
        ]);

        $owner = User::factory()->create([
            'role' => 'community_owner',
            'password' => Hash::make('password123'),
            'is_active' => false,
            'suspended_reason' => $reason,
            'suspended_at' => now(),
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('password123'),
            'is_active' => false,
            'suspended_reason' => $reason,
            'suspended_at' => now(),
        ]);

        $userResponse = $this->post(route('auth.user.login.post'), [
            'login' => $user->email,
            'password' => 'password123',
        ]);
        $userResponse->assertSessionHasErrors('login');
        $this->assertStringContainsString($reason, session('errors')->first('login'));
        $this->assertGuest();

        $ownerResponse = $this->post(route('auth.penyedia-komunitas.login.post'), [
            'email' => $owner->email,
            'password' => 'password123',
        ]);
        $ownerResponse->assertSessionHasErrors('email');
        $this->assertStringContainsString($reason, session('errors')->first('email'));
        $this->assertGuest();

        $adminResponse = $this->post(route('admin.login.post'), [
            'email' => $admin->email,
            'password' => 'password123',
        ]);
        $adminResponse->assertSessionHasErrors('email');
        $this->assertStringContainsString($reason, session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_request_ditolak_dan_user_keluar_setelah_penangguhan_saat_sesi_aktif(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $reason = 'Spam dan perilaku tidak pantas di forum.';

        $this->actingAs($user);
        app(SuspensionService::class)->suspendUser($user, $reason, $admin);
        $user->refresh();

        $response = $this->get(route('user.dashboard'));
        $response->assertRedirect(route('account.suspended'));
        $response->assertSessionHas('suspended_reason', $reason);
        $this->assertGuest();

        // Halaman akun ditangguhkan dapat diakses tanpa redirect loop
        $suspendedPage = $this->get(route('account.suspended'));
        $suspendedPage->assertOk();
        $suspendedPage->assertSee('Akun Ditangguhkan');
    }

    public function test_sesi_milik_akun_lain_tidak_ikut_terhapus_saat_penangguhan(): void
    {
        $admin = $this->makeAdmin();
        $targetUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => 'user', 'is_active' => true]);

        DB::table('sessions')->insert([
            [
                'id' => 'sess-target-1',
                'user_id' => $targetUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'TestAgent',
                'payload' => base64_encode('test'),
                'last_activity' => time(),
            ],
            [
                'id' => 'sess-other-1',
                'user_id' => $otherUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'TestAgent',
                'payload' => base64_encode('test'),
                'last_activity' => time(),
            ],
        ]);

        app(SuspensionService::class)->suspendUser($targetUser, 'Pelanggaran aturan penggunaan platform.', $admin);

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-target-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-other-1', 'user_id' => $otherUser->id]);
    }

    public function test_remember_token_tidak_memulihkan_sesi_akun_yang_ditangguhkan(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
            'remember_token' => 'token-lama-123',
        ]);

        app(SuspensionService::class)->suspendUser($user, 'Aktivitas mencurigakan terdeteksi.', $admin);

        $user->refresh();
        $this->assertNull($user->remember_token);

        // Simulasikan cookie remember-me lama masih dikirim oleh browser
        $recallerName = Auth::guard()->getRecallerName();
        $cookieValue = $user->id . '|token-lama-123|' . $user->password;

        $response = $this->withCookie($recallerName, $cookieValue)->get(route('user.dashboard'));
        $response->assertRedirect(route('auth.user.login'));
        $this->assertGuest();
    }

    public function test_admin_tidak_bisa_menangguhkan_admin_lain_maupun_diri_sendiri(): void
    {
        $admin1 = $this->makeAdmin();
        $admin2 = $this->makeAdmin();
        $service = app(SuspensionService::class);

        $this->expectException(DomainException::class);
        try {
            $service->suspendUser($admin2, 'Mencoba menangguhkan admin lain.', $admin1);
        } finally {
            $admin2->refresh();
            $this->assertTrue($admin2->is_active);
        }
    }

    public function test_admin_tidak_bisa_menangguhkan_diri_sendiri_dan_via_http(): void
    {
        $admin1 = $this->makeAdmin();
        $admin2 = $this->makeAdmin();

        $selfResponse = $this->actingAs($admin1)->patch(route('admin.users.suspend', $admin1), [
            'reason' => 'Alasan penangguhan minimal sepuluh karakter.',
        ]);
        $selfResponse->assertSessionHas('error');
        $this->assertTrue($admin1->fresh()->is_active);

        $otherAdminResponse = $this->actingAs($admin1)->patch(route('admin.users.suspend', $admin2), [
            'reason' => 'Alasan penangguhan minimal sepuluh karakter.',
        ]);
        $otherAdminResponse->assertSessionHas('error');
        $this->assertTrue($admin2->fresh()->is_active);
    }

    public function test_alasan_wajib_dan_minimal_10_karakter(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        [, $community] = $this->makeCommunityWithOwner();

        $httpResponse = $this->actingAs($admin)->patch(route('admin.users.suspend', $user), [
            'reason' => 'pendek',
        ]);
        $httpResponse->assertSessionHasErrors('reason');
        $this->assertTrue($user->fresh()->is_active);

        $httpCommunityResponse = $this->actingAs($admin)->patch(route('admin.communities.suspend', $community), [
            'reason' => 'kurang',
        ]);
        $httpCommunityResponse->assertSessionHasErrors('reason');
        $this->assertTrue($community->fresh()->is_active);

        $this->expectException(InvalidArgumentException::class);
        app(SuspensionService::class)->suspendUser($user, 'terlalu  ', $admin);
    }

    public function test_komunitas_nonaktif_ditolak_membuat_jadwal_event_dan_join_follow_daftar(): void
    {
        $admin = $this->makeAdmin();
        [$owner, $community] = $this->makeCommunityWithOwner(true, true);
        $memberUser = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $schedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Latihan Lari Pagi',
            'day_of_week' => 'sunday',
            'date' => now()->addDays(2)->toDateString(),
            'start_time' => '06:00',
            'end_time' => '08:00',
            'location' => 'GBK Senayan',
            'capacity' => 20,
            'is_active' => true,
            'status' => 'open',
        ]);

        $event = Event::create([
            'community_id' => $community->id,
            'title' => 'Fun Run 5K',
            'slug' => 'fun-run-5k-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => now()->addDays(5)->toDateString(),
            'registration_close_at' => now()->addDays(4)->toDateString(),
            'start_time' => '06:00',
            'location' => 'Monas',
            'status' => 'published',
            'is_active' => true,
        ]);

        // Tangguhkan komunitas
        app(SuspensionService::class)->suspendCommunity($community, 'Komunitas melanggar panduan keamanan acara.', $admin);
        $community->refresh();
        $this->assertFalse($community->is_active);

        // Pemilik komunitas yang akunnya masih aktif tetap bisa login
        $loginOwner = $this->post(route('auth.penyedia-komunitas.login.post'), [
            'email' => $owner->email,
            'password' => 'password123',
        ]);
        $loginOwner->assertRedirect(route('penyedia-komunitas.dashboard'));

        // Pemilik komunitas ditolak membuat jadwal dan event baru
        $this->actingAs($owner)->get(route('penyedia-komunitas.jadwal.create'))
            ->assertRedirect(route('penyedia-komunitas.jadwal.index'))
            ->assertSessionHas('error');

        $this->actingAs($owner)->post(route('penyedia-komunitas.jadwal.store'), [
            'title' => 'Jadwal Baru',
            'level' => 'all_levels',
            'location' => 'Lapangan',
            'date' => now()->addDays(3)->toDateString(),
            'start_time' => '07:00',
            'end_time' => '09:00',
        ])->assertSessionHas('error');

        $this->actingAs($owner)->get(route('penyedia-komunitas.events.create'))
            ->assertRedirect(route('penyedia-komunitas.events.index'))
            ->assertSessionHas('error');

        $this->actingAs($owner)->post(route('penyedia-komunitas.events.store'), [
            'title' => 'Event Baru',
            'type' => 'fun_match',
            'description' => 'Deskripsi event baru.',
        ])->assertSessionHas('error');

        // User ditolak follow, join komunitas, daftar jadwal, dan daftar event
        $this->actingAs($memberUser)->post(route('user.communities.follow', $community))
            ->assertSessionHas('error');

        $this->actingAs($memberUser)->post(route('user.communities.join', $community->id))
            ->assertNotFound();

        $this->actingAs($memberUser)->post(route('user.schedules.join', $schedule))
            ->assertSessionHas('error');

        $this->actingAs($memberUser)->post(route('user.events.join', $event))
            ->assertSessionHas('error');
    }

    public function test_audit_log_tercatat_saat_penangguhan_dan_pengaktifan(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        [, $community] = $this->makeCommunityWithOwner();

        $this->actingAs($admin)->patch(route('admin.users.suspend', $user), [
            'reason' => 'Pelanggaran kebijakan penggunaan bugar.',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->patch(route('admin.users.activate', $user))
            ->assertSessionHas('success');

        $this->actingAs($admin)->patch(route('admin.communities.suspend', $community), [
            'reason' => 'Komunitas tidak memenuhi syarat operasional.',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->patch(route('admin.communities.activate', $community))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'user.suspended',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'user.activated',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'community.suspended',
            'auditable_type' => Community::class,
            'auditable_id' => $community->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'community.activated',
            'auditable_type' => Community::class,
            'auditable_id' => $community->id,
        ]);

        $this->assertSame(4, AuditLog::count());
    }

    public function test_route_toggle_lama_tidak_bisa_menonaktifkan_tanpa_reason(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        [, $community] = $this->makeCommunityWithOwner(true, true);

        $this->actingAs($admin)->post(route('admin.users.toggle-status', $user->id))
            ->assertSessionHasErrors('reason');
        $this->assertTrue($user->fresh()->is_active);

        $this->actingAs($admin)->patch(route('admin.communities.toggle-active', $community))
            ->assertSessionHasErrors('reason');
        $this->assertTrue($community->fresh()->is_active);

        $this->actingAs($admin)->post(route('admin.communities.toggle-status', $community->id))
            ->assertSessionHasErrors('reason');
        $this->assertTrue($community->fresh()->is_active);
    }

    public function test_aktivasi_lewat_route_lama_membersihkan_suspended_reason_dan_mencatat_audit(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        [, $community] = $this->makeCommunityWithOwner(true, true);
        [, $community2] = $this->makeCommunityWithOwner(true, true);

        $service = app(SuspensionService::class);
        $service->suspendUser($user, 'Pelanggaran aturan penggunaan.', $admin);
        $service->suspendCommunity($community, 'Komunitas melanggar ketentuan.', $admin);
        $service->suspendCommunity($community2, 'Komunitas melanggar ketentuan.', $admin);

        $this->actingAs($admin)->post(route('admin.users.toggle-status', $user->id))
            ->assertSessionHas('success');
        $user->refresh();
        $this->assertTrue($user->is_active);
        $this->assertNull($user->suspended_reason);
        $this->assertNull($user->suspended_at);

        $this->actingAs($admin)->patch(route('admin.communities.toggle-active', $community))
            ->assertSessionHas('success');
        $community->refresh();
        $this->assertTrue($community->is_active);
        $this->assertNull($community->suspended_reason);
        $this->assertNull($community->suspended_at);

        $this->actingAs($admin)->post(route('admin.communities.toggle-status', $community2->id))
            ->assertSessionHas('success');
        $community2->refresh();
        $this->assertTrue($community2->is_active);
        $this->assertNull($community2->suspended_reason);
        $this->assertNull($community2->suspended_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.activated',
            'auditable_id' => $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'community.activated',
            'auditable_id' => $community->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'community.activated',
            'auditable_id' => $community2->id,
        ]);
    }

    public function test_request_json_akun_nonaktif_menerima_403_dan_contents_terlindungi(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $reason = 'Akun ditangguhkan karena pelanggaran.';

        $this->actingAs($user);
        app(SuspensionService::class)->suspendUser($user, $reason, $admin);
        $user->refresh();

        $jsonResponse = $this->getJson(route('user.dashboard'));
        $jsonResponse->assertStatus(403)
            ->assertJson([
                'message' => 'Akun Anda sedang ditangguhkan.',
                'reason' => $reason,
            ]);
        $this->assertGuest();

        // Pastikan route admin.contents.* tidak bisa diakses tanpa admin aktif
        $this->get(route('admin.contents.index'))
            ->assertRedirect(route('admin.login'));
    }
}
