<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Buat Kata Sandi Baru {{ $config['page_title_suffix'] }} — Bugar.in</title>
    <meta name="description" content="Buat kata sandi baru untuk akun {{ $config['page_title_suffix'] }} Bugar.in.">

    @vite(['resources/css/app.css', 'resources/css/auth-penyedia-komunitas.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="auth-host-recovery-body">

<div class="auth-host-recovery-page" x-data="resetPasswordPage()">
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
            <div class="auth-host-form-badge auth-host-form-badge--login">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
                ATUR ULANG KATA SANDI
            </div>

            <h1 class="auth-host-recovery-title">Buat Kata Sandi Baru</h1>
            <p class="auth-host-recovery-desc">{{ $config['reset_desc'] }}</p>

            {{-- Token / system error alert --}}
            @if($errors->has('token') || session('error'))
                <div class="auth-host-alert-error" role="alert">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <div>
                        <p>{{ $errors->first('token') ?: session('error') }}</p>
                        @if($errors->has('token'))
                            <p class="auth-host-recovery-alert-hint">
                                <a href="{{ route($config['request_route']) }}" class="auth-host-recovery-inline-link">Minta tautan atur ulang baru &rarr;</a>
                            </p>
                        @endif
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route($config['update_route']) }}" class="auth-host-login-form" id="form-reset-password" @submit="handleSubmit($event)" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                {{-- Email --}}
                <div class="auth-host-login-field">
                    <label class="auth-host-label auth-host-label--clean" for="reset-email">{{ $config['email_label'] }}</label>
                    <div class="auth-host-input-wrap">
                        <svg class="auth-host-input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                        <input
                            id="reset-email"
                            name="email"
                            type="email"
                            x-model="email"
                            class="auth-host-input auth-host-input--login auth-host-input--pad-left"
                            :class="{ 'is-error': errors.email }"
                            placeholder="{{ $config['email_placeholder'] }}"
                            value="{{ old('email', $email) }}"
                            autocomplete="email"
                            @input="errors.email = ''"
                            required>
                    </div>
                    <p class="auth-host-error-text" x-show="errors.email" x-cloak x-text="errors.email"></p>
                </div>

                {{-- Kata Sandi Baru --}}
                <div class="auth-host-login-field">
                    <label class="auth-host-label auth-host-label--clean" for="reset-password">Kata Sandi Baru</label>
                    <div class="auth-host-input-wrap">
                        <svg class="auth-host-input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        <input
                            id="reset-password"
                            name="password"
                            x-model="password"
                            :type="showPassword ? 'text' : 'password'"
                            class="auth-host-input auth-host-input--login auth-host-input--pad-left auth-host-input--pad-right"
                            :class="{ 'is-error': errors.password }"
                            placeholder="Minimal 8 karakter"
                            autocomplete="new-password"
                            @input="errors.password = ''"
                            required>
                        <button type="button" class="auth-host-eye-btn" @click="showPassword = !showPassword" aria-label="Tampilkan atau sembunyikan kata sandi baru">
                            <svg x-show="!showPassword" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                            <svg x-show="showPassword" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="display:none">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                            </svg>
                        </button>
                    </div>
                    <p class="auth-host-error-text" x-show="errors.password" x-cloak x-text="errors.password"></p>
                </div>

                {{-- Konfirmasi Kata Sandi Baru --}}
                <div class="auth-host-login-field">
                    <label class="auth-host-label auth-host-label--clean" for="reset-password-confirmation">Konfirmasi Kata Sandi Baru</label>
                    <div class="auth-host-input-wrap">
                        <svg class="auth-host-input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        <input
                            id="reset-password-confirmation"
                            name="password_confirmation"
                            x-model="passwordConfirmation"
                            :type="showPasswordConfirm ? 'text' : 'password'"
                            class="auth-host-input auth-host-input--login auth-host-input--pad-left auth-host-input--pad-right"
                            :class="{ 'is-error': errors.password_confirmation }"
                            placeholder="Ulangi kata sandi baru"
                            autocomplete="new-password"
                            @input="errors.password_confirmation = ''"
                            required>
                        <button type="button" class="auth-host-eye-btn" @click="showPasswordConfirm = !showPasswordConfirm" aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi">
                            <svg x-show="!showPasswordConfirm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                            <svg x-show="showPasswordConfirm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="display:none">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                            </svg>
                        </button>
                    </div>
                    <p class="auth-host-error-text" x-show="errors.password_confirmation" x-cloak x-text="errors.password_confirmation"></p>
                </div>

                <button
                    type="submit"
                    class="auth-host-btn-submit auth-host-btn-submit--login"
                    id="btn-simpan-sandi-baru"
                    :disabled="isSubmitting"
                    :class="{ 'is-disabled': isSubmitting }">
                    <span x-text="isSubmitting ? 'Menyimpan Kata Sandi...' : 'Simpan Kata Sandi Baru'">Simpan Kata Sandi Baru</span>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                    </svg>
                </button>
            </form>
        </div>
    </main>
</div>

@php
    $passErr = $errors->first('password');
    $isConfirmErr = $passErr !== '' && stripos($passErr, 'konfirmasi') !== false;
@endphp

<script>
    function resetPasswordPage() {
        return {
            email: @js(old('email', $email)),
            emailRequiredMsg: @js($config['email_label'] . ' wajib diisi.'),
            password: '',
            passwordConfirmation: '',
            showPassword: false,
            showPasswordConfirm: false,
            isSubmitting: false,
            errors: {
                email: @js($errors->first('email')),
                password: @js($isConfirmErr ? '' : $passErr),
                password_confirmation: @js($isConfirmErr ? $passErr : ''),
            },

            handleSubmit(event) {
                if (this.isSubmitting) {
                    event.preventDefault();
                    return false;
                }

                const emailVal = this.email.trim();
                this.errors.email = !emailVal
                    ? this.emailRequiredMsg
                    : (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal) ? 'Format email tidak valid.' : '');
                this.errors.password = !this.password
                    ? 'Kata sandi baru wajib diisi.'
                    : (this.password.length < 8 ? 'Kata sandi baru minimal 8 karakter.' : '');
                this.errors.password_confirmation = !this.passwordConfirmation
                    ? 'Konfirmasi kata sandi baru wajib diisi.'
                    : (this.password && this.passwordConfirmation !== this.password ? 'Konfirmasi kata sandi baru tidak cocok.' : '');

                if (this.errors.email || this.errors.password || this.errors.password_confirmation) {
                    event.preventDefault();
                    const targetId = this.errors.email
                        ? 'reset-email'
                        : (this.errors.password ? 'reset-password' : 'reset-password-confirmation');
                    document.getElementById(targetId)?.focus();
                    return false;
                }

                this.isSubmitting = true;
                return true;
            }
        };
    }
</script>

</body>
</html>
