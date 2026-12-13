<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminReportModerationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'user', bool $isActive = true): User
    {
        return User::factory()->create([
            'role' => $role,
            'password' => Hash::make('password123'),
            'is_active' => $isActive,
        ]);
    }

    private function makeCommunity(?User $owner = null, bool $isActive = true): Community
    {
        $owner ??= $this->makeUser('community_owner');

        return Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas ' . Str::random(6),
            'slug' => 'komunitas-' . Str::lower(Str::random(8)),
            'sport_category' => 'lari',
            'city' => 'Jakarta',
            'verification_status' => 'verified',
            'is_active' => $isActive,
            'is_public' => true,
        ]);
    }

    private function makeReport(User $reporter, $target, array $overrides = []): Report
    {
        $report = new Report([
            'reporter_id' => $reporter->id,
            'reportable_type' => get_class($target),
            'reportable_id' => $target->getKey(),
            'reason' => $overrides['reason'] ?? 'Pelanggaran tata tertib komunitas',
            'description' => $overrides['description'] ?? 'Kronologi kejadian lengkap pada sesi latihan.',
            'status' => $overrides['status'] ?? 'pending',
            'handled_by' => $overrides['handled_by'] ?? null,
            'admin_notes' => $overrides['admin_notes'] ?? null,
            'handled_at' => $overrides['handled_at'] ?? null,
        ]);

        if (array_key_exists('rejection_reason', $overrides)) {
            $report->rejection_reason = $overrides['rejection_reason'];
        }
        if (array_key_exists('action_note', $overrides)) {
            $report->action_note = $overrides['action_note'];
        }

        $report->save();

        return $report;
    }

    public function test_non_admin_dan_guest_tidak_bisa_mengakses_moderasi_laporan(): void
    {
        $reporter = $this->makeUser('user');
        $owner = $this->makeUser('community_owner');
        $community = $this->makeCommunity($owner);
        $report = $this->makeReport($reporter, $community);

        $this->get(route('admin.reports.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.reports.show', $report->id))->assertRedirect(route('admin.login'));

        $this->actingAs($reporter)
            ->get(route('admin.reports.index'))
            ->assertRedirect(route('admin.login'));

        $this->actingAs($owner)
            ->post(route('admin.reports.update-status', $report->id), [
                'status' => 'resolved',
            ])
            ->assertRedirect(route('admin.login'));

        $this->assertSame('pending', $report->fresh()->status);
    }

    public function test_halaman_daftar_laporan_filter_pencarian_dinamis_dan_privasi_email(): void
    {
        $admin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $targetUser = $this->makeUser('user');
        $community = $this->makeCommunity();

        $communityReport = $this->makeReport($reporter, $community, [
            'reason' => 'Pungutan liar acara',
            'status' => 'pending',
        ]);
        $userReport = $this->makeReport($reporter, $targetUser, [
            'reason' => 'Spam peserta',
            'status' => 'resolved',
            'handled_by' => $admin->id,
            'handled_at' => now(),
        ]);

        // Tipe dinamis tambahan (misalnya Event) selain Community/User
        $extraReport = new Report([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'App\\Models\\Event',
            'reportable_id' => 999,
            'reason' => 'Jadwal fiktif event',
            'status' => 'under_review',
        ]);
        $extraReport->save();

        $response = $this->actingAs($admin)->get(route('admin.reports.index'));
        $response->assertOk()
            ->assertSee($communityReport->reason)
            ->assertSee($userReport->reason)
            ->assertSee($extraReport->reason)
            ->assertSee('Event')
            ->assertDontSee($reporter->email)
            ->assertDontSee($targetUser->email);

        // Filter status
        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['status' => 'resolved']))
            ->assertOk()
            ->assertSee($userReport->reason)
            ->assertDontSee($communityReport->reason);

        // Filter tipe dinamis (event)
        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['type' => 'event']))
            ->assertOk()
            ->assertSee($extraReport->reason)
            ->assertDontSee($communityReport->reason);

        // Pencarian berdasarkan nama komunitas terlapor
        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['q' => $community->name]))
            ->assertOk()
            ->assertSee($communityReport->reason)
            ->assertDontSee($userReport->reason);
    }

    public function test_detail_laporan_otomatis_naik_ke_under_review_dan_tidak_membocorkan_email(): void
    {
        $admin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $targetUser = $this->makeUser('user');
        $report = $this->makeReport($reporter, $targetUser, ['status' => 'pending']);

        // Prefetch tidak boleh menaikkan status (gunakan header per-request agar tidak menempel ke request berikutnya)
        $this->actingAs($admin)
            ->get(route('admin.reports.show', $report->id), ['Purpose' => 'prefetch'])
            ->assertOk();
        $this->assertSame('pending', $report->fresh()->status);

        // Kunjungan normal menaikkan status pending -> under_review tanpa handled_at
        $response = $this->actingAs($admin)
            ->get(route('admin.reports.show', $report->id));

        $response->assertOk()
            ->assertSee($reporter->name)
            ->assertSee('Pengguna')
            ->assertSee($targetUser->name)
            ->assertDontSee($reporter->email)
            ->assertDontSee($targetUser->email);

        $report->refresh();
        $this->assertSame('under_review', $report->status);
        $this->assertSame($admin->id, $report->handled_by);
        $this->assertNull($report->handled_at);
    }

    public function test_update_status_validasi_status_dan_wajib_alasan_penolakan_minimal_10_karakter(): void
    {
        $admin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $community = $this->makeCommunity();
        $report = $this->makeReport($reporter, $community, ['status' => 'under_review']);

        // Status tidak valid ditolak
        $this->actingAs($admin)
            ->from(route('admin.reports.show', $report->id))
            ->post(route('admin.reports.update-status', $report->id), [
                'status' => 'status_ngasal',
            ])
            ->assertSessionHasErrors('status');

        // Status dismissed tanpa alasan atau alasan < 10 karakter ditolak backend
        $this->actingAs($admin)
            ->from(route('admin.reports.show', $report->id))
            ->post(route('admin.reports.update-status', $report->id), [
                'status' => 'dismissed',
            ])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('under_review', $report->fresh()->status);

        $this->actingAs($admin)
            ->from(route('admin.reports.show', $report->id))
            ->post(route('admin.reports.update-status', $report->id), [
                'status' => 'dismissed',
                'rejection_reason' => 'Pendek',
            ])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('under_review', $report->fresh()->status);

        // Berhasil ubah ke dismissed dengan alasan >= 10 karakter & catatan tindakan opsional
        $this->actingAs($admin)
            ->from(route('admin.reports.show', $report->id))
            ->post(route('admin.reports.update-status', $report->id), [
                'status' => 'dismissed',
                'rejection_reason' => 'Bukti tangkapan layar tidak menunjukkan pelanggaran aturan.',
                'action_note' => 'Sudah dikonfirmasi dengan admin lapangan.',
            ])
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame('dismissed', $report->status);
        $this->assertSame($admin->id, $report->handled_by);
        $this->assertNotNull($report->handled_at);
        $this->assertSame('Bukti tangkapan layar tidak menunjukkan pelanggaran aturan.', $report->rejection_reason);
        $this->assertStringContainsString('Sudah dikonfirmasi dengan admin lapangan.', (string) $report->action_note);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'report.dismissed',
            'auditable_type' => Report::class,
            'auditable_id' => $report->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_penonaktifan_dan_aktivasi_komunitas_via_laporan_menggunakan_suspension_service(): void
    {
        $admin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $community = $this->makeCommunity();
        $report = $this->makeReport($reporter, $community, ['status' => 'under_review']);

        // Belum resolved -> tidak bisa menjatuhkan sanksi
        $this->actingAs($admin)
            ->from(route('admin.reports.show', $report->id))
            ->post(route('admin.reports.community.toggle-status', $community->id), [
                'report_id' => $report->id,
                'reason' => 'Alasan penangguhan lebih dari sepuluh karakter.',
            ])
            ->assertSessionHas('error');
        $this->assertTrue($community->fresh()->is_active);

        // Selesaikan laporan via resolve
        $this->actingAs($admin)
            ->post(route('admin.reports.resolve', $report->id), [
                'admin_notes' => 'Terbukti melanggar ketentuan komunitas.',
                'action_note' => 'Menuju sanksi penonaktifan.',
            ])
            ->assertSessionHas('success');
        $this->assertSame('resolved', $report->fresh()->status);

        // Alasan < 10 karakter gagal validasi
        $this->actingAs($admin)
            ->from(route('admin.reports.show', $report->id))
            ->post(route('admin.reports.community.toggle-status', $community->id), [
                'report_id' => $report->id,
                'reason' => 'Pendek',
            ])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($community->fresh()->is_active);

        // Nonaktifkan komunitas -> terisi suspended_reason, suspended_at, AuditLog
        $suspendReason = 'Komunitas terbukti melakukan pungutan liar berulang.';
        $this->actingAs($admin)
            ->post(route('admin.reports.community.toggle-status', $community->id), [
                'report_id' => $report->id,
                'reason' => $suspendReason,
            ])
            ->assertSessionHas('success');

        $community->refresh();
        $this->assertFalse($community->is_active);
        $this->assertSame($suspendReason, $community->suspended_reason);
        $this->assertNotNull($community->suspended_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'community.suspended',
            'auditable_type' => Community::class,
            'auditable_id' => $community->id,
        ]);

        // Aktifkan kembali -> membersihkan suspended_reason dan suspended_at
        $this->actingAs($admin)
            ->post(route('admin.reports.community.toggle-status', $community->id), [
                'report_id' => $report->id,
            ])
            ->assertSessionHas('success');

        $community->refresh();
        $this->assertTrue($community->is_active);
        $this->assertNull($community->suspended_reason);
        $this->assertNull($community->suspended_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'community.activated',
            'auditable_type' => Community::class,
            'auditable_id' => $community->id,
        ]);
    }

    public function test_penonaktifan_pengguna_menghapus_sesi_target_dan_melindungi_admin_serta_diri_sendiri(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $targetUser = $this->makeUser('user');

        $userReport = $this->makeReport($reporter, $targetUser, [
            'status' => 'resolved',
            'handled_by' => $admin->id,
            'handled_at' => now(),
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'sess-target-report-1',
                'user_id' => $targetUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'TestAgent',
                'payload' => base64_encode('target'),
                'last_activity' => time(),
            ],
            [
                'id' => 'sess-admin-report-1',
                'user_id' => $admin->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'TestAgent',
                'payload' => base64_encode('admin'),
                'last_activity' => time(),
            ],
        ]);

        // Nonaktifkan target user -> sesi target terhapus, sesi admin aman, suspended_reason tercatat
        $this->actingAs($admin)
            ->post(route('admin.reports.user.toggle-status', $targetUser->id), [
                'report_id' => $userReport->id,
                'reason' => 'Akun melakukan pelecehan berulang kepada peserta lain.',
            ])
            ->assertSessionHas('success');

        $targetUser->refresh();
        $this->assertFalse($targetUser->is_active);
        $this->assertNotNull($targetUser->suspended_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-target-report-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-admin-report-1']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.suspended',
            'auditable_type' => User::class,
            'auditable_id' => $targetUser->id,
        ]);

        // Admin tidak bisa menangguhkan admin lain atau diri sendiri lewat endpoint laporan
        $adminReport = $this->makeReport($reporter, $otherAdmin, [
            'status' => 'resolved',
            'handled_by' => $admin->id,
            'handled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.show', $adminReport->id))
            ->assertOk()
            ->assertSee('Akun administrator atau akun Anda sendiri tidak dapat dinonaktifkan.')
            ->assertDontSee('Nonaktifkan sementara');

        $this->actingAs($admin)
            ->post(route('admin.reports.user.toggle-status', $otherAdmin->id), [
                'report_id' => $adminReport->id,
                'reason' => 'Alasan penangguhan lebih dari sepuluh karakter.',
            ])
            ->assertSessionHas('error');
        $this->assertTrue($otherAdmin->fresh()->is_active);

        $this->actingAs($admin)
            ->post(route('admin.reports.user.toggle-status', $admin->id), [
                'report_id' => $adminReport->id,
                'reason' => 'Alasan penangguhan lebih dari sepuluh karakter.',
            ])
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_detail_laporan_admin_merender_bukti_lewat_route_privat_lap01_dan_melindungi_akses(): void
    {
        Storage::fake('r2_private');
        Storage::fake('local');

        $admin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $otherUser = $this->makeUser('user');
        $owner = $this->makeUser('community_owner');
        $community = $this->makeCommunity($owner);

        $evidencePath = UploadedFile::fake()->image('bukti-pelanggaran.jpg')->store('reports/evidence', 'r2_private');

        $report = new Report([
            'reporter_id' => $reporter->id,
            'reportable_type' => Community::class,
            'reportable_id' => $community->id,
            'reason' => 'Pelanggaran dengan lampiran bukti foto',
            'description' => 'Terlampir bukti foto dari kejadian.',
            'status' => 'pending',
        ]);
        $report->forceFill([
            'evidence_images' => [$evidencePath],
        ]);
        $report->save();

        $expectedEvidenceUrl = route('reports.evidence', ['report' => $report->id, 'index' => 0]);

        // Admin melihat URL route privat LAP-01 dan tidak melihat URL publik /media/
        $response = $this->actingAs($admin)
            ->get(route('admin.reports.show', $report->id));

        $response->assertOk()
            ->assertSee($expectedEvidenceUrl, false)
            ->assertDontSee('/media/');

        // Admin dapat membuka berkas bukti lewat route privat LAP-01 (status 200)
        $evidenceResponse = $this->actingAs($admin)
            ->get($expectedEvidenceUrl);
        $evidenceResponse->assertOk();

        // User biasa non-pelapor dan penyedia ditolak mengakses detail admin maupun bukti privat
        $this->actingAs($otherUser)
            ->get(route('admin.reports.show', $report->id))
            ->assertRedirect(route('user.dashboard'));

        $this->actingAs($otherUser)
            ->get($expectedEvidenceUrl)
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('admin.reports.show', $report->id))
            ->assertRedirect(route('penyedia.dashboard'));

        $this->actingAs($owner)
            ->get($expectedEvidenceUrl)
            ->assertForbidden();

        // Tamu diarahkan ke login
        auth()->logout();
        $this->get($expectedEvidenceUrl)
            ->assertRedirect(route('login'));
    }

    public function test_halaman_detail_menampilkan_status_ditangguhkan_alasan_dan_waktu_lalu_kembali_aktif(): void
    {
        $admin = $this->makeUser('admin');
        $reporter = $this->makeUser('user');
        $owner = $this->makeUser('community_owner');
        $community = $this->makeCommunity($owner);

        $report = $this->makeReport($reporter, $community, [
            'status' => 'resolved',
            'handled_by' => $admin->id,
            'handled_at' => now(),
        ]);

        // Tangguhkan komunitas lewat endpoint laporan
        $suspendReason = 'Aktivitas komunitas terbukti melanggar aturan keselamatan anggota.';
        $this->actingAs($admin)
            ->post(route('admin.reports.community.toggle-status', $community->id), [
                'report_id' => $report->id,
                'reason' => $suspendReason,
            ])
            ->assertRedirect(route('admin.reports.show', $report->id));

        $community->refresh();
        $this->assertFalse($community->is_active);
        $this->assertSame($suspendReason, $community->suspended_reason);
        $this->assertNotNull($community->suspended_at);

        // Detail laporan menampilkan status Ditangguhkan, alasan penangguhan, dan waktu penangguhan
        $this->actingAs($admin)
            ->get(route('admin.reports.show', $report->id))
            ->assertOk()
            ->assertSee('Ditangguhkan')
            ->assertSee($suspendReason)
            ->assertSee($community->suspended_at->format('d/m/Y H:i'));

        // Aktivasi kembali komunitas membersihkan alasan & memulihkan tampilan Aktif
        $this->actingAs($admin)
            ->post(route('admin.reports.community.toggle-status', $community->id), [
                'report_id' => $report->id,
            ])
            ->assertRedirect(route('admin.reports.show', $report->id));

        $community->refresh();
        $this->assertTrue($community->is_active);
        $this->assertNull($community->suspended_reason);
        $this->assertNull($community->suspended_at);

        $this->actingAs($admin)
            ->get(route('admin.reports.show', $report->id))
            ->assertOk()
            ->assertDontSee($suspendReason);
    }
}
