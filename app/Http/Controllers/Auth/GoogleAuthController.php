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

        // Encode role ke dalam state Google agar tersedia di callback tanpa session
        $state = base64_encode(json_encode(['role' => $role, 'ts' => time()]));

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
        // Ambil role dari state Google (prioritas) atau fallback ke session lama
        $targetRole = 'user';
        $rawState = $request->query('state', '');
        if ($rawState) {
            $decoded = json_decode(base64_decode($rawState), true);
            if (is_array($decoded) && isset($decoded['role'])) {
                $targetRole = in_array($decoded['role'], ['user', 'community_owner'])
                    ? $decoded['role']
                    : 'user';
            }
        }
        // Fallback ke session jika state tidak ada / tidak terbaca
        if ($targetRole === 'user') {
            $sessionRole = session('google_target_role', 'user');
            if ($sessionRole === 'community_owner') {
                $targetRole = 'community_owner';
            }
        }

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

        // 1. Cek apakah user sudah terdaftar berdasarkan google_id atau email
        $hasGoogleIdColumn = Schema::hasColumn('users', 'google_id');

        $user = null;
        if ($hasGoogleIdColumn && $googleUser->getId()) {
            $user = User::where('google_id', $googleUser->getId())->first();
        }

        if (!$user && $googleUser->getEmail()) {
            $user = User::where('email', $googleUser->getEmail())->first();
        }

        // KASUS A: Akun SUDAH ADA di database -> Langsung login
        if ($user) {
            if (! $user->is_active) {
                $message = 'Akun Anda sedang ditangguhkan.' . ($user->suspended_reason ? ' Alasan: ' . $user->suspended_reason : '');
                $roleForRedirect = $user->role === 'community_owner' ? 'community_owner' : $targetRole;

                return $this->redirectOnError($roleForRedirect, $message);
            }

            // Update data avatar dan google_id jika belum terhubung
            $updates = [];
            if ($hasGoogleIdColumn && empty($user->google_id)) {
                $updates['google_id'] = $googleUser->getId();
            }
            if (empty($user->avatar) && $googleUser->getAvatar()) {
                $updates['avatar'] = $googleUser->getAvatar();
            }
            if (!empty($updates)) {
                $user->update($updates);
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
        $existingUser = User::where('email', $googleData['email'])->first();
        if ($existingUser) {
            if (! $existingUser->is_active) {
                $message = 'Akun Anda sedang ditangguhkan.' . ($existingUser->suspended_reason ? ' Alasan: ' . $existingUser->suspended_reason : '');
                session()->forget(['google_auth_pending', 'google_target_role']);

                return redirect()->route('auth.user.login')->with('error', $message);
            }

            if (Schema::hasColumn('users', 'google_id') && empty($existingUser->google_id)) {
                $existingUser->update(['google_id' => $googleData['google_id']]);
            }
            Auth::login($existingUser, remember: true);
            $request->session()->regenerate();
            session()->forget(['google_auth_pending', 'google_target_role']);
            return redirect()->route('user.dashboard')
                ->with('success', 'Selamat datang di Bugar.in, ' . $existingUser->name . '!');
        }

        $userData = [
            'name'              => $googleData['name'] ?? explode('@', $googleData['email'])[0],
            'username'          => strtolower($request->username),
            'email'             => $googleData['email'],
            'email_verified_at' => now(),
            'password'          => Hash::make(Str::random(32)),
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
        $existingUser = User::where('email', $googleData['email'])->first();
        if ($existingUser) {
            if (! $existingUser->is_active) {
                $message = 'Akun Anda sedang ditangguhkan.' . ($existingUser->suspended_reason ? ' Alasan: ' . $existingUser->suspended_reason : '');
                session()->forget(['google_auth_pending', 'google_target_role']);

                return redirect()->route('auth.penyedia-komunitas.login')->with('error', $message);
            }

            if (Schema::hasColumn('users', 'google_id') && empty($existingUser->google_id)) {
                $existingUser->update(['google_id' => $googleData['google_id']]);
            }
            Auth::login($existingUser, remember: true);
            $request->session()->regenerate();
            session()->forget(['google_auth_pending', 'google_target_role']);
            return redirect()->route('penyedia-komunitas.dashboard')
                ->with('success', 'Selamat datang kembali di Portal Komunitas!');
        }

        $user = DB::transaction(function () use ($request, $googleData) {
            // Generate username unik untuk host jika belum ada
            $baseUsername = Str::slug($googleData['name'] ?? explode('@', $googleData['email'])[0], '_');
            $hostUsername = $baseUsername;
            $counter = 1;
            while (User::where('username', $hostUsername)->exists()) {
                $hostUsername = $baseUsername . '_' . $counter++;
            }

            $userData = [
                'name'              => $googleData['name'] ?? 'Host ' . $request->nama_komunitas,
                'username'          => $hostUsername,
                'email'             => $googleData['email'],
                'email_verified_at' => now(),
                'password'          => Hash::make(Str::random(32)),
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
