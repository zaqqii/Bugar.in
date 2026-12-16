<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Lupa Kata Sandi {{ $config['page_title_suffix'] }} — Bugar.in</title>
    <meta name="description" content="Atur ulang kata sandi akun {{ $config['page_title_suffix'] }} Bugar.in melalui email terdaftar.">

    @vite(['resources/css/app.css', 'resources/css/auth-penyedia-komunitas.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="auth-host-recovery-body">

<div class="auth-host-recovery-page" x-data="forgotPasswordPage()">
    {{-- Top bar --}}
    <header class="auth-host-recovery-header">
        <a href="{{ route('landing') }}" class="auth-host-brand" aria-label="Kembali ke Bugar.in">
            <div class="auth-host-brand-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M13.49 5.48c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm-3.6 13.9l1-4.4 2.1 2v6h2v-7.5l-2.1-2 .6-3c1.3 1.5 3.3 2.5 5.5 2.5v-2c-1.9 0-3.5-1-4.3-2.4l-1-1.6c-.4-.6-1-1-1.7-1-.3 0-.5.1-.8.1l-5.2 2.2v4.7h2v-3.4l1.8-.7-1.6 8.1-4.9-1-.4 2 7 1.4z"/>
                </svg>
            </div>
            <div>
                <span class="auth-host-brand-name">Bugar.in</span>
                <span class="auth-host-brand-sub">{{ $config['header_subtitle'] }}</span>
            </div>
        </a>

        <a href="{{ route($config['login_route']) }}" class="auth-host-recovery-back">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            <span>Kembali ke Masuk</span>
        </a>
    </header>

    {{-- Main card --}}
    <main class="auth-host-recovery-main">
        <div class="auth-host-recovery-card">
            <div class="auth-host-form-badge">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
                {{ $config['badge_label'] }}
            </div>

            <h1 class="auth-host-recovery-title">Lupa Kata Sandi?</h1>
            <p class="auth-host-recovery-desc">{{ $config['forgot_desc'] }}</p>

            {{-- Success status --}}
            @if(session('status'))
                <div class="auth-host-alert-success" role="status">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    <div>
                        <p>{{ session('status') }}</p>
                        <p class="auth-host-recovery-alert-hint">Periksa folder Inbox atau Spam email kamu. Tautan berlaku selama 60 menit.</p>
                    </div>
                </div>
            @endif

            {{-- Rate limit / system error --}}
            @if(session('error'))
                <div class="auth-host-alert-error" role="alert">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <p>{{ session('error') }}</p>
                </div>
            @endif

            <form method="POST" action="{{ route($config['email_route']) }}" class="auth-host-login-form" id="form-forgot-password" @submit="handleSubmit($event)" novalidate>
                @csrf

                <div class="auth-host-login-field">
                    <label class="auth-host-label auth-host-label--clean" for="forgot-email">{{ $config['email_label'] }}</label>
                    <div class="auth-host-input-wrap">
                        <svg class="auth-host-input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                        <input
                            id="forgot-email"
                            name="email"
                            type="email"
                            x-model="email"
                            class="auth-host-input auth-host-input--login auth-host-input--pad-left"
                            :class="{ 'is-error': emailError }"
                            :aria-invalid="Boolean(emailError)"
                            aria-describedby="forgot-email-error"
                            placeholder="{{ $config['email_placeholder'] }}"
                            value="{{ old('email') }}"
                            autocomplete="email"
                            autofocus
                            @input="emailError = ''"
                            required>
                    </div>
                    <p id="forgot-email-error" class="auth-host-error-text" x-show="emailError" x-cloak x-text="emailError"></p>
                </div>

                <button
                    type="submit"
                    class="auth-host-btn-submit auth-host-btn-submit--login"
                    id="btn-kirim-reset-link"
                    :disabled="isSubmitting"
                    :class="{ 'is-disabled': isSubmitting }">
                    <span x-text="isSubmitting ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang'">Kirim Tautan Atur Ulang</span>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                    </svg>
                </button>
            </form>

            {{-- Hint for Google account --}}
            <div class="auth-host-recovery-note">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p>
                    Daftar menggunakan akun Google? Kamu bisa langsung masuk kembali lewat tombol <strong>Google</strong> di
                    <a href="{{ route($config['login_route']) }}">halaman Masuk</a>.
                </p>
            </div>
        </div>
    </main>
</div>

<script>
    function forgotPasswordPage() {
        return {
            email: @js(old('email', '')),
            emailError: @js($errors->first('email')),
            emailRequiredMsg: @js($config['email_label'] . ' wajib diisi.'),
            isSubmitting: false,

            handleSubmit(event) {
                if (this.isSubmitting) {
                    event.preventDefault();
                    return false;
                }

                const val = this.email.trim();
                if (!val) {
                    this.emailError = this.emailRequiredMsg;
                    event.preventDefault();
                    document.getElementById('forgot-email')?.focus();
                    return false;
                }

                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
                    this.emailError = 'Format email tidak valid.';
                    event.preventDefault();
                    document.getElementById('forgot-email')?.focus();
                    return false;
                }

                this.emailError = '';
                this.isSubmitting = true;
                return true;
            }
        };
    }
</script>

</body>
</html>
