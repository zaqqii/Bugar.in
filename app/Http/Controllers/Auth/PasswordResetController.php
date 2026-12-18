<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    private const AUDIENCES = [
        'user' => [
            'role'             => 'user',
            'dashboard_route'  => 'user.dashboard',
            'login_route'      => 'auth.user.login',
            'request_route'    => 'auth.user.password.request',
            'email_route'      => 'auth.user.password.email',
            'update_route'     => 'auth.user.password.update',
            'page_title_suffix'=> 'Pengguna',
            'header_subtitle'  => 'Platform Komunitas & Event Olahraga',
            'badge_label'      => 'PEMULIHAN AKUN PENGGUNA',
            'email_label'      => 'Alamat Email',
            'email_placeholder'=> 'nama@email.com',
            'forgot_desc'      => 'Masukkan email akun Bugar.in kamu. Kami akan mengirimkan tautan untuk membuat kata sandi baru.',
            'reset_desc'       => 'Masukkan kata sandi baru minimal 8 karakter untuk mengamankan kembali akun Bugar.in kamu.',
            'generic_status'   => 'Jika email tersebut terdaftar sebagai akun aktif, tautan atur ulang kata sandi telah dikirim ke email kamu.',
            'login_input_key'  => 'login',
        ],
        'penyedia-komunitas' => [
            'role'             => 'community_owner',
            'dashboard_route'  => 'penyedia-komunitas.dashboard',
            'login_route'      => 'auth.penyedia-komunitas.login',
            'request_route'    => 'auth.penyedia-komunitas.password.request',
            'email_route'      => 'auth.penyedia-komunitas.password.email',
            'update_route'     => 'auth.penyedia-komunitas.password.update',
            'page_title_suffix'=> 'Penyedia Komunitas',
            'header_subtitle'  => 'Portal Pengelola Komunitas',
            'badge_label'      => 'PEMULIHAN AKUN KOMUNITAS',
            'email_label'      => 'Email Penyelenggara / Host',
            'email_placeholder'=> 'host@namakomunitas.com',
            'forgot_desc'      => 'Masukkan email resmi akun penyelenggara / host komunitas kamu. Kami akan mengirimkan tautan untuk membuat kata sandi baru.',
            'reset_desc'       => 'Masukkan kata sandi baru minimal 8 karakter untuk mengamankan kembali portal Penyedia Komunitas kamu.',
            'generic_status'   => 'Jika email tersebut terdaftar sebagai akun Penyedia Komunitas aktif, tautan atur ulang kata sandi telah dikirim ke email kamu.',
            'login_input_key'  => 'email',
        ],
    ];

    /**
     * Tampilkan halaman permintaan tautan lupa kata sandi.
     */
    public function showLinkRequestForm(Request $request): View|RedirectResponse
    {
        $audience = $this->resolveAudience($request);
        $config = self::AUDIENCES[$audience];

        if (Auth::check() && Auth::user()->role === $config['role']) {
            return redirect()->route($config['dashboard_route']);
        }

        return view('auth.passwords.forgot', [
            'audience' => $audience,
            'config'   => $config,
        ]);
    }

    /**
     * Kirim tautan reset kata sandi via email (anti account enumeration).
     */
    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $audience = $this->resolveAudience($request);
        $config = self::AUDIENCES[$audience];

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => $config['email_label'] . ' wajib diisi.',
            'email.email'    => 'Format email tidak valid.',
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('role', $config['role'])
            ->where('is_active', true)
            ->whereNull('google_id')
            ->first();

        if ($user) {
            $broker = Password::broker();
            $repository = $broker->getRepository();

            if (! $repository->recentlyCreatedToken($user)) {
                $token = $broker->createToken($user);

                try {
                    $user->notify(new ResetPasswordNotification($token, $audience));
                } catch (\Throwable $e) {
                    report($e);
                    $repository->delete($user);

                    return back()
                        ->withInput($request->only('email'))
                        ->with('error', 'Gagal mengirim email atur ulang kata sandi. Silakan coba lagi beberapa saat.');
                }
            }
        }

        return back()->with('status', $config['generic_status']);
    }

    /**
     * Tampilkan formulir buat kata sandi baru dari tautan email.
     */
    public function showResetForm(Request $request, string $token): View|RedirectResponse
    {
        $audience = $this->resolveAudience($request);
        $config = self::AUDIENCES[$audience];

        if (Auth::check() && Auth::user()->role === $config['role']) {
            return redirect()->route($config['dashboard_route']);
        }

        return view('auth.passwords.reset', [
            'audience' => $audience,
            'config'   => $config,
            'token'    => $token,
            'email'    => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Proses simpan kata sandi baru.
     */
    public function reset(Request $request): RedirectResponse
    {
        $audience = $this->resolveAudience($request);
        $config = self::AUDIENCES[$audience];

        $validated = $request->validate([
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [
            'token.required'     => 'Token atur ulang kata sandi tidak valid.',
            'email.required'     => $config['email_label'] . ' wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'password.required'  => 'Kata sandi baru wajib diisi.',
            'password.min'       => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('role', $config['role'])
            ->where('is_active', true)
            ->whereNull('google_id')
            ->first();

        if (! $user || ! empty($user->google_id)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['token' => 'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.']);
        }

        $status = Password::broker()->reset(
            [
                'email'                 => $user->email,
                'password'              => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $validated['token'],
            ],
            function (User $resetUser, string $password): void {
                $resetUser->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));

                $resetUser->save();

                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $resetUser->id)->delete();
                }

                event(new PasswordReset($resetUser));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['token' => 'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.']);
        }

        return redirect()
            ->route($config['login_route'])
            ->with('success', 'Kata sandi berhasil diperbarui! Silakan masuk menggunakan kata sandi baru kamu.')
            ->withInput([
                $config['login_input_key'] => $user->email,
                'form_type'                => 'login',
            ]);
    }

    private function resolveAudience(Request $request): string
    {
        $audience = (string) ($request->route()?->defaults['audience'] ?? 'user');
        abort_unless(isset(self::AUDIENCES[$audience]), 404);

        return $audience;
    }
}
