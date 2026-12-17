<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\IndonesiaCities;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AkunController extends Controller
{
    /** Daftar kategori olahraga yang tersedia */
    public const SPORT_CATEGORIES = [
        'lari'       => 'Lari / Running',
        'sepeda'     => 'Sepeda / Cycling',
        'renang'     => 'Renang / Swimming',
        'badminton'  => 'Badminton',
        'basket'     => 'Basket / Basketball',
        'futsal'     => 'Futsal / Football',
        'padel'      => 'Padel',
        'tenis'      => 'Tenis',
        'yoga'       => 'Yoga / Pilates',
        'voli'       => 'Voli / Volleyball',
        'hiking'     => 'Hiking / Outdoor',
        'gym'        => 'Gym / Fitness',
        'martial'    => 'Bela Diri',
        'other'      => 'Olahraga Lainnya',
    ];

    /**
     * Tampilkan halaman pengaturan profil dan komunitas host.
     */
    public function index()
    {
        /** @var User $user */
        $user = Auth::user();

        $community = Community::where('owner_id', $user->id)->first();

        // Sinkronkan jumlah followers tanpa auto-verify
        if ($community) {
            $followersCount = $community->followers()->count();
            if ($followersCount !== $community->followers_count) {
                $community->update(['followers_count' => $followersCount]);
            }
        }

        $followersCount = $community?->followers_count ?? 0;
        $followersTarget = 15;
        $followersProgress = min(100, (int) round(($followersCount / $followersTarget) * 100));
        $canClaimFree = $followersCount >= $followersTarget;

        return view('penyedia-komunitas.akun.index', [
            'user' => $user,
            'community' => $community,
            'sportCategories' => self::SPORT_CATEGORIES,
            'indonesiaCities' => IndonesiaCities::all(),
            'followersCount' => $followersCount,
            'followersTarget' => $followersTarget,
            'followersProgress' => $followersProgress,
            'canClaimFree' => $canClaimFree,
        ]);
    }

    /**
     * Perbarui data profil penanggung jawab (PIC / Host).
     */
    public function updateProfile(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^[0-9]{9,13}$/'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'name.required' => 'Nama penanggung jawab wajib diisi.',
            'phone.required' => 'Nomor WhatsApp / telepon penanggung jawab wajib diisi.',
            'phone.regex' => 'Nomor WhatsApp / telepon harus berupa 9–13 digit angka.',
            'avatar.image' => 'File avatar harus berupa gambar (JPG, PNG, atau WEBP).',
            'avatar.max' => 'Ukuran avatar maksimal 2MB.',
        ]);

        $disk = config('filesystems.default');

        if ($request->hasFile('avatar')) {
            if ($user->avatar && !str_starts_with($user->avatar, 'http') && Storage::disk($disk)->exists($user->avatar)) {
                Storage::disk($disk)->delete($user->avatar);
            }
            $avatarPath = $request->file('avatar')->store('users/avatars', $disk);
            $validated['avatar'] = $avatarPath;
        }

        $user->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'avatar' => $validated['avatar'] ?? $user->avatar,
        ]);

        // Sinkronkan juga nomor kontak penanggung jawab di komunitas jika ada
        $community = Community::where('owner_id', $user->id)->first();
        if ($community) {
            $community->update([
                'contact_phone' => $validated['phone'],
            ]);
        }

        return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'penanggung_jawab'])
            ->with('success', 'Profil penanggung jawab berhasil diperbarui!');
    }

    /**
     * Perbarui data profil komunitas (nama, deskripsi, kota, kontak, cover, logo).
     */
    public function updateCommunity(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $community = Community::where('owner_id', $user->id)->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sport_category' => ['required', 'string', Rule::in(array_keys(self::SPORT_CATEGORIES))],
            'city' => ['required', 'string', Rule::in(IndonesiaCities::all())],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1500'],
            'contact_phone' => ['required', 'string', 'regex:/^[0-9]{9,13}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'instagram' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'cover_image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:3072'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'name.required' => 'Nama komunitas wajib diisi.',
            'sport_category.required' => 'Kategori olahraga wajib dipilih.',
            'city.required' => 'Kota basecamp komunitas wajib diisi.',
            'city.in' => 'Pilih kota atau kabupaten dari daftar resmi wilayah Indonesia.',
            'contact_phone.required' => 'Nomor telepon / WhatsApp kontak komunitas wajib diisi.',
            'contact_phone.regex' => 'Nomor telepon / WhatsApp kontak komunitas harus berupa 9–13 digit angka.',
            'contact_email.email' => 'Format email kontak tidak valid.',
            'cover_image.image' => 'Cover komunitas harus berupa gambar (JPG, PNG, atau WEBP).',
            'cover_image.max' => 'Ukuran banner cover maksimal 3MB.',
            'logo.image' => 'Logo komunitas harus berupa gambar (JPG, PNG, atau WEBP).',
            'logo.max' => 'Ukuran logo maksimal 2MB.',
        ]);

        $disk = config('filesystems.default');

        // Handle Cover Image Upload
        if ($request->hasFile('cover_image')) {
            if ($community->cover_image && Storage::disk($disk)->exists($community->cover_image)) {
                Storage::disk($disk)->delete($community->cover_image);
            }
            $coverPath = $request->file('cover_image')->store('communities/covers', $disk);
            $validated['cover_image'] = $coverPath;
        }

        // Handle Logo Upload
        if ($request->hasFile('logo')) {
            if ($community->logo && Storage::disk($disk)->exists($community->logo)) {
                Storage::disk($disk)->delete($community->logo);
            }
            $logoPath = $request->file('logo')->store('communities/logos', $disk);
            $validated['logo'] = $logoPath;
        }

        // Clean instagram username / handle
        $instagram = $validated['instagram'] ?? null;
        if ($instagram) {
            $instagram = ltrim($instagram, '@');
        }

        $community->update([
            'name' => $validated['name'],
            'sport_category' => $validated['sport_category'],
            'city' => $validated['city'],
            'location' => $validated['location'] ?? null,
            'description' => $validated['description'] ?? null,
            'contact_phone' => $validated['contact_phone'],
            'contact_email' => $validated['contact_email'] ?? null,
            'instagram' => $instagram,
            'website' => $validated['website'] ?? null,
            'cover_image' => $validated['cover_image'] ?? $community->cover_image,
            'logo' => $validated['logo'] ?? $community->logo,
        ]);

        // Pastikan phone user juga sinkron jika berubah
        if (!empty($validated['contact_phone'])) {
            $user->update(['phone' => $validated['contact_phone']]);
        }

        return redirect()->route('penyedia-komunitas.akun.index')
            ->with('success', 'Informasi dan cover komunitas berhasil diperbarui!');
    }

    /** Simpan rekening transfer dan QRIS default untuk event berbayar. */
    public function updatePaymentSettings(Request $request)
    {
        $community = Community::where('owner_id', Auth::id())->firstOrFail();

        $validated = $request->validate([
            'payment_bank' => ['nullable', 'required_with:payment_account,payment_account_name', 'string', 'max:100'],
            'payment_account' => ['nullable', 'required_with:payment_bank,payment_account_name', 'regex:/^[0-9]{6,20}$/'],
            'payment_account_name' => ['nullable', 'required_with:payment_bank,payment_account', 'string', 'max:255'],
            'payment_qris_image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'payment_bank.required_with' => 'Nama bank wajib dilengkapi bersama nomor rekening dan nama pemilik.',
            'payment_account.required_with' => 'Nomor VA wajib dilengkapi bersama bank dan nama pemilik.',
            'payment_account.regex' => 'Nomor VA harus berupa 6 sampai 20 digit angka.',
            'payment_account_name.required_with' => 'Nama pemilik rekening wajib dilengkapi bersama bank dan nomor VA.',
            'payment_qris_image.image' => 'QRIS harus berupa file gambar.',
            'payment_qris_image.mimes' => 'QRIS harus berformat JPG, JPEG, PNG, atau WEBP.',
            'payment_qris_image.max' => 'Ukuran QRIS maksimal 2 MB.',
        ]);

        $oldQrisPath = $community->payment_qris_image;
        $qrisPath = $oldQrisPath;
        if ($request->hasFile('payment_qris_image')) {
            $disk = config('filesystems.default');
            try {
                $qrisPath = $request->file('payment_qris_image')->store('communities/payment-qris', $disk);
            } catch (\Throwable $e) {
                return back()->withInput()->withErrors([
                    'payment_qris_image' => 'QRIS gagal disimpan. Silakan coba lagi.',
                ])->with('activeTab', 'pembayaran');
            }

            if (!$qrisPath) {
                return back()->withInput()->withErrors([
                    'payment_qris_image' => 'QRIS gagal disimpan. Silakan coba lagi.',
                ])->with('activeTab', 'pembayaran');
            }
        }

        $community->payment_bank = $validated['payment_bank'] ?? null;
        $community->payment_account = $validated['payment_account'] ?? null;
        $community->payment_account_name = $validated['payment_account_name'] ?? null;
        $community->payment_qris_image = $qrisPath;
        $community->save();

        if ($oldQrisPath && $oldQrisPath !== $qrisPath) {
            Storage::disk(config('filesystems.default'))->delete($oldQrisPath);
        }

        return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'pembayaran'])
            ->with('success', 'Tujuan pembayaran default berhasil disimpan.');
    }

    /**
     * Ajukan verifikasi komunitas (versi gratis 15 pengikut atau berbayar).
     * Seluruh jalur masuk ke status 'pending' untuk diverifikasi oleh admin.
     */
    public function verify(Request $request, PaymentService $payments)
    {
        /** @var User $user */
        $user = Auth::user();

        $community = Community::where('owner_id', $user->id)->firstOrFail();

        if ($community->verification_status === 'verified') {
            return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi'])
                ->with('error', 'Komunitas Anda sudah berstatus resmi terverifikasi.');
        }

        $adminAccounts = config('payment.admin_accounts', []);
        $availableAccountKeys = array_keys(array_filter($adminAccounts, static function ($account, $key) {
            return is_array($account)
                && ($account['key'] ?? null) === $key
                && filled($account['account'] ?? null)
                && filled($account['name'] ?? null)
                && !str_starts_with((string) $account['account'], 'ISI_')
                && !str_starts_with((string) $account['name'], 'ISI_')
                && ($key !== 'qris' || filled($account['qris_image'] ?? null));
        }, ARRAY_FILTER_USE_BOTH));

        $validated = $request->validate([
            'verification_type' => ['required', 'in:free,paid'],
            'account_key' => ['required_if:verification_type,paid', 'nullable', 'string', Rule::in($availableAccountKeys)],
        ], [
            'account_key.required_if' => 'Pilih satu rekening tujuan pembayaran admin.',
            'account_key.in' => 'Rekening tujuan yang dipilih belum tersedia. Hubungi admin untuk informasi selanjutnya.',
        ]);

        $type = $validated['verification_type'];

        // Pengajuan gratis yang masih pending tetap tidak dapat diajukan ulang.
        // Pengajuan paid pending boleh diteruskan untuk menyelesaikan transaksi yang belum sempat dibuat.
        if (
            $community->verification_status === 'pending'
            && !empty($community->verification_requested_at)
            && ($community->verification_type !== 'paid' || $type !== 'paid')
        ) {
            return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi'])
                ->with('error', 'Pengajuan verifikasi komunitas Anda sedang dalam proses peninjauan oleh admin.');
        }

        if ($type === 'free') {
            // Syarat: Minimal 15 pengikut
            $actualFollowers = $community->followers()->count();
            if ($actualFollowers < 15) {
                return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi'])
                    ->with('error', "Komunitas belum memenuhi syarat verifikasi gratis. Diperlukan minimal 15 pengikut (saat ini baru {$actualFollowers} pengikut).");
            }

            $community->verification_status = 'pending';
            $community->rejection_reason = null;
            if (Schema::hasColumn('communities', 'verification_type')) {
                $community->verification_type = 'free_followers';
            }
            if (Schema::hasColumn('communities', 'verification_requested_at')) {
                $community->verification_requested_at = now();
            }
            $community->save();

            return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi'])
                ->with('success', 'Pengajuan verifikasi komunitas (15+ pengikut) berhasil dikirim. Menunggu persetujuan admin.');
        }

        if ($type === 'paid') {
            $accountKey = $validated['account_key'];

            try {
                DB::transaction(function () use ($community, $accountKey, $user, $payments): void {
                    $lockedCommunity = Community::query()
                        ->whereKey($community->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($lockedCommunity->verification_status === 'verified') {
                        throw ValidationException::withMessages([
                            'verification_type' => 'Komunitas ini sudah terverifikasi.',
                        ]);
                    }

                    if ($lockedCommunity->verification_status === 'pending' && !empty($lockedCommunity->verification_requested_at) && $lockedCommunity->verification_type !== 'paid') {
                        throw ValidationException::withMessages([
                            'verification_type' => 'Pengajuan gratis yang masih ditinjau tidak dapat diganti menjadi pengajuan berbayar.',
                        ]);
                    }

                    $lockedCommunity->verification_status = 'pending';
                    $lockedCommunity->verification_type = 'paid';
                    $lockedCommunity->verification_fee = 99000;
                    $lockedCommunity->verification_payment_method = $accountKey;
                    $lockedCommunity->verification_requested_at = now();
                    $lockedCommunity->rejection_reason = null;
                    $lockedCommunity->verified_at = null;
                    $lockedCommunity->save();

                    $payments->createCommunityVerification($lockedCommunity, $accountKey, $user);
                });
            } catch (AuthorizationException $exception) {
                abort(403, 'Anda tidak berhak membuat pembayaran verifikasi untuk komunitas ini.');
            } catch (ValidationException $exception) {
                return back()
                    ->withErrors($exception->errors())
                    ->withInput()
                    ->with('activeTab', 'verifikasi');
            }

            return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi'])
                ->with('success', 'Transaksi verifikasi berbayar disiapkan. Lakukan transfer manual dan unggah bukti untuk diperiksa admin.');
        }

        return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi']);
    }

    public function submitVerificationProof(Request $request, Payment $payment, PaymentService $payments)
    {
        $user = Auth::user();
        $community = Community::query()
            ->where('owner_id', $user->getKey())
            ->whereKey($payment->community_id)
            ->firstOrFail();

        abort_unless(
            $payment->purpose === Payment::PURPOSE_COMMUNITY_VERIFICATION
                && (int) $payment->payer_id === (int) $user->getKey(),
            404
        );

        abort_unless(
            $community->verification_type === 'paid'
                && $community->verification_status === 'pending'
                && (int) $community->payments()
                    ->where('purpose', Payment::PURPOSE_COMMUNITY_VERIFICATION)
                    ->latest('id')
                    ->value('id') === (int) $payment->getKey(),
            404
        );

        $validated = $request->validate([
            'proof' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'sender_name' => ['required', 'string', 'max:255'],
            'transferred_at' => ['required', 'date'],
        ], [
            'proof.required' => 'Bukti transfer wajib diunggah.',
            'proof.image' => 'Bukti transfer harus berupa gambar.',
            'proof.mimes' => 'Bukti transfer harus berformat JPG, JPEG, PNG, atau WEBP.',
            'proof.max' => 'Ukuran bukti transfer maksimal 2 MB.',
            'sender_name.required' => 'Nama pengirim wajib diisi.',
            'sender_name.max' => 'Nama pengirim maksimal 255 karakter.',
            'transferred_at.required' => 'Waktu transfer wajib diisi.',
            'transferred_at.date' => 'Waktu transfer tidak valid.',
        ]);

        try {
            $payments->submitProof($payment, $request->file('proof'), [
                'sender_name' => $validated['sender_name'],
                'transferred_at' => $validated['transferred_at'],
            ], $user);
        } catch (AuthorizationException $exception) {
            abort(403, 'Anda tidak berhak mengunggah bukti pembayaran komunitas ini.');
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput()
                ->with('activeTab', 'verifikasi');
        }

        return redirect()->route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi'])
            ->with('success', 'Bukti transfer berhasil dikirim dan sedang menunggu pemeriksaan admin.');
    }
}
