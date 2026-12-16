<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class AdminPaymentSettingService
{
    public const STORAGE_FILE = 'admin_payment_accounts.json';

    public static function bootIntoConfig(): void
    {
        $path = storage_path('app/' . self::STORAGE_FILE);

        if (! File::exists($path)) {
            return;
        }

        $decoded = json_decode((string) File::get($path), true);

        if (! is_array($decoded) || $decoded === []) {
            return;
        }

        config(['payment.admin_accounts' => $decoded]);
    }

    public function getAccounts(): array
    {
        $defaults = config('payment.admin_accounts', []);

        $bank1 = $defaults['bca'] ?? [
            'key' => 'bca',
            'bank' => 'BCA',
            'account' => '88010293847561',
            'name' => 'Bugar.in Official',
            'qris_image' => null,
        ];

        $bank2 = $defaults['mandiri'] ?? [
            'key' => 'mandiri',
            'bank' => 'Mandiri',
            'account' => '89020384756192',
            'name' => 'Bugar.in Official',
            'qris_image' => null,
        ];

        $qris = $defaults['qris'] ?? [
            'key' => 'qris',
            'bank' => 'QRIS',
            'account' => '00090011223344',
            'name' => 'Bugar.in Official',
            'qris_image' => null,
        ];

        // Jika key bank sebelumnya diubah/kustom, ambil 2 non-qris pertama + 1 qris
        $nonQris = collect($defaults)->reject(fn ($acc, $key) => $key === 'qris')->values();
        if ($nonQris->count() >= 2) {
            $bank1 = $nonQris->get(0);
            $bank2 = $nonQris->get(1);
        }

        return [
            'bank_1' => $bank1,
            'bank_2' => $bank2,
            'qris' => $qris,
        ];
    }

    public function saveAccounts(array $validated, ?UploadedFile $qrisFile = null): array
    {
        $current = $this->getAccounts();
        $qrisPath = $current['qris']['qris_image'] ?? null;

        if ($qrisFile instanceof UploadedFile) {
            $disk = config('filesystems.default', 'local');
            $storedPath = $qrisFile->store('communities/payment-qris', $disk);

            if ($storedPath) {
                // Salin ke public/media agar asset('media/...') langsung tersedia di lokal & container
                $publicTarget = public_path('media/' . $storedPath);
                File::ensureDirectoryExists(dirname($publicTarget));
                File::copy($qrisFile->getRealPath(), $publicTarget);

                $qrisPath = 'media/' . ltrim($storedPath, '/');
            }
        }

        $accounts = [
            'bca' => [
                'key' => 'bca',
                'bank' => trim((string) $validated['bank_1_name']),
                'account' => trim((string) $validated['bank_1_account']),
                'name' => trim((string) $validated['bank_1_holder']),
                'qris_image' => null,
            ],
            'mandiri' => [
                'key' => 'mandiri',
                'bank' => trim((string) $validated['bank_2_name']),
                'account' => trim((string) $validated['bank_2_account']),
                'name' => trim((string) $validated['bank_2_holder']),
                'qris_image' => null,
            ],
            'qris' => [
                'key' => 'qris',
                'bank' => 'QRIS',
                'account' => trim((string) ($validated['qris_merchant_id'] ?? '00090011223344')),
                'name' => trim((string) $validated['qris_holder']),
                'qris_image' => $qrisPath,
            ],
        ];

        $storagePath = storage_path('app/' . self::STORAGE_FILE);
        File::ensureDirectoryExists(dirname($storagePath));
        File::put($storagePath, json_encode($accounts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        config(['payment.admin_accounts' => $accounts]);

        return $accounts;
    }
}
