<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Community;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardAnalyticsTest extends TestCase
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

    public function test_admin_dashboard_menampilkan_analitik_cabor_dan_audit_log_tanpa_daftar_lama(): void
    {
        $admin = $this->makeAdmin();
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);

        Community::create([
            'owner_id' => $owner->id,
            'name' => 'Jakarta Runners Club',
            'slug' => 'jakarta-runners-club',
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Analitik Pertumbuhan Platform');
        $response->assertSee('Kesehatan Ekosistem');
        $response->assertSee('Kategori Cabor Terpopuler');
        $response->assertSee('Aktivitas dan log audit terbaru');

        // Pastikan bagian lama sudah dihapus dari dashboard
        $response->assertDontSee('Antrean Permohonan Verifikasi Komunitas');
        $response->assertDontSee('Klub &amp; Komunitas Terdaftar Terbaru', false);
        $response->assertDontSee('Event &amp; Turnamen Terbaru', false);
        $response->assertDontSee('Akun Pengguna Terdaftar Baru');
    }

    public function test_halaman_klub_komunitas_dan_event_turnamen_admin_berdiri_sendiri(): void
    {
        $admin = $this->makeAdmin();
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Bandung Padel Club',
            'slug' => 'bandung-padel-club',
            'sport_category' => 'padel',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        $event = Event::create([
            'community_id' => $community->id,
            'title' => 'Bandung Padel Open 2026',
            'slug' => 'bandung-padel-open-2026',
            'type' => 'tournament',
            'location' => 'GOR Bandung',
            'event_date' => now()->addDays(10)->toDateString(),
            'status' => 'published',
            'registration_fee' => 150000,
            'is_active' => true,
        ]);

        // Tambah 10 event lagi agar total 11 event -> memverifikasi pagination 10 per halaman
        for ($i = 1; $i <= 10; $i++) {
            Event::create([
                'community_id' => $community->id,
                'title' => 'Event Uji #' . $i,
                'slug' => 'event-uji-' . $i,
                'type' => 'fun_match',
                'location' => 'Bandung',
                'event_date' => now()->addDays($i)->toDateString(),
                'status' => 'published',
                'registration_fee' => 0,
                'is_active' => true,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.communities.index'))
            ->assertOk()
            ->assertSee('Kelola Klub & Komunitas')
            ->assertSee('Bandung Padel Club');

        $eventsIndex = $this->actingAs($admin)->get(route('admin.events.index'));
        $eventsIndex->assertOk()
            ->assertSee('Event &amp; Turnamen', false)
            ->assertSee(route('admin.events.show', $event), false);
        $this->assertCount(10, $eventsIndex->viewData('events')->items());

        $this->actingAs($admin)
            ->get(route('admin.events.show', $event))
            ->assertOk()
            ->assertSee('Bandung Padel Open 2026')
            ->assertSee('Hapus Event')
            ->assertSee(route('admin.events.destroy', $event), false);

        $this->actingAs($admin)
            ->delete(route('admin.events.destroy', $event))
            ->assertRedirect(route('admin.events.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('events', ['id' => $event->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'event.deleted',
            'auditable_id' => $event->id,
        ]);
    }

    public function test_dashboard_audit_log_card_mengganti_pagination_dengan_tombol_masuk_audit_log(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 1; $i <= 8; $i++) {
            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'user.activated',
                'auditable_type' => User::class,
                'auditable_id' => $admin->id,
                'old_values' => null,
                'new_values' => ['notes' => 'Log #' . $i],
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Masuk Audit Log');
        $response->assertSee(route('admin.audit-logs.index'), false);
        $response->assertDontSee('Halaman 1 dari');
    }
}
