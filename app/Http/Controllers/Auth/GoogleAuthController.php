<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Streak;
use App\Models\User;
use App\Support\IndonesiaCities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    /** Daftar cabang olahraga yang tersedia untuk komunitas */
    private const SPORT_CATEGORIES = [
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
     * Redirect pengguna ke halaman otorisasi Google.
     * Menggunakan stateless() agar tidak tergantung session cookie saat OAuth redirect
     * (menghindari InvalidStateException di localhost akibat SameSite=Lax).
     * Role dikodekan dalam parameter `state` agar tetap terbawa saat callback.
     */
    public function redirect(Request $request)
    {
        $role = $request->query('role', 'user');
        if (!in_array($role, ['user', 'community_owner'])) {
            $role = 'user';
        }

        $nonce = bin2hex(random_bytes(32));
        session([
            'google_oauth_state' => [
                'nonce' => $nonce,
                'role' => $role,
            ],
        ]);

        $state = base64_encode(json_encode(['nonce' => $nonce, 'role' => $role]));

        $redirectUri = $this->resolveRedirectUri($request);

        $driver = Socialite::driver('google')->stateless()->with(['state' => $state]);
        if ($redirectUri) {
            $driver = $driver->redirectUrl($redirectUri);
        }

        return $driver->redirect();
    }

    /**
     * Normalise redirect URI agar cocok antara 127.0.0.1 dan localhost.
     * Menghindari redirect_uri_mismatch saat Google Console hanya mendaftarkan satu varian.
     */
    protected function resolveRedirectUri(Request $request): ?string
    {
        $configured = config('services.google.redirect');
        if (!$configured) {
            return null;
        }

        // Jika request masuk dari localhost tapi config pakai 127.0.0.1, normalkan
        $host = $request->getHost();
        if ($host === 'localhost' && str_contains($configured, '127.0.0.1')) {
            return str_replace('127.0.0.1', 'localhost', $configured);
        }
        if ($host === '127.0.0.1' && str_contains($configured, 'localhost')) {
            return str_replace('localhost', '127.0.0.1', $configured);
        }

        return $configured;
    }

    /**
     * Handle callback dari Google OAuth.
     */
    public function callback(Request $request)
    {
        $expectedState = session()->pull('google_oauth_state');
        $rawState = (string) $request->query('state', '');
        $decodedState = $rawState !== '' ? json_decode(base64_decode($rawState, true) ?: '', true) : null;

        if (
            !is_array($expectedState) ||
            empty($expectedState['nonce']) ||
            !is_array($decodedState) ||
            empty($decodedState['nonce']) ||
            !hash_equals((string) $expectedState['nonce'], (string) $decodedState['nonce'])
        ) {
            return $this->redirectOnError('user', 'Sesi login Google tidak valid atau telah kedaluwarsa. Silakan coba lagi.');
        }

        $targetRole = in_array($expectedState['role'] ?? 'user', ['user', 'community_owner'], true)
            ? $expectedState['role']
            : 'user';

        $redirectUri = $this->resolveRedirectUri($request);

        try {
            $driver = Socialite::driver('google')->stateless();
            if ($redirectUri) {
                $driver = $driver->redirectUrl($redirectUri);
            }
            $googleUser = $driver->user();
        } catch (\Throwable $e) {
            Log::error('Google OAuth Callback Exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->redirectOnError($targetRole, 'Gagal menghubungkan dengan Google. Pastikan koneksi internet stabil dan coba lagi.');
        }

        // Cek data Google user
        if (!$googleUser || !$googleUser->getEmail()) {
            return $this->redirectOnError($targetRole, 'Tidak dapat membaca email dari akun Google kamu. Pastikan izin profil diberikan.');
        }

        $normalizedEmail = strtolower(trim((string) $googleUser->getEmail()));
        $hasGoogleIdColumn = Schema::hasColumn('users', 'google_id');

        // 1. Cari berdasarkan google_id
        $user = null;
        if ($hasGoogleIdColumn && $googleUser->getId()) {
            $user = User::where('google_id', $googleUser->getId())->first();
        }

        // KASUS A: Akun dengan google_id cocok -> Izinkan login (kecuali admin/suspended)
        if ($user) {
            if ($user->role === 'admin') {
                return $this->redirectOnError($targetRole, 'Akun admin tidak dapat masuk menggunakan Google Login.');
            }

            if (! $user->is_active) {
                session()->forget(['google_target_role', 'google_auth_pending']);
                return redirect()->route('account.suspended')
                    ->with('suspended_reason', $user->suspended_reason);
            }

            if (empty($user->avatar) && $googleUser->getAvatar()) {
                $user->update(['avatar' => $googleUser->getAvatar()]);
            }

            Auth::login($user, remember: true);
            $request->session()->regenerate();
            session()->forget(['google_target_role', 'google_auth_pending']);

            if ($user->role === 'community_owner') {
                return redirect()->route('penyedia-komunitas.dashboard')
                    ->with('success', 'Selamat datang kembali di Portal Komunitas!');
            }

            return redirect()->route('user.dashboard')
                ->with('success', 'Selamat datang kembali, ' . $user->name . '!');
        }

        // 2. Cek apakah email sudah dimiliki akun lain (case-insensitive)
        $emailOwner = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
        if ($emailOwner) {
            if ($emailOwner->role === 'admin') {
                return $this->redirectOnError($targetRole, 'Akun admin tidak dapat masuk menggunakan Google Login.');
            }

            if (empty($emailOwner->google_id)) {
                return $this->redirectOnError(
                    $targetRole,
                    'Email ini terdaftar dengan login manual. Silakan masuk memakai email dan password.'
                );
            }

            return $this->redirectOnError(
                $targetRole,
                'Email ini sudah terhubung dengan akun Google lain.'
            );
        }

        // KASUS B: Akun BARU -> Simpan data Google di session dan arahkan ke Onboarding
        session([
            'google_auth_pending' => [
                'google_id' => $googleUser->getId(),
                'email'     => $googleUser->getEmail(),
                'name'      => $googleUser->getName(),
                'avatar'    => $googleUser->getAvatar(),
                'role'      => $targetRole,
            ]
        ]);

        if ($targetRole === 'community_owner') {
            return redirect()->route('auth.penyedia-komunitas.google-complete');
        }

        return redirect()->route('auth.user.google-complete');
    }

    /**
     * Tampilkan formulir pelengkap profil untuk Pengguna Biasa.
     */
    public function showUserCompleteForm()
    {
        $googleData = session('google_auth_pending');
        if (!$googleData) {
            return redirect()->route('auth.user.login')
                ->with('error', 'Sesi pendaftaran Google telah berakhir atau tidak ditemukan. Silakan klik tombol Google kembali.');
        }

        // Buat username suggestion dari nama atau email
        $baseUsername = Str::slug($googleData['name'] ?? explode('@', $googleData['email'])[0], '_');
        $suggestedUsername = $baseUsername;
        $counter = 1;
        while (User::where('username', $suggestedUsername)->exists()) {
            $suggestedUsername = $baseUsername . '_' . $counter++;
        }

        return view('auth.user.google-complete', [
            'googleData'        => $googleData,
            'suggestedUsername' => $suggestedUsername,
        ]);
    }

    /**
     * Simpan pendaftaran user baru via Google setelah melengkapi form.
     */
    public function storeUserComplete(Request $request)
    {
        $googleData = session('google_auth_pending');
        if (!$googleData) {
            return redirect()->route('auth.user.login')
                ->with('error', 'Sesi pendaftaran Google telah kedaluwarsa. Silakan masuk kembali dengan Google.');
        }

        $request->validate([
            'username'      => ['required', 'string', 'max:50', 'unique:users,username', 'regex:/^[a-zA-Z0-9_.]+$/'],
            'whatsapp'      => ['required', 'string', 'regex:/^[0-9]{9,13}$/'],
            'gender'        => ['required', 'in:male,female'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'terms'         => ['accepted'],
        ], [
            'username.required'      => 'Username wajib diisi.',
            'username.unique'        => 'Username ini sudah digunakan, silakan pilih yang lain.',
            'username.regex'         => 'Username hanya boleh berisi huruf, angka, underscore (_), dan titik (.).',
            'whatsapp.required'      => 'Nomor WhatsApp wajib diisi untuk tiket & notifikasi jadwal.',
            'whatsapp.regex'         => 'Nomor WhatsApp harus berupa 9–13 digit angka.',
            'gender.required'        => 'Jenis kelamin wajib dipilih.',
            'gender.in'              => 'Pilihan jenis kelamin tidak valid.',
            'date_of_birth.required' => 'Tanggal lahir wajib diisi.',
            'date_of_birth.date'     => 'Format tanggal lahir tidak valid.',
            'date_of_birth.before'   => 'Tanggal lahir harus sebelum hari ini.',
            'terms.accepted'         => 'Anda harus menyetujui Syarat & Ketentuan Bugar.in.',
        ]);

        // Cek jika akun sudah terdaftar saat mengisi form
        $normalizedEmail = strtolower(trim((string) $googleData['email']));
        $existingUser = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->when(Schema::hasColumn('users', 'google_id') && !empty($googleData['google_id']), function ($q) use ($googleData) {
                $q->orWhere('google_id', $googleData['google_id']);
            })
            ->first();
        if ($existingUser) {
            session()->forget(['google_auth_pending', 'google_target_role']);
            if ($existingUser->role === 'admin') {
                return redirect()->route('auth.user.login')
                    ->with('error', 'Akun admin tidak dapat masuk menggunakan Google Login.');
            }
            if (empty($existingUser->google_id)) {
                return redirect()->route('auth.user.login')
                    ->with('error', 'Email ini terdaftar dengan login manual. Silakan masuk memakai email dan password.');
            }
            return redirect()->route('auth.user.login')
                ->with('error', 'Akun Google ini sudah terdaftar. Silakan masuk kembali.');
        }

        $userData = [
            'name'              => $googleData['name'] ?? explode('@', $normalizedEmail)[0],
            'username'          => strtolower($request->username),
            'email'             => $normalizedEmail,
            'email_verified_at' => now(),
            'password'          => null,
            'phone'             => $request->whatsapp,
            'gender'            => $request->gender,
            'date_of_birth'     => $request->date_of_birth,
            'avatar'            => $googleData['avatar'] ?? null,
            'role'              => 'user',
            'total_points'      => 0,
            'is_active'         => true,
        ];

        if (Schema::hasColumn('users', 'google_id')) {
            $userData['google_id'] = $googleData['google_id'];
        }

        $user = User::create($userData);

        // Jika user memilih cabang olahraga, buat record streak awal
        if ($request->has('sports') && is_array($request->sports)) {
            foreach ($request->sports as $sport) {
                if (is_string($sport) && !empty($sport)) {
                    Streak::firstOrCreate(
                        ['user_id' => $user->id, 'sport_category' => $sport],
                        ['current_streak' => 0, 'longest_streak' => 0]
                    );
                }
            }
        }

        session()->forget(['google_auth_pending', 'google_target_role']);
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('user.onboarding.sports')
            ->with('success', 'Akun berhasil dibuat! Silakan tentukan cabang olahraga minatmu.');
    }

    /**
     * Tampilkan formulir pelengkap profil untuk Penyedia Komunitas.
     */
    public function showPenyediaCompleteForm()
    {
        $googleData = session('google_auth_pending');
        if (!$googleData) {
            return redirect()->route('auth.penyedia-komunitas.login')
                ->with('error', 'Sesi pendaftaran Google telah berakhir atau tidak ditemukan. Silakan klik tombol Google kembali.');
        }

        return view('auth.penyedia-komunitas.google-complete', [
            'googleData'      => $googleData,
            'sportCategories' => self::SPORT_CATEGORIES,
            'indonesiaCities' => IndonesiaCities::all(),
        ]);
    }

    /**
     * Simpan pendaftaran penyedia komunitas baru via Google.
     */
    public function storePenyediaComplete(Request $request)
    {
        $googleData = session('google_auth_pending');
        if (!$googleData) {
            return redirect()->route('auth.penyedia-komunitas.login')
                ->with('error', 'Sesi pendaftaran Google telah kedaluwarsa. Silakan coba kembali.');
        }

        $request->validate([
            'nama_komunitas' => ['required', 'string', 'max:255'],
            'sport_category' => ['required', 'string', 'in:' . implode(',', array_keys(self::SPORT_CATEGORIES))],
            'kota'           => ['required', 'string', Rule::in(IndonesiaCities::all())],
            'whatsapp'       => ['required', 'string', 'regex:/^[0-9]{9,13}$/'],
            'terms'          => ['accepted'],
        ], [
            'nama_komunitas.required' => 'Nama komunitas / klub wajib diisi.',
            'sport_category.required' => 'Cabang olahraga utama wajib dipilih.',
            'sport_category.in'       => 'Cabang olahraga tidak valid.',
            'kota.required'           => 'Kota / wilayah basecamp wajib dipilih.',
            'kota.in'                 => 'Pilih kota / kabupaten yang tersedia dari daftar.',
            'whatsapp.required'       => 'Nomor WhatsApp host wajib diisi.',
            'whatsapp.regex'          => 'Nomor WhatsApp host harus berupa 9–13 digit angka.',
            'terms.accepted'          => 'Anda harus menyetujui Pakta Integritas Olahraga Bugar.in.',
        ]);

        // Cek jika akun sudah terdaftar saat mengisi form
        $normalizedEmail = strtolower(trim((string) $googleData['email']));
        $existingUser = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->when(Schema::hasColumn('users', 'google_id') && !empty($googleData['google_id']), function ($q) use ($googleData) {
                $q->orWhere('google_id', $googleData['google_id']);
            })
            ->first();
        if ($existingUser) {
            session()->forget(['google_auth_pending', 'google_target_role']);
            if ($existingUser->role === 'admin') {
                return redirect()->route('auth.penyedia-komunitas.login')
                    ->with('error', 'Akun admin tidak dapat masuk menggunakan Google Login.');
            }
            if (empty($existingUser->google_id)) {
                return redirect()->route('auth.penyedia-komunitas.login')
                    ->with('error', 'Email ini terdaftar dengan login manual. Silakan masuk memakai email dan password.');
            }
            return redirect()->route('auth.penyedia-komunitas.login')
                ->with('error', 'Akun Google ini sudah terdaftar. Silakan masuk kembali.');
        }

        $user = DB::transaction(function () use ($request, $googleData, $normalizedEmail) {
            // Generate username unik untuk host jika belum ada
            $baseUsername = Str::slug($googleData['name'] ?? explode('@', $normalizedEmail)[0], '_');
            $hostUsername = $baseUsername;
            $counter = 1;
            while (User::where('username', $hostUsername)->exists()) {
                $hostUsername = $baseUsername . '_' . $counter++;
            }

            $userData = [
                'name'              => $googleData['name'] ?? 'Host ' . $request->nama_komunitas,
                'username'          => $hostUsername,
                'email'             => $normalizedEmail,
                'email_verified_at' => now(),
                'password'          => null,
                'phone'             => $request->whatsapp,
                'avatar'            => $googleData['avatar'] ?? null,
                'role'              => 'community_owner',
                'total_points'      => 0,
                'is_active'         => true,
            ];

            if (Schema::hasColumn('users', 'google_id')) {
                $userData['google_id'] = $googleData['google_id'];
            }

            $user = User::create($userData);

            $slug = Str::slug($request->nama_komunitas);
            $originalSlug = $slug;
            $i = 1;
            while (Community::where('slug', $slug)->exists()) {
                $slug = $originalSlug . '-' . $i++;
            }

            Community::create([
                'owner_id'            => $user->id,
                'name'                => $request->nama_komunitas,
                'slug'                => $slug,
                'sport_category'      => $request->sport_category,
                'city'                => $request->kota,
                'contact_email'       => $googleData['email'],
                'contact_phone'       => $request->whatsapp,
                'verification_status' => 'pending',
                'verified_at'         => null,
                'is_active'           => true,
                'is_public'           => true,
            ]);

            return $user;
        });

        session()->forget(['google_auth_pending', 'google_target_role']);
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('penyedia-komunitas.dashboard')
            ->with('success', 'Komunitas ' . $request->nama_komunitas . ' berhasil didaftarkan! Selamat datang di Portal Komunitas.');
    }

    /**
     * Helper redirect jika terjadi error pada flow callback.
     */
    protected function redirectOnError(string $role, string $message)
    {
        if ($role === 'community_owner') {
            return redirect()->route('auth.penyedia-komunitas.login')
                ->with('error', $message);
        }

        return redirect()->route('auth.user.login')
            ->with('error', $message);
    }
}
