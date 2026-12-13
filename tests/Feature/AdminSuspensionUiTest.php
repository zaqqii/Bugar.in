<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminSuspensionUiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'user', array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'password' => Hash::make('password123'),
            'is_active' => true,
        ], $overrides));
    }

    private function makeCommunity(?User $owner = null, array $overrides = []): Community
    {
        $owner ??= $this->makeUser('community_owner');

        return Community::create(array_merge([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Uji ' . Str::random(5),
            'slug' => 'komunitas-uji-' . Str::lower(Str::random(8)),
            'sport_category' => 'lari',
            'city' => 'Jakarta',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ], $overrides));
    }

    public function test_hanya_admin_yang_dapat_mengakses_halaman_daftar_dan_detail_user_serta_komunitas(): void
    {
        $admin = $this->makeUser('admin');
        $regularUser = $this->makeUser('user');
        $owner = $this->makeUser('community_owner');
        $community = $this->makeCommunity($owner);

        $routes = [
            route('admin.users.index'),
            route('admin.users.show', $regularUser),
            route('admin.communities.index'),
            route('admin.communities.show', $community),
        ];

        // Tamu diarahkan ke login admin
        foreach ($routes as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }

        // User biasa dan penyedia ditolak / diarahkan ke login admin
        foreach ([$regularUser, $owner] as $nonAdmin) {
            foreach ($routes as $url) {
                $this->actingAs($nonAdmin)->get($url)->assertRedirect(route('admin.login'));
            }

            $this->actingAs($nonAdmin)
                ->patch(route('admin.users.suspend', $regularUser), [
                    'reason' => 'Pelanggaran aturan platform lebih dari sepuluh karakter.',
                ])
                ->assertRedirect(route('admin.login'));

            $this->actingAs($nonAdmin)
                ->patch(route('admin.communities.suspend', $community), [
                    'reason' => 'Pelanggaran aturan platform lebih dari sepuluh karakter.',
                ])
                ->assertRedirect(route('admin.login'));
        }

        // Admin dapat membuka seluruh halaman
        foreach ($routes as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_alasan_penangguhan_wajib_dan_minimal_10_karakter_untuk_user_dan_komunitas(): void
    {
        $admin = $this->makeUser('admin');
        $targetUser = $this->makeUser('user');
        $community = $this->makeCommunity();

        // Alasan kosong -> gagal validasi
        $this->actingAs($admin)
            ->from(route('admin.users.show', $targetUser))
            ->patch(route('admin.users.suspend', $targetUser), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($targetUser->fresh()->is_active);

        // Alasan < 10 karakter -> gagal validasi
        $this->actingAs($admin)
            ->from(route('admin.users.show', $targetUser))
            ->patch(route('admin.users.suspend', $targetUser), ['reason' => 'Pendek'])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($targetUser->fresh()->is_active);

        // Komunitas: alasan kosong dan < 10 karakter -> gagal validasi
        $this->actingAs($admin)
            ->from(route('admin.communities.show', $community))
            ->patch(route('admin.communities.suspend', $community), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($community->fresh()->is_active);

        $this->actingAs($admin)
            ->from(route('admin.communities.show', $community))
            ->patch(route('admin.communities.suspend', $community), ['reason' => 'Singkat'])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($community->fresh()->is_active);
    }

    public function test_tombol_dan_form_tangguhkan_tidak_tampil_untuk_akun_admin_di_daftar_maupun_detail(): void
    {
        $admin1 = $this->makeUser('admin', ['name' => 'Admin Utama']);
        $admin2 = $this->makeUser('admin', ['name' => 'Admin Kedua']);
        $regularUser = $this->makeUser('user', ['name' => 'Peserta Biasa']);

        // Halaman daftar user difilter khusus role admin
        $indexResponse = $this->actingAs($admin1)
            ->get(route('admin.users.index', ['role' => 'admin']));

        $indexResponse->assertOk()
            ->assertSee('Admin Utama')
            ->assertSee('Admin Kedua')
            ->assertDontSee(route('admin.users.suspend', $admin1), false)
            ->assertDontSee(route('admin.users.suspend', $admin2), false);

        // Halaman detail admin lain dan diri sendiri tidak menampilkan tombol/form tangguhkan
        foreach ([$admin1, $admin2] as $adminTarget) {
            $this->actingAs($admin1)
                ->get(route('admin.users.show', $adminTarget))
                ->assertOk()
                ->assertSee('Akun administrator dilindungi')
                ->assertDontSee('Tangguhkan Akun')
                ->assertDontSee(route('admin.users.suspend', $adminTarget), false);
        }

        // Halaman detail user reguler menampilkan tombol & route penangguhan
        $this->actingAs($admin1)
            ->get(route('admin.users.show', $regularUser))
            ->assertOk()
            ->assertSee('Tangguhkan Akun')
            ->assertSee(route('admin.users.suspend', $regularUser), false);
    }

    public function test_status_ditangguhkan_alasan_dan_waktu_tampil_di_daftar_dan_detail_user_serta_komunitas(): void
    {
        $admin = $this->makeUser('admin');
        $targetUser = $this->makeUser('user', ['name' => 'Budi Pelanggar']);
        $community = $this->makeCommunity(overrides: ['name' => 'Klub Melanggar']);

        $userReason = 'Akun terbukti melakukan spam dan pelecehan di forum komunitas.';
        $communityReason = 'Komunitas menyelenggarakan pungutan liar yang dilaporkan peserta.';

        // Tangguhkan user
        $this->actingAs($admin)
            ->patch(route('admin.users.suspend', $targetUser), ['reason' => $userReason])
            ->assertSessionHas('success');

        $targetUser->refresh();
        $this->assertFalse($targetUser->is_active);
        $this->assertSame($userReason, $targetUser->suspended_reason);
        $this->assertNotNull($targetUser->suspended_at);

        $userSuspendedTime = $targetUser->suspended_at
            ->timezone(config('app.timezone', 'Asia/Jakarta'))
            ->translatedFormat('d M Y, H:i') . ' WIB';

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'Budi Pelanggar']))
            ->assertOk()
            ->assertSee('Ditangguhkan')
            ->assertSee($userReason)
            ->assertSee($userSuspendedTime);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $targetUser))
            ->assertOk()
            ->assertSee('Akun Ditangguhkan')
            ->assertSee($userReason)
            ->assertSee($userSuspendedTime)
            ->assertSee('Aktifkan Kembali');

        // Tangguhkan komunitas
        $this->actingAs($admin)
            ->patch(route('admin.communities.suspend', $community), ['reason' => $communityReason])
            ->assertSessionHas('success');

        $community->refresh();
        $this->assertFalse($community->is_active);
        $this->assertSame($communityReason, $community->suspended_reason);
        $this->assertNotNull($community->suspended_at);

        $communitySuspendedTime = $community->suspended_at
            ->timezone(config('app.timezone', 'Asia/Jakarta'))
            ->translatedFormat('d M Y, H:i') . ' WIB';

        $this->actingAs($admin)
            ->get(route('admin.communities.index', ['search' => 'Klub Melanggar']))
            ->assertOk()
            ->assertSee('Ditangguhkan')
            ->assertSee($communityReason)
            ->assertSee($communitySuspendedTime);

        $this->actingAs($admin)
            ->get(route('admin.communities.show', $community))
            ->assertOk()
            ->assertSee('Komunitas Ditangguhkan')
            ->assertSee($communityReason)
            ->assertSee($communitySuspendedTime)
            ->assertSee('Aktifkan Komunitas');
    }

    public function test_aktivasi_kembali_user_dan_komunitas_mengubah_tampilan_kembali_menjadi_aktif(): void
    {
        $admin = $this->makeUser('admin');
        $targetUser = $this->makeUser('user', ['name' => 'Siti Pulih']);
        $community = $this->makeCommunity(overrides: ['name' => 'Klub Pulih']);

        $userReason = 'Alasan penangguhan sementara akun Siti untuk verifikasi ulang.';
        $communityReason = 'Alasan penangguhan sementara komunitas Klub Pulih.';

        $this->actingAs($admin)->patch(route('admin.users.suspend', $targetUser), ['reason' => $userReason]);
        $this->actingAs($admin)->patch(route('admin.communities.suspend', $community), ['reason' => $communityReason]);

        // Aktifkan kembali user
        $this->actingAs($admin)
            ->patch(route('admin.users.activate', $targetUser))
            ->assertSessionHas('success');

        $targetUser->refresh();
        $this->assertTrue($targetUser->is_active);
        $this->assertNull($targetUser->suspended_reason);
        $this->assertNull($targetUser->suspended_at);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $targetUser))
            ->assertOk()
            ->assertSee('Aktif')
            ->assertDontSee('Akun Ditangguhkan')
            ->assertDontSee($userReason);

        // Aktifkan kembali komunitas
        $this->actingAs($admin)
            ->patch(route('admin.communities.activate', $community))
            ->assertSessionHas('success');

        $community->refresh();
        $this->assertTrue($community->is_active);
        $this->assertNull($community->suspended_reason);
        $this->assertNull($community->suspended_at);

        $this->actingAs($admin)
            ->get(route('admin.communities.show', $community))
            ->assertOk()
            ->assertSee('Status: Aktif')
            ->assertDontSee('Komunitas Ditangguhkan')
            ->assertDontSee($communityReason);
    }

    public function test_halaman_detail_user_terpisah_memuat_profil_status_dan_riwayat_singkat(): void
    {
        $admin = $this->makeUser('admin');
        $owner = $this->makeUser('community_owner', [
            'name' => 'Raka Pengelola',
            'bio' => 'Pelari jarak jauh dan koordinator sesi mingguan.',
            'sports' => ['lari', 'sepeda'],
        ]);
        $ownedCommunity = $this->makeCommunity($owner, ['name' => 'Komunitas Lari Pagi']);
        $joinedCommunity = $this->makeCommunity(overrides: ['name' => 'Komunitas Sepeda Senja']);
        $owner->joinedCommunities()->attach($joinedCommunity->id, [
            'status' => 'active',
            'joined_at' => now()->subDays(5),
        ]);

        $event = Event::create([
            'community_id' => $joinedCommunity->id,
            'title' => 'Fun Ride Akhir Pekan',
            'slug' => 'fun-ride-' . Str::lower(Str::random(6)),
            'location' => 'Senayan',
            'event_date' => now()->addDays(3)->toDateString(),
            'start_time' => '06:30:00',
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
        ]);

        Participant::create([
            'user_id' => $owner->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'qr_code' => 'QR-' . Str::upper(Str::random(8)),
            'registered_at' => now(),
        ]);

        // Daftar user memakai tautan ke halaman detail terpisah (bukan modal profil lama)
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'Raka Pengelola']))
            ->assertOk()
            ->assertSee(route('admin.users.show', $owner), false)
            ->assertDontSee('openProfileModal');

        // Halaman detail memuat profil, status, komunitas dikelola/diikuti, dan riwayat partisipasi
        $this->actingAs($admin)
            ->get(route('admin.users.show', $owner))
            ->assertOk()
            ->assertSee('Raka Pengelola')
            ->assertSee($owner->email)
            ->assertSee('Pelari jarak jauh dan koordinator sesi mingguan.')
            ->assertSee('Komunitas Lari Pagi')
            ->assertSee('Komunitas Sepeda Senja')
            ->assertSee('Fun Ride Akhir Pekan');
    }
}
