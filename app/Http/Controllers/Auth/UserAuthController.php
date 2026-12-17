<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserAuthController extends Controller
{
    /**
     * Tampilkan halaman form daftar / masuk user.
     */
    public function showForm(string $mode = 'register')
    {
        // Jika sudah login, langsung ke dashboard
        if (Auth::check() && Auth::user()->role === 'user') {
            return redirect()->route('user.dashboard');
        }

        return view('auth.user.form-login-register', ['initialMode' => $mode]);
    }

    /**
     * Proses pendaftaran user baru.
     */
    public function register(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $request->validate([
            'nama'      => ['required', 'string', 'max:255', 'regex:/^[^\d]+$/', 'unique:users,name'],
            'username'  => ['required', 'string', 'max:50', 'unique:users,username', 'regex:/^[a-zA-Z0-9_.]+$/'],
            'email'     => ['required', 'email', 'max:255', 'unique:users,email'],
            'whatsapp'      => ['required', 'string', 'regex:/^[0-9]+$/', 'min:9', 'max:13'],
            'gender'        => ['required', 'in:male,female'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'password'      => ['required', 'confirmed', Password::min(8)],
            'terms'     => ['accepted'],
        ], [
            'nama.required'      => 'Nama lengkap wajib diisi.',
            'nama.regex'         => 'Nama lengkap tidak boleh mengandung angka.',
            'nama.unique'        => 'Nama ini sudah digunakan, silakan pilih nama lain.',
            'username.required'  => 'Username wajib diisi.',
            'username.unique'    => 'Username ini sudah dipakai.',
            'username.regex'     => 'Username hanya boleh berisi huruf, angka, garis bawah (_), dan titik (.).',
            'email.required'     => 'Alamat email wajib diisi.',
            'email.email'        => 'Format alamat email tidak valid.',
            'email.unique'       => 'Email sudah digunakan.',
            'whatsapp.required'      => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.regex'         => 'Nomor WhatsApp hanya boleh berisi angka.',
            'whatsapp.min'           => 'Nomor WhatsApp minimal 9 digit angka.',
            'whatsapp.max'           => 'Nomor WhatsApp maksimal 13 digit angka.',
            'gender.required'        => 'Jenis kelamin wajib dipilih.',
            'gender.in'              => 'Pilihan jenis kelamin tidak valid.',
            'date_of_birth.required' => 'Tanggal lahir wajib diisi.',
            'date_of_birth.date'     => 'Format tanggal lahir tidak valid.',
            'date_of_birth.before'   => 'Tanggal lahir harus sebelum hari ini.',
            'password.required'      => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.min'       => 'Kata sandi minimal 8 karakter.',
            'terms.accepted'     => 'Kamu harus menyetujui Syarat & Ketentuan.',
        ]);

        $user = User::create([
            'name'          => $request->nama,
            'username'      => strtolower($request->username),
            'email'         => $request->email,
            'phone'         => $request->whatsapp,
            'gender'        => $request->gender,
            'date_of_birth' => $request->date_of_birth,
            'password'      => Hash::make($request->password),
            'role'          => 'user',
        ]);

        return redirect()->route('auth.user.register')
            ->with('registered_success', 'Pendaftaran berhasil! Akun kamu telah dibuat.')
            ->with('registered_email', $user->email);
    }

    /**
     * Proses login user.
     */
    public function login(Request $request)
    {
        $request->validate([
            'login'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'login.required'    => 'Email atau Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $loginInput = trim((string) $request->login);
        $loginField = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $normalizedLogin = strtolower($loginInput);

        $candidate = User::whereRaw("LOWER({$loginField}) = ?", [$normalizedLogin])->first();
        if ($candidate && (!empty($candidate->google_id) || is_null($candidate->password))) {
            return back()->withErrors([
                'login' => 'Email atau password salah.',
            ])->withInput($request->only('login', 'form_type'));
        }

        $credentials = [
            $loginField => $candidate ? $candidate->{$loginField} : $normalizedLogin,
            'password'  => $request->password,
        ];

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();

            // Pastikan yang login adalah user biasa
            if (Auth::user()->role !== 'user') {
                Auth::logout();
                return back()->withErrors([
                    'login' => 'Akun ini bukan akun pengguna biasa.',
                ])->withInput($request->only('login', 'form_type'));
            }

            if (! Auth::user()->is_active) {
                $reason = Auth::user()->suspended_reason;
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('account.suspended')
                    ->with('suspended_reason', $reason);
            }

            return redirect()->intended(route('user.dashboard'))
                ->with('success', 'Selamat datang kembali, ' . Auth::user()->name . '!');
        }

        return back()->withErrors([
            'login' => 'Email atau password salah.',
        ])->withInput($request->only('login', 'form_type'));
    }

    /**
     * Logout user.
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing')
            ->with('success', 'Kamu berhasil keluar dari Bugar.in.');
    }
}
