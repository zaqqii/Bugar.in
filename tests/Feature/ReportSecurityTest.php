<?php

namespace Tests\Feature;

use App\Http\Controllers\User\ReportController as UserReportController;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function makeReportWithEvidence(): array
    {
        Storage::fake('r2_private');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $reporter = User::factory()->create([
            'role' => 'user',
            'name' => 'Pelapor Rahasia',
            'email' => 'pelapor.rahasia@example.test',
            'is_active' => true,
        ]);
        $otherUser = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);
        $reportedMember = User::factory()->create([
            'role' => 'user',
            'name' => 'Anggota Terlapor',
            'email' => 'anggota.terlapor@example.test',
            'is_active' => true,
        ]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Lari',
            'slug' => 'komunitas-lari-' . Str::random(5),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        $path = UploadedFile::fake()->image('bukti.jpg')->store('reports/evidence', 'r2_private');

        $report = new Report();
        $report->forceFill([
            'reporter_id' => $reporter->id,
            'reportable_type' => User::class,
            'reportable_id' => $reportedMember->id,
            'community_id' => $community->id,
            'reason' => UserReportController::USER_REASONS[0],
            'description' => 'Kronologi pelanggaran yang cukup panjang untuk validasi.',
            'evidence' => 'https://example.com/bukti-rahasia',
            'evidence_images' => [$path],
            'status' => 'pending',
        ])->save();

        return compact('admin', 'reporter', 'otherUser', 'owner', 'reportedMember', 'community', 'report', 'path');
    }

    public function test_akses_bukti_tanpa_login_ditolak(): void
    {
        ['report' => $report] = $this->makeReportWithEvidence();

        $response = $this->get(route('reports.evidence', ['report' => $report->id, 'index' => 0]));
        $response->assertRedirect(route('auth.user.login'));
    }

    public function test_akses_bukti_oleh_user_lain_dan_penyedia_ditolak(): void
    {
        ['report' => $report, 'otherUser' => $otherUser, 'owner' => $owner] = $this->makeReportWithEvidence();

        $this->actingAs($otherUser)
            ->get(route('reports.evidence', ['report' => $report->id, 'index' => 0]))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('reports.evidence', ['report' => $report->id, 'index' => 0]))
            ->assertForbidden();
    }

    public function test_akses_bukti_oleh_admin_dan_pelapor_berhasil_dengan_header_aman(): void
    {
        ['report' => $report, 'admin' => $admin, 'reporter' => $reporter] = $this->makeReportWithEvidence();

        foreach ([$admin, $reporter] as $authorizedUser) {
            $response = $this->actingAs($authorizedUser)
                ->get(route('reports.evidence', ['report' => $report->id, 'index' => 0]));

            $response->assertOk();
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
            $cacheControl = (string) $response->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl);
            $this->assertStringContainsString('no-store', $cacheControl);
        }
    }

    public function test_path_tidak_tercatat_atau_traversal_pada_laporan_ditolak(): void
    {
        ['report' => $report, 'admin' => $admin] = $this->makeReportWithEvidence();

        // Index tidak ada di evidence_images
        $this->actingAs($admin)
            ->get(route('reports.evidence', ['report' => $report->id, 'index' => 99]))
            ->assertNotFound();

        // Laporan dengan path traversal / direktori di luar reports/evidence/
        $badReport = new Report();
        $badReport->forceFill([
            'reporter_id' => $admin->id,
            'reportable_type' => User::class,
            'reportable_id' => $report->reportable_id,
            'community_id' => $report->community_id,
            'reason' => UserReportController::USER_REASONS[0],
            'description' => 'Tes path traversal tidak boleh lolos.',
            'evidence_images' => ['../../.env', 'payments/1/secret.jpg'],
            'status' => 'pending',
        ])->save();

        $this->actingAs($admin)
            ->get(route('reports.evidence', ['report' => $badReport->id, 'index' => 0]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('reports.evidence', ['report' => $badReport->id, 'index' => 1]))
            ->assertNotFound();
    }

    public function test_media_menolak_path_bukti_tetapi_tetap_melayani_aset_publik(): void
    {
        ['path' => $path] = $this->makeReportWithEvidence();

        $this->get('/media/' . $path)->assertNotFound();
        $this->get('/media/reports/evidence/tidak-ada.jpg')->assertNotFound();
        $this->get('/media/payments/1/proof.jpg')->assertNotFound();

        $publicAvatar = 'users/avatars/7xPpIrPK3GmdCZevvfcpr15ZaOuYywOIBxbnu1a4.webp';
        $publicAvatarPath = public_path('media/' . $publicAvatar);
        if (is_readable($publicAvatarPath)) {
            $this->get('/media/' . $publicAvatar)->assertOk();
        }
    }

    public function test_reason_tidak_valid_ditolak_untuk_laporan_komunitas_dan_user(): void
    {
        ['otherUser' => $reporter, 'reportedMember' => $reported, 'community' => $community] = $this->makeReportWithEvidence();

        $this->actingAs($reporter)
            ->post(route('user.reports.community.store', $community->id), [
                'reason' => 'Alasan Bebas Yang Tidak Terdaftar',
                'description' => 'Deskripsi pelanggaran komunitas minimal lima belas karakter.',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($reporter)
            ->post(route('user.reports.user.store', $reported->id), [
                'reason' => 'Alasan Bebas Yang Tidak Terdaftar',
                'description' => 'Deskripsi pelanggaran user minimal lima belas karakter.',
            ])
            ->assertSessionHasErrors('reason');
    }

    public function test_penyedia_tidak_bisa_mengubah_status_laporan_dan_tidak_melihat_identitas_atau_bukti(): void
    {
        ['owner' => $owner, 'report' => $report, 'reporter' => $reporter, 'reportedMember' => $reportedMember] = $this->makeReportWithEvidence();

        // Route ubah status penyedia sudah dihapus
        $this->actingAs($owner)
            ->post('/penyedia-komunitas/laporan/' . $report->id . '/dismiss', ['reason' => 'Alasan penolakan minimal sepuluh karakter.'])
            ->assertNotFound();

        $this->actingAs($owner)
            ->post('/penyedia-komunitas/laporan/' . $report->id . '/forward', ['request_note' => 'Catatan permintaan minimal sepuluh karakter.'])
            ->assertNotFound();

        // Halaman index penyedia tidak memuat nama/email pelapor maupun email anggota
        $indexResponse = $this->actingAs($owner)->get(route('penyedia-komunitas.laporan.index'));
        $indexResponse->assertOk();
        $indexResponse->assertDontSee($reporter->name);
        $indexResponse->assertDontSee($reporter->email);
        $indexResponse->assertDontSee($reportedMember->email);
        $indexResponse->assertSee($report->reason);

        // Halaman show penyedia tidak mengubah status dari pending ke under_review,
        // tidak memuat nama/email pelapor, tidak memuat email anggota, dan tidak memuat bukti
        $showResponse = $this->actingAs($owner)->get(route('penyedia-komunitas.laporan.show', $report->id));
        $showResponse->assertOk();
        $showResponse->assertDontSee($reporter->name);
        $showResponse->assertDontSee($reporter->email);
        $showResponse->assertDontSee($reportedMember->email);
        $showResponse->assertDontSee('bukti-rahasia');
        $showResponse->assertDontSee(route('reports.evidence', ['report' => $report->id, 'index' => 0]));
        $showResponse->assertSee($report->reason);
        $showResponse->assertSee($report->description);
        $showResponse->assertSee($reportedMember->name);

        $this->assertSame('pending', $report->fresh()->status);
    }

    public function test_media_menolak_variasi_path_bukti_dan_direktori_di_luar_allowlist(): void
    {
        ['path' => $path] = $this->makeReportWithEvidence();
        $file = basename($path);

        $this->get('/media/./reports/evidence/' . $file)->assertNotFound();
        $this->get('/media/Reports/evidence/' . $file)->assertNotFound();
        $this->get('/media//reports/evidence/' . $file)->assertNotFound();
        $this->get('/media/payments/1/x.jpg')->assertNotFound();
        $this->get('/media/folder-privat-acak/file.jpg')->assertNotFound();
    }
}
