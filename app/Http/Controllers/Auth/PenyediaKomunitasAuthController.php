<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\User;
use App\Support\IndonesiaCities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PenyediaKomunitasAuthController extends Controller
{
    /** Daftar cabang olahraga yang tersedia */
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
     * Tampilkan halaman form daftar / masuk penyedia komunitas.
     */
    public function showForm(string $mode = 'register')
    {
        // Jika sudah login sebagai community_owner, langsung ke dashboard
        if (Auth::check() && Auth::user()->role === 'community_owner') {
            return redirect()->route('penyedia-komunitas.dashboard');
        }

        return view('auth.penyedia-komunitas.form-login-register', [
            'initialMode'     => $mode,
            'sportCategories' => self::SPORT_CATEGORIES,
            'indonesiaCities' => IndonesiaCities::all(),
        ]);
    }

    /**
     * Proses pendaftaran penyedia komunitas baru.
     * Membuat User (role: community_owner) + Community secara atomik.
     */
    public function register(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $request->validate([
            'nama_komunitas'    => ['required', 'string', 'max:255'],
            'sport_category'    => ['required', 'string', 'in:' . implode(',', array_keys(self::SPORT_CATEGORIES))],
            'kota'              => ['required', 'string', Rule::in(IndonesiaCities::all())],
            'nama_host'         => ['required', 'string', 'max:255'],
            'email'             => ['required', 'email', 'max:255', 'unique:users,email'],
            'whatsapp'          => ['required', 'string', 'regex:/^[0-9]+$/', 'min:9', 'max:13'],
            'password'          => ['required', Password::min(8)],
            'terms'             => ['accepted'],
        ], [
            'nama_komunitas.required'   => 'Nama komunitas / klub wajib diisi.',
            'sport_category.required'   => 'Cabang olahraga utama wajib dipilih.',
            'sport_category.in'         => 'Cabang olahraga tidak valid.',
            'kota.required'             => 'Kota / wilayah basecamp wajib diisi.',
            'kota.in'                   => 'Pilih kota atau kabupaten dari daftar resmi wilayah Indonesia.',
            'nama_host.required'        => 'Nama penanggung jawab / host wajib diisi.',
            'email.required'            => 'Email resmi komunitas wajib diisi.',
            'email.unique'              => 'Email sudah digunakan.',
            'email.email'               => 'Format email tidak valid.',
            'whatsapp.required'         => 'Nomor WhatsApp host wajib diisi.',
            'whatsapp.regex'            => 'Nomor WhatsApp host hanya boleh berisi angka.',
            'whatsapp.min'              => 'Nomor WhatsApp host minimal 9 digit angka.',
            'whatsapp.max'              => 'Nomor WhatsApp host maksimal 13 digit angka.',
            'password.required'         => 'Kata sandi wajib diisi.',
            'password.min'              => 'Kata sandi minimal 8 karakter.',
            'terms.accepted'            => 'Kamu harus menyetujui Pakta Integritas Olahraga Bugar.in.',
        ]);

        DB::transaction(function () use ($request) {
            // 1. Buat user dengan role community_owner
            $user = User::create([
                'name'     => $request->nama_host,
                'email'    => $request->email,
                'phone'    => $request->whatsapp,
                'password' => Hash::make($request->password),
                'role'     => 'community_owner',
            ]);

            // 2. Buat komunitas dan hubungkan ke user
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
                'contact_email'       => $request->email,
                'contact_phone'       => $request->whatsapp,
                'verification_status' => 'pending',
                'is_active'           => true,
                'is_public'           => true,
            ]);
        });

        return redirect()->route('auth.penyedia-komunitas.register')
            ->with('registered_success', 'Pendaftaran komunitas berhasil! Akun host kamu telah dibuat.')
            ->with('registered_email', $request->email);
    }

    /**
     * Proses login penyedia komunitas.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required'    => 'Email penyelenggara / host wajib diisi.',
            'email.email'       => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $normalizedEmail = strtolower(trim((string) $request->email));
        $candidate = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if ($candidate && (!empty($candidate->google_id) || is_null($candidate->password))) {
            return back()->withErrors([
                'email' => 'Email atau password salah.',
            ])->withInput($request->only('email', 'form_type'));
        }

        $credentials = [
            'email'    => $candidate ? $candidate->email : $normalizedEmail,
            'password' => $request->password,
        ];

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();

            // Pastikan yang login adalah community_owner
            if (Auth::user()->role !== 'community_owner') {
                Auth::logout();
                return back()->withErrors([
                    'email' => 'Akun ini bukan akun Penyedia Komunitas. Silakan gunakan halaman login yang sesuai.',
                ])->withInput($request->only('email', 'form_type'));
            }

            if (! Auth::user()->is_active) {
                $reason = Auth::user()->suspended_reason;
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('account.suspended')
                    ->with('suspended_reason', $reason);
            }

            return redirect()->intended(route('penyedia-komunitas.dashboard'))
                ->with('success', 'Selamat datang kembali, ' . Auth::user()->name . '!');
        }

        return back()->withErrors([
            'email' => 'Email atau password salah.',
        ])->withInput($request->only('email', 'form_type'));
    }

    /**
     * Logout penyedia komunitas.
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing')
            ->with('success', 'Kamu berhasil keluar dari portal Penyedia Komunitas.');
    }
}
