<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk Console Admin — Bugar.in</title>
    <meta name="description" content="Login khusus administrator platform Bugar.in.">

    @vite(['resources/css/app.css', 'resources/css/auth-admin.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="auth-admin-body">

<div class="auth-admin-page" x-data="authAdminPage()">

    {{-- ============================================================
         LEFT PANEL — 65% Form Area (Matches User & Penyedia Komunitas)
         ============================================================ --}}
    <div class="auth-admin-left">

        {{-- Header --}}
        <header class="auth-admin-header">
            <a href="{{ route('landing') }}" class="auth-admin-brand" aria-label="Bugar.in, kembali ke portal publik">
                <div class="auth-admin-brand-icon" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M13.49 5.48c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm-3.6 13.9l1-4.4 2.1 2v6h2v-7.5l-2.1-2 .6-3c1.3 1.5 3.3 2.5 5.5 2.5v-2c-1.9 0-3.5-1-4.3-2.4l-1-1.6c-.4-.6-1-1-1.7-1-.3 0-.5.1-.8.1l-5.2 2.2v4.7h2v-3.4l1.8-.7-1.6 8.1-4.9-1-.4 2 7 1.4z"/>
                    </svg>
                </div>
                <div>
                    <span class="auth-admin-brand-name">Bugar.in</span>
                    <span class="auth-admin-brand-sub">Pusat Tata Kelola &amp; Integritas Platform</span>
                </div>
            </a>

            <a href="{{ route('landing') }}" class="auth-admin-back-pill">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <span>Portal Publik</span>
            </a>
        </header>

        {{-- Form Scroll Area --}}
        <div class="auth-admin-scroll-wrap">
            <div class="auth-admin-form-scroll">

                {{-- Badge --}}
                <div class="auth-admin-badge">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    CONSOLE ADMINISTRATOR
                </div>

                <h1 class="auth-admin-title">
                    Selamat Datang,<br>
                    <span class="auth-admin-title--accent">Masuk Console Admin!</span>
                </h1>
                <p class="auth-admin-desc">
                    Autentikasi tingkat lanjut untuk tim moderator, penegakan regulasi, dan manajemen sistem Bugar.in.
                </p>

                {{-- Success alert --}}
                @if (session('success'))
                    <div class="auth-admin-alert auth-admin-alert--success" role="status">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif

                {{-- Error alert --}}
                @if ($errors->any())
                    <div class="auth-admin-alert auth-admin-alert--error" role="alert">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <form class="auth-admin-form" method="POST" action="{{ route('admin.login.post') }}" @submit="isSubmitting = true">
                    @csrf

                    {{-- Email --}}
                    <div class="auth-admin-field">
                        <label class="auth-admin-label" for="email">Alamat email administrator platform</label>
                        <div class="auth-admin-input-wrap">
                            <svg class="auth-admin-input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                class="auth-admin-input auth-admin-input--pad-left {{ $errors->has('email') ? 'is-error' : '' }}"
                                value="{{ old('email') }}"
                                autocomplete="username"
                                placeholder="Masukkan email administrator"
                                required
                                autofocus>
                        </div>
                    </div>

                    {{-- Password --}}
                    <div class="auth-admin-field">
                        <div class="auth-admin-label-row">
                            <label class="auth-admin-label" for="password">Kata sandi / security token</label>
                            <button
                                class="auth-admin-link-btn"
                                type="button"
                                @click="showSupport = !showSupport"
                                :aria-expanded="String(showSupport)"
                                aria-controls="admin-support">
                                Lupa kredensial admin?
                            </button>
                        </div>
                        <div class="auth-admin-input-wrap">
                            <svg class="auth-admin-input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            <input
                                id="password"
                                name="password"
                                :type="showPassword ? 'text' : 'password'"
                                class="auth-admin-input auth-admin-input--pad-left auth-admin-input--pad-right {{ $errors->has('password') ? 'is-error' : '' }}"
                                autocomplete="current-password"
                                placeholder="Masukkan kata sandi"
                                required>
                            <button
                                class="auth-admin-eye-btn"
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                :aria-pressed="String(showPassword)">
                                <svg x-show="!showPassword" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg x-show="showPassword" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" style="display:none">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                        </div>
                        <p class="auth-admin-support-msg" id="admin-support" x-show="showSupport" x-cloak>
                            Hubungi pengelola sistem Bugar.in untuk verifikasi identitas dan pemulihan akses administrator.
                        </p>
                    </div>

                    {{-- Remember --}}
                    <div class="auth-admin-remember-wrap">
                        <label class="auth-admin-remember-label" for="remember">
                            <div class="auth-admin-check-wrap">
                                <input type="checkbox" id="remember" name="remember" value="1" class="auth-admin-check-input" {{ old('remember') ? 'checked' : '' }}>
                                <div class="auth-admin-check-box" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                </div>
                            </div>
                            <span>Ingat sesi perangkat kerja aman</span>
                        </label>
                    </div>

                    {{-- Submit --}}
                    <button
                        class="auth-admin-submit"
                        type="submit"
                        :disabled="isSubmitting"
                        :class="{ 'is-disabled': isSubmitting }">
                        <span x-text="isSubmitting ? 'Memverifikasi Akses...' : 'Masuk Console Admin'">Masuk Console Admin</span>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                        </svg>
                    </button>

                    {{-- Switch / Security Note --}}
                    <p class="auth-admin-footer-note">
                        Akses terbatas untuk staf &amp; tim operasional Bugar.in.
                        <a href="{{ route('auth.selection') }}">Pilih peran lain</a>
                    </p>
                </form>

            </div>
        </div>
    </div>

    {{-- ============================================================
         RIGHT PANEL — 35% Blue Gradient Promo Panel
         Matches User & Penyedia Komunitas Auth
         ============================================================ --}}
    <aside class="auth-admin-right" aria-label="Informasi platform">
        <div class="auth-admin-right__overlay"></div>
        <div class="auth-admin-right__content">

            <div class="auth-promo-badge">
                <span class="auth-promo-badge-dot"></span>
                Sentinel Cluster Online • Health 99.98%
            </div>
            <div class="auth-promo-location">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                Lead Platform Integrity &amp; Safety System
            </div>

            <p class="auth-promo-hashtag">#TATAKELOLABUGARIN</p>
            <h2 class="auth-promo-heading">
                Menjaga ekosistem<br>
                olahraga nasional<br>
                aman &amp; inklusif.
            </h2>

            <div class="auth-stats-grid">
                <div class="auth-stat">
                    <div class="auth-stat-icon auth-stat-icon--blue">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="auth-stat-num">99.98%</div>
                        <div class="auth-stat-label">PLATFORM UPTIME SLA</div>
                    </div>
                </div>
                <div class="auth-stat">
                    <div class="auth-stat-icon auth-stat-icon--teal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="auth-stat-num">&lt; 15 mnt</div>
                        <div class="auth-stat-label">RESPONS LAPORAN</div>
                    </div>
                </div>
            </div>

            <div class="auth-testimonial">
                <div class="auth-testimonial-header">
                    <div class="auth-testimonial-avatar">AP</div>
                    <div>
                        <div class="auth-testimonial-name">Arya Pratama</div>
                        <div class="auth-testimonial-role">Lead Platform Integrity Officer • Bugar.in</div>
                    </div>
                </div>
                <blockquote class="auth-testimonial-quote">
                    "Setiap tindakan penegakan regulasi dan moderasi komunitas terekam permanen dalam log audit terenkripsi demi transparansi tata kelola yang bertanggung jawab."
                </blockquote>
                <div class="auth-testimonial-footer">
                    <div class="auth-testimonial-badge">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                        Otoritas Super Admin Terverifikasi
                    </div>
                    <span class="auth-testimonial-meta">Audit Forensik Aktif</span>
                </div>
            </div>

        </div>
    </aside>

</div>

<script>
    function authAdminPage() {
        return {
            showPassword: false,
            showSupport: false,
            isSubmitting: false,
        };
    }
</script>

</body>
</html>
