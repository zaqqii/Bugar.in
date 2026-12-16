<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Payment;
use App\Models\User;
use App\Services\AdminPaymentSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private ?string $originalJson = null;

    protected function setUp(): void
    {
        parent::setUp();

        $path = storage_path('app/' . AdminPaymentSettingService::STORAGE_FILE);
        if (File::exists($path)) {
            $this->originalJson = File::get($path);
        }
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/' . AdminPaymentSettingService::STORAGE_FILE);
        if ($this->originalJson !== null) {
            File::put($path, $this->originalJson);
        } elseif (File::exists($path)) {
            File::delete($path);
        }

        parent::tearDown();
    }

    public function test_admin_can_update_two_banks_and_one_qris_and_provider_can_pay_and_upload_proof(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Uji Verifikasi',
            'slug' => 'komunitas-uji-' . Str::random(5),
            'sport_category' => 'futsal',
            'verification_status' => 'pending',
            'is_active' => true,
            'is_public' => true,
        ]);

        // 1. Admin dapat membuka halaman pengaturan pembayaran
        $this->actingAs($admin)
            ->get(route('admin.payment-settings.edit'))
            ->assertOk()
            ->assertSee('Pengaturan Rekening &amp; QRIS Admin', false);

        // 2. Non-admin ditolak (redirect oleh EnsureAdmin)
        $this->actingAs($owner)
            ->get(route('admin.payment-settings.edit'))
            ->assertRedirect();

        // 3. Admin menyimpan 2 bank VA & 1 QRIS
        $qrisFile = UploadedFile::fake()->image('qris.png', 300, 300);

        $this->actingAs($admin)
            ->put(route('admin.payment-settings.update'), [
                'bank_1_name' => 'BCA',
                'bank_1_account' => '88011223344556',
                'bank_1_holder' => 'Bugar.in Official',
                'bank_2_name' => 'Mandiri',
                'bank_2_account' => '89099887766554',
                'bank_2_holder' => 'Bugar.in Official',
                'qris_holder' => 'Bugar.in QRIS',
                'qris_merchant_id' => '000900112233',
                'qris_image' => $qrisFile,
            ])
            ->assertRedirect(route('admin.payment-settings.edit'));

        $accounts = config('payment.admin_accounts');
        $this->assertCount(3, $accounts);
        $this->assertSame('88011223344556', $accounts['bca']['account']);
        $this->assertSame('89099887766554', $accounts['mandiri']['account']);
        $this->assertNotEmpty($accounts['qris']['qris_image']);

        // Bersihkan salinan public/media hasil fake upload test
        $publicCopy = public_path((string) $accounts['qris']['qris_image']);
        if (File::exists($publicCopy)) {
            File::delete($publicCopy);
        }

        // 4. Penyedia memilih QRIS untuk verifikasi berbayar & mengunggah bukti bayar
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.akun.verify'), [
                'verification_type' => 'paid',
                'account_key' => 'qris',
            ])
            ->assertRedirect(route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi']));

        $payment = Payment::query()
            ->where('community_id', $community->id)
            ->where('purpose', Payment::PURPOSE_COMMUNITY_VERIFICATION)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(Payment::METHOD_QRIS, $payment->method);
        $this->assertSame('Bugar.in QRIS', $payment->destination_name);

        $proofFile = UploadedFile::fake()->image('bukti.jpg', 400, 400);

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.akun.verification-proof', $payment), [
                'sender_name' => 'Owner Komunitas',
                'transferred_at' => now()->format('Y-m-d\TH:i'),
                'proof' => $proofFile,
            ])
            ->assertRedirect();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_PROOF_UPLOADED, $payment->status);

        // 5. Admin meninjau & menyetujui verifikasi komunitas
        $this->actingAs($admin)
            ->get(route('admin.verifications.index'))
            ->assertOk()
            ->assertSee($community->name);

        $this->actingAs($admin)
            ->patch(route('admin.verifications.approve', $community))
            ->assertRedirect();

        $community->refresh();
        $this->assertSame('verified', $community->verification_status);
    }
}
