@extends('layouts.user')

@section('title', ($community->name ?? 'Detail Komunitas') . ' — Bugar.in')

@section('content')
@php
    $commCategory = strtolower($community->sport_category ?? 'default');
    // Fallback cover per sport_category (design.md 4.3)
    $categoryGradients = [
        'futsal'     => 'from-blue-900 to-blue-600',
        'basket'     => 'from-orange-800 to-orange-600',
        'basketball' => 'from-orange-800 to-orange-600',
        'badminton'  => 'from-emerald-800 to-emerald-500',
        'lari'       => 'from-violet-900 to-violet-600',
        'running'    => 'from-violet-900 to-violet-600',
        'renang'     => 'from-sky-900 to-sky-500',
        'swimming'   => 'from-sky-900 to-sky-500',
        'yoga'       => 'from-fuchsia-900 to-fuchsia-500',
        'default'    => 'from-blue-800 to-cyan-600',
    ];
    $fallbackGradient = $categoryGradients[$commCategory] ?? $categoryGradients['default'];

    $coverUrl = null;
    if (!empty($community->cover_image)) {
        $coverUrl = \Illuminate\Support\Str::startsWith($community->cover_image, ['http://', 'https://'])
            ? $community->cover_image
            : (file_exists(public_path('media/' . $community->cover_image))
                ? asset('media/' . $community->cover_image)
                : \Illuminate\Support\Facades\Storage::url($community->cover_image));
    }

    $logoUrl = null;
    if (!empty($community->logo)) {
        $logoUrl = \Illuminate\Support\Str::startsWith($community->logo, ['http://', 'https://'])
            ? $community->logo
            : (file_exists(public_path('media/' . $community->logo))
                ? asset('media/' . $community->logo)
                : \Illuminate\Support\Facades\Storage::url($community->logo));
    }

    $owner = $community->owner ?? null;
    $ownerInitials = collect(explode(' ', $owner?->name ?? 'Koordinator Komunitas'))
        ->map(fn($w) => strtoupper(substr($w, 0, 1)))
        ->take(2)->implode('');

    $commInitials = collect(explode(' ', $community->name ?? 'Komunitas'))
        ->map(fn($w) => strtoupper(substr($w, 0, 1)))
        ->take(3)->implode('');

    $isPublic = $community->is_public ?? true;
    $isMemberUser = $isMember ?? false;
    $isInactiveCommunity = $isInactive ?? false;
    $isBlockedUser = $isBlocked ?? false;
    $isVerified = ($community->verification_status ?? null) === 'verified';
    $isFollowerUser = $isFollower ?? false;
@endphp

<div x-data="{
    activeTab: 'tentang',
    copiedShare: false,
    scheduleModalOpen: false,
    modalSchedule: null,
    memberModalOpen: false,
    selectedMember: null,
    memberProfiles: @js($memberProfiles ?? []),
    openMemberModal(userId) {
        const info = this.memberProfiles[userId];
        if (!info) return;
        this.selectedMember = info;
        this.memberModalOpen = true;
    },
    openScheduleModal(data) {
        this.modalSchedule = data;
        this.scheduleModalOpen = true;
        if (data.availabilityUrl) {
            fetch(data.availabilityUrl)
                .then(res => res.json())
                .then(res => {
                    if (this.modalSchedule && this.modalSchedule.id === data.id) {
                        this.modalSchedule.registeredCount = res.registered_count;
                        this.modalSchedule.remaining = res.remaining;
                        this.modalSchedule.capacity = res.capacity;
                        this.modalSchedule.isFull = res.is_full;
                    }
                })
                .catch(() => {});
        }
    },
    shareCommunity() {
        if (navigator.share) {
            navigator.share({
                title: '{{ addslashes($community->name ?? 'Komunitas Bugar.in') }}',
                text: 'Ayo gabung dan berolahraga bersama di {{ addslashes($community->name ?? 'Bugar.in') }}!',
                url: window.location.href,
            }).catch(() => {});
        } else {
            navigator.clipboard.writeText(window.location.href);
            this.copiedShare = true;
            setTimeout(() => { this.copiedShare = false; }, 2500);
        }
    }
}" class="max-w-7xl mx-auto space-y-6">

    {{-- Banner Jika User Terkena Sanksi No-Show join_blocked_until --}}
    @if(auth()->check() && auth()->user()->isJoinBlocked())
        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-3 shadow-xs">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
            <div>
                <strong class="font-bold text-sm block mb-0.5">Pendaftaran Kegiatan Dibatasi Sementara</strong>
                Akun Anda sedang dibatasi dari mendaftar kegiatan atau bergabung komunitas hingga <strong>{{ auth()->user()->join_blocked_until->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y, H:i') }} WIB</strong> karena akumulasi ketidakhadiran (no-show).
            </div>
        </div>
    @endif

    {{-- Banner Jika Komunitas Nonaktif --}}
    @if($isInactiveCommunity)
        <div class="p-4 rounded-2xl bg-slate-100 border border-slate-200 text-slate-700 text-xs flex items-start gap-3 shadow-xs">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-slate-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25v13.5m-7.5-13.5v13.5" /></svg>
            <div>
                <strong class="font-bold text-sm block mb-0.5">Komunitas Nonaktif</strong>
                {{ $community->name }} sedang tidak aktif, sehingga belum menerima anggota baru. Kamu tetap bisa melihat profilnya.
            </div>
        </div>
    @endif

    {{-- Banner Jika User Diblokir di Komunitas Ini --}}
    @if(auth()->check() && $community->isUserBlockedOrBanned(auth()->user()))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 text-xs flex items-start gap-3 shadow-xs">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" /></svg>
            <div>
                <strong class="font-bold text-sm block mb-0.5">Akses Komunitas Dibatasi</strong>
                Anda telah diblokir dari komunitas ini dan tidak dapat mendaftar ke kegiatan atau bergabung dengan {{ $community->name }}.
            </div>
        </div>
    @endif

    {{-- Flash Status Message --}}
    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold shadow-xs">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold shadow-xs">
            {{ session('error') }}
        </div>
    @endif
    @if(session('info'))
        <div class="p-4 rounded-2xl bg-blue-50 border border-blue-200 text-blue-800 text-xs font-semibold shadow-xs">
            {{ session('info') }}
        </div>
    @endif

    {{-- Breadcrumb Navigasi Atas --}}
    <div class="flex flex-wrap items-center justify-between gap-3 text-xs sm:text-sm">
        <a href="{{ route('user.dashboard') }}"
           class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl bg-white border border-slate-200/90 text-slate-700 hover:text-blue-600 hover:border-blue-300 transition-all font-semibold shadow-2xs group active:scale-95">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400 group-hover:text-blue-600 group-hover:-translate-x-0.5 transition-all" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke Dashboard</span>
        </a>

        <nav class="flex items-center gap-2 text-slate-500 text-xs" aria-label="Breadcrumb">
            <a href="{{ route('user.dashboard') }}" class="hover:text-blue-600 transition-colors">Dashboard</a>
            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
            </svg>
            <span class="text-slate-400">Komunitas</span>
            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
            </svg>
            <span class="font-bold text-slate-900 truncate max-w-[200px]">{{ $community->name ?? 'Detail Komunitas' }}</span>
        </nav>
    </div>

    {{-- ==============================================================
         1. HERO SECTION & HEADER CARD
         ============================================================== --}}
    <div class="rounded-3xl overflow-hidden bg-white border border-slate-200/80 shadow-xs relative">
        
        {{-- Banner Cover Image --}}
        <div class="relative h-52 sm:h-72 lg:h-80 bg-gradient-to-r {{ $fallbackGradient }} overflow-hidden">
            @if($coverUrl)
                <img src="{{ $coverUrl }}"
                     alt="{{ $community->name ?? 'Cover Komunitas' }}"
                     class="w-full h-full object-cover"
                     onerror="this.style.display='none'">
            @endif

            {{-- Subtle Ambient Decorative Waves if no image / overlay --}}
            <div class="absolute inset-0 bg-gradient-to-t from-slate-950/70 via-slate-950/20 to-transparent pointer-events-none"></div>
        </div>

        {{-- Header Info Container (Overlapping Banner) --}}
        <div class="px-5 sm:px-8 pb-6 pt-3 relative">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-6">

                {{-- Left: Logo + Nama + Meta Info --}}
                <div class="flex flex-col sm:flex-row items-start sm:items-end gap-5">
                    
                    {{-- Logo Avatar (Square Rounded-2xl dengan Border Putih) --}}
                    <div class="relative -mt-16 sm:-mt-20 flex-shrink-0">
                        <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl border-4 border-white shadow-md bg-white overflow-hidden flex items-center justify-center p-1 relative">
                            @if($logoUrl)
                                <img src="{{ $logoUrl }}"
                                     alt="{{ $community->name ?? 'Logo' }}"
                                     class="w-full h-full object-cover rounded-xl"
                                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            @endif
                            <div class="w-full h-full rounded-xl bg-gradient-to-br {{$fallbackGradient}} text-white font-extrabold text-2xl flex items-center justify-center tracking-tight {{ $logoUrl ? 'hidden' : 'flex' }}">
                                {{$commInitials}}
                            </div>
                        </div>
                    </div>

                    {{-- Community Details --}}
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight leading-tight">
                                {{ $community->name ?? 'Jakarta Sunday Runners' }}
                            </h1>
                            
                            {{-- Sport Category Pill --}}
                            <span class="px-3 py-0.5 rounded-full text-xs font-bold bg-blue-50 text-blue-600 border border-blue-200">
                                {{ ucfirst($community->sport_category ?? 'Lari') }}
                            </span>

                            @if($isVerified)
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200/80 shadow-2xs">
                                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                    </svg>
                                    Terverifikasi
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-500 text-xs font-bold border border-slate-200">
                                    Belum Terverifikasi
                                </span>
                            @endif
                        </div>

                        {{-- Subline: Kategori, Kota/Provinsi, Tanggal Berdiri --}}
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 font-medium">
                            <span class="inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                                <span>{{ ucfirst($community->sport_category ?? 'Olahraga') }}</span>
                            </span>

                            @if($community->city || $community->province)
                                <span class="inline-flex items-center gap-1.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-cyan-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <span>{{ $community->city ?? 'Jakarta' }}{{ $community->province ? ', ' . $community->province : '' }}</span>
                                </span>
                            @endif

                            <span class="inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <span>Bergabung sejak {{ $community->created_at ? $community->created_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y') : '-' }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Right: Action Buttons Group (Primary: Gabung Komunitas | Secondary: Ikuti | Kontak/Sosmed) --}}
                <div class="flex flex-col items-start lg:items-end gap-2">
                    <div class="flex flex-wrap items-center gap-3">
                        {{-- 1. Primary CTA: Gabung Komunitas (Cek Status aktif, blokir, member, is_public) --}}
                        @if($isInactiveCommunity)
                            <button type="button"
                                    disabled
                                    class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-slate-100 text-slate-400 border border-slate-200 text-sm font-bold shadow-2xs cursor-not-allowed"
                                    title="Komunitas sedang nonaktif">
                                <span>Komunitas Nonaktif</span>
                            </button>
                        @elseif($isBlockedUser)
                            <button type="button"
                                    disabled
                                    class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-slate-100 text-slate-400 border border-slate-200 text-sm font-bold shadow-2xs cursor-not-allowed"
                                    title="Akses bergabung dibatasi">
                                <span>Bergabung Dibatasi</span>
                            </button>
                        @elseif($isMemberUser)
                            <div class="inline-flex items-center gap-2">
                                <span class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-sm font-bold shadow-2xs">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-emerald-600 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                    </svg>
                                    <span>Anggota Aktif</span>
                                </span>
                                <form method="POST" action="{{ route('user.communities.leave', $community->id ?? 1) }}" class="m-0" onsubmit="return confirm('Apakah kamu yakin ingin keluar dari komunitas ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            title="Keluar dari komunitas"
                                            class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white text-rose-600 border border-rose-200 text-xs font-bold hover:bg-rose-50 hover:border-rose-300 transition-all cursor-pointer active:scale-95">
                                        <span>Keluar</span>
                                    </button>
                                </form>
                            </div>
                        @elseif($isPublic)
                            <form method="POST" action="{{ route('user.communities.join', $community->id ?? 1) }}" class="m-0">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white text-sm font-bold shadow-sm shadow-blue-600/20 transition-all duration-200 cursor-pointer active:scale-95">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                                    </svg>
                                    <span>Gabung Komunitas</span>
                                </button>
                            </form>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 text-slate-500 text-xs sm:text-sm font-bold border border-slate-200">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <span>Komunitas Privat</span>
                            </span>
                        @endif

                        {{-- 2. Secondary Action: Tombol Ikuti / Mengikuti (lebih kecil, ikon heart, terpisah jelas dari Gabung) --}}
                        @if($isFollowerUser)
                            <form method="POST" action="{{ route('user.communities.unfollow', $community->id ?? 1) }}" class="m-0">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        title="Berhenti mengikuti pembaruan komunitas"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-slate-100 hover:text-slate-700 hover:border-slate-300 transition-all cursor-pointer active:scale-95">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-blue-600 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M3.172 5.172a4 4 0 015.656 0L10 6.343l1.172-1.171a4 4 0 115.656 5.656L10 17.657l-6.828-6.829a4 4 0 010-5.656z" clip-rule="evenodd" />
                                    </svg>
                                    <span>Mengikuti</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('user.communities.follow', $community->id ?? 1) }}" class="m-0">
                                @csrf
                                <button type="submit"
                                        title="Ikuti pembaruan komunitas tanpa langsung menjadi anggota"
                                        class="group inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-blue-600 hover:border-blue-300 hover:bg-blue-50/40 text-xs font-semibold transition-all cursor-pointer active:scale-95">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-slate-400 group-hover:text-blue-500 shrink-0 transition-colors" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
                                    </svg>
                                    <span>Ikuti</span>
                                </button>
                            </form>
                        @endif

                        {{-- 3. Deretan Ikon Sosial Media & Kontak --}}
                        <div class="flex items-center gap-1.5 sm:border-l sm:border-slate-200 sm:pl-3">
                        
                        {{-- Instagram --}}
                        @if($community->instagram)
                            <a href="https://instagram.com/{{ ltrim($community->instagram, '@') }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="Instagram {{ $community->instagram }}"
                               class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-pink-50 text-slate-600 hover:text-pink-600 border border-slate-200/80 hover:border-pink-200 flex items-center justify-center transition-all shadow-2xs">
                                <svg class="w-4 h-4 fill-currentColor" viewBox="0 0 24 24">
                                    <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                                </svg>
                            </a>
                        @endif

                        {{-- Website --}}
                        @if($community->website)
                            <a href="{{ \Illuminate\Support\Str::startsWith($community->website, ['http://', 'https://']) ? $community->website : 'https://' . $community->website }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="Website Resmi"
                               class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-blue-50 text-slate-600 hover:text-blue-600 border border-slate-200/80 hover:border-blue-200 flex items-center justify-center transition-all shadow-2xs">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                                </svg>
                            </a>
                        @endif

                        {{-- Email Kontak --}}
                        @if($community->contact_email)
                            <a href="mailto:{{ $community->contact_email }}"
                               title="Email: {{ $community->contact_email }}"
                               class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-cyan-50 text-slate-600 hover:text-cyan-600 border border-slate-200/80 hover:border-cyan-200 flex items-center justify-center transition-all shadow-2xs">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </a>
                        @endif

                        {{-- WhatsApp / Telepon --}}
                        @if($community->contact_phone)
                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $community->contact_phone) }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="WhatsApp: {{ $community->contact_phone }}"
                               class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-emerald-50 text-slate-600 hover:text-emerald-600 border border-slate-200/80 hover:border-emerald-200 flex items-center justify-center transition-all shadow-2xs">
                                <svg class="w-4 h-4 fill-currentColor" viewBox="0 0 24 24">
                                    <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86s.275.072.376-.043c.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.045.072.045.419-.1.824zm-3.423-14.416c-6.627 0-12 5.373-12 12 0 2.158.572 4.183 1.571 5.932l-1.667 6.096 6.275-1.646c1.704.931 3.652 1.458 5.72 1.458 6.627 0 12-5.373 12-12s-5.373-12-12-12z"/>
                                </svg>
                            </a>
                        @endif

                        {{-- Tombol Bagikan Komunitas --}}
                        <button type="button"
                                @click="shareCommunity()"
                                title="Bagikan Komunitas"
                                class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-blue-50 text-slate-600 hover:text-blue-600 border border-slate-200/80 hover:border-blue-200 flex items-center justify-center transition-all shadow-2xs cursor-pointer relative">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
                            </svg>
                            
                            {{-- Tooltip feedback tersalin --}}
                            <span x-show="copiedShare"
                                  x-transition
                                  class="absolute -top-8 right-0 bg-slate-900 text-white text-[10px] font-bold px-2 py-0.5 rounded shadow-md whitespace-nowrap">
                                Link Tersalin! ✓
                            </span>
                        </button>

                        {{-- Tombol Laporkan Komunitas (AD-05) --}}
                        @if(auth()->check() && auth()->id() !== ($community->owner_id ?? 0))
                            <a href="{{ route('user.reports.community.create', $community->slug ?? $community->id) }}"
                               title="Laporkan Komunitas Ini"
                               class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-rose-50 text-slate-400 hover:text-rose-600 border border-slate-200/80 hover:border-rose-200 flex items-center justify-center transition-all shadow-2xs">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9" />
                                </svg>
                            </a>
                        @endif
                    </div>

                    @if(!$isInactiveCommunity && !$isBlockedUser && !$isMemberUser && $isPublic)
                        <p class="text-[11px] text-slate-500 leading-snug lg:text-right">
                            <span class="font-semibold text-slate-700">Gabung</span> untuk menjadi anggota resmi, atau <span class="font-semibold text-slate-700">Ikuti</span> untuk memantau pembaruan komunitas.
                        </p>
                    @endif
                </div>

                </div>

            </div>

            {{-- Stat Row: angka dihitung di controller (withCount), bukan di Blade --}}
            @php
                $statItems = [
                    ['label' => 'Anggota Aktif',       'value' => $community->members_count ?? 0,            'tone' => 'blue', 'check' => false,
                     'icon'  => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                    ['label' => 'Pengikut',            'value' => $community->followers_count ?? 0,          'tone' => 'blue', 'check' => false,
                     'icon'  => 'M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z'],
                    ['label' => 'Event Dibuat',        'value' => $community->events_created_count ?? 0,     'tone' => 'blue', 'check' => false,
                     'icon'  => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    ['label' => 'Event Dilaksanakan',  'value' => $community->events_executed_count ?? 0,    'tone' => 'cyan', 'check' => true,
                     'icon'  => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    ['label' => 'Jadwal Dibuat',       'value' => $community->schedules_created_count ?? 0,  'tone' => 'blue', 'check' => false,
                     'icon'  => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['label' => 'Jadwal Dilaksanakan', 'value' => $community->schedules_executed_count ?? 0, 'tone' => 'cyan', 'check' => true,
                     'icon'  => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ];
            @endphp
            <div class="mt-6 pt-5 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-x-4 gap-y-4">
                @foreach($statItems as $stat)
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="relative w-10 h-10 rounded-xl {{ $stat['tone'] === 'cyan' ? 'bg-cyan-50 text-cyan-600' : 'bg-blue-50 text-blue-600' }} flex items-center justify-center flex-shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $stat['icon'] }}" />
                            </svg>
                            @if($stat['check'])
                                <span class="absolute -bottom-1 -right-1 w-4 h-4 rounded-full bg-cyan-500 text-white ring-2 ring-white flex items-center justify-center" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                </span>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <div class="text-lg sm:text-xl font-extrabold text-slate-900 leading-tight">{{ number_format($stat['value']) }}</div>
                            <div class="text-[11px] sm:text-xs text-slate-400 font-medium leading-tight">{{ $stat['label'] }}</div>
                        </div>
                    </div>
                @endforeach
            </div>

        </div>

    </div>

    {{-- ==============================================================
         2. NAVIGATION TABS (Alpine.js State)
         ============================================================== --}}
    <div class="flex items-center gap-1.5 sm:gap-2 overflow-x-auto pb-1 scrollbar-none">
        
        {{-- Tab 1: Tentang Komunitas (Default Active) --}}
        <button type="button"
                @click="activeTab = 'tentang'"
                :class="activeTab === 'tentang'
                    ? 'bg-blue-600 text-white font-bold shadow-xs'
                    : 'bg-white text-slate-600 hover:text-blue-600 hover:bg-blue-50/50 border border-slate-200/80 font-semibold'"
                class="px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-sm transition-all duration-150 cursor-pointer whitespace-nowrap shrink-0 active:scale-95">
            Tentang
        </button>

        {{-- Tab 2: Event --}}
        <button type="button"
                @click="activeTab = 'event'"
                :class="activeTab === 'event'
                    ? 'bg-blue-600 text-white font-bold shadow-xs'
                    : 'bg-white text-slate-600 hover:text-blue-600 hover:bg-blue-50/50 border border-slate-200/80 font-semibold'"
                class="px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-sm transition-all duration-150 cursor-pointer whitespace-nowrap shrink-0 active:scale-95">
            Event &amp; Kegiatan
        </button>

        {{-- Tab 3: Anggota --}}
        <button type="button"
                @click="activeTab = 'anggota'"
                :class="activeTab === 'anggota'
                    ? 'bg-blue-600 text-white font-bold shadow-xs'
                    : 'bg-white text-slate-600 hover:text-blue-600 hover:bg-blue-50/50 border border-slate-200/80 font-semibold'"
                class="px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-sm transition-all duration-150 cursor-pointer whitespace-nowrap shrink-0 active:scale-95">
            Anggota
        </button>

    </div>

    {{-- ==============================================================
         3. 2-COLUMN MAIN CONTENT LAYOUT
         ============================================================== --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        
        {{-- ==========================================================
             KOLOM KIRI (8 COLS): Konten Utama Berdasarkan Tab Aktif
             ========================================================== --}}
        <div class="lg:col-span-8 space-y-6">

            {{-- ------------------------------------------------------
                 TAB 1: TENTANG KOMUNITAS (Default Active)
                 ------------------------------------------------------ --}}
            <div x-show="activeTab === 'tentang'"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="space-y-6">
                
                {{-- Card Deskripsi Komunitas --}}
                <div class="rounded-3xl bg-white border border-slate-200/80 p-6 sm:p-8 shadow-xs">
                    <div class="flex items-center gap-2.5 mb-4">
                        <span class="w-1.5 h-6 rounded-full bg-blue-600"></span>
                        <h3 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                            Tentang Komunitas
                        </h3>
                    </div>

                    <div class="text-xs sm:text-sm text-slate-600 leading-relaxed font-normal space-y-3">
                        @if($community->description)
                            <p class="whitespace-pre-line">{{ $community->description }}</p>
                        @else
                            <p class="text-slate-500">Komunitas ini belum menambahkan deskripsi.</p>
                        @endif
                    </div>
                </div>

                {{-- Card Event Mendatang dari Komunitas --}}
                <div class="rounded-3xl bg-white border border-slate-200/80 p-6 sm:p-8 shadow-xs space-y-5">
                    
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2.5">
                            <span class="w-1.5 h-6 rounded-full bg-blue-600"></span>
                            <div>
                                <h3 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight leading-tight">
                                    Event Mendatang dari Komunitas
                                </h3>
                                <p class="text-xs text-slate-400 mt-0.5">Kegiatan khusus, tantangan bulanan, dan program latihan bersama.</p>
                            </div>
                        </div>

                        <button type="button"
                                @click="activeTab = 'event'"
                                class="text-xs font-bold text-blue-600 hover:text-blue-700 transition-colors whitespace-nowrap hidden sm:inline-flex items-center gap-1 cursor-pointer">
                            <span>Lihat Kalender Penuh</span>
                            <span>&rarr;</span>
                        </button>
                    </div>

                    {{-- List Card Event dari Database --}}
                    <div class="space-y-4">
                        @forelse($community->events as $event)
                            @php
                                $eventDate = \Carbon\Carbon::parse($event->event_date);
                                $eventCover = null;
                                if (!empty($event->cover_image)) {
                                    $eventCover = \Illuminate\Support\Str::startsWith($event->cover_image, ['http://', 'https://'])
                                        ? $event->cover_image
                                        : \Illuminate\Support\Facades\Storage::url($event->cover_image);
                                }
                            @endphp
                            <div class="p-4 sm:p-5 rounded-2xl bg-slate-50/70 border border-slate-200/70 hover:border-blue-300 hover:bg-white hover:shadow-xs transition-all duration-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
                                <div class="flex items-start gap-4 min-w-0">
                                    {{-- Thumbnail Event --}}
                                    <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-xl overflow-hidden bg-gradient-to-br from-blue-600 to-cyan-500 flex-shrink-0 relative">
                                        @if($eventCover)
                                            <img src="{{ $eventCover }}" alt="{{ $event->title }}" class="w-full h-full object-cover">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center text-white font-extrabold text-[10px] p-2 text-center uppercase">
                                                {{ $event->type }}
                                            </div>
                                        @endif
                                        <span class="absolute top-1.5 left-1.5 px-2 py-0.5 rounded-md bg-slate-950/80 text-white text-[9px] font-extrabold uppercase tracking-wide">
                                            {{ $event->type }}
                                        </span>
                                    </div>

                                    {{-- Event Details --}}
                                    <div class="space-y-1.5 min-w-0">
                                        <div class="flex items-center gap-2 text-xs font-semibold text-blue-600">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                            </svg>
                                            <span>{{ $eventDate->translatedFormat('l, d F Y') }} • {{ substr($event->start_time, 0, 5) }} WIB</span>
                                        </div>

                                        <h4 class="text-sm sm:text-base font-extrabold text-slate-900 leading-snug truncate">
                                            {{ $event->title }}
                                        </h4>

                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                            <span class="inline-flex items-center gap-1">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                </svg>
                                                <span>{{ $event->location }}</span>
                                            </span>
                                            <span class="text-slate-300">•</span>
                                            <span class="font-bold {{ $event->registration_fee > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                                                {{ $event->registration_fee > 0 ? 'Rp ' . number_format($event->registration_fee, 0, ',', '.') : 'Gratis' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                {{-- Quota & Action Button --}}
                                <div class="flex flex-col items-start md:items-end justify-center gap-2 flex-shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-slate-100">
                                    <div class="text-[11px] font-semibold text-slate-500">
                                        Kuota: <span class="font-bold text-slate-700">{{ $event->capacity ? $event->participants_count . ' / ' . $event->capacity . ' Peserta' : 'Bebas' }}</span>
                                    </div>
                                    @if($event->isFull())
                                        <button type="button" disabled
                                                class="w-full md:w-auto px-4 py-2 rounded-xl bg-slate-100 text-slate-400 font-bold text-xs cursor-not-allowed text-center">
                                            Penuh
                                        </button>
                                    @else
                                        <form method="POST" action="{{ route('user.events.join', $event->id) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="w-full md:w-auto px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-2xs transition-all active:scale-95 cursor-pointer text-center">
                                                Daftar Kegiatan
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center bg-slate-50/70 rounded-2xl border border-slate-200/60">
                                <p class="text-xs text-slate-500 font-medium">Belum ada event mendatang yang dipublikasikan oleh komunitas ini.</p>
                            </div>
                        @endforelse
                    </div>

                </div>

            </div>

            {{-- ------------------------------------------------------
                 TAB 2: EVENT LENGKAP
                 ------------------------------------------------------ --}}
            <div x-show="activeTab === 'event'"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="rounded-3xl bg-white border border-slate-200/80 p-6 sm:p-8 shadow-xs space-y-6">
                
                <div class="flex items-center gap-2.5">
                    <span class="w-1.5 h-6 rounded-full bg-blue-600"></span>
                    <div>
                        <h3 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                            Semua Event &amp; Jadwal Kegiatan
                        </h3>
                        <p class="text-xs text-slate-400 mt-0.5">Daftar agenda latihan dan kompetisi komunitas.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    {{-- Jadwal Sesi Bertanggal Komunitas --}}
                    @if(isset($community->schedules) && $community->schedules->isNotEmpty())
                        @foreach($community->schedules as $sch)
                            @php
                                $schDateFormatted = $sch->date ? $sch->date->locale('id')->isoFormat('ddd, D MMM Y') : $sch->dayLabel();
                                $schDateFull = $sch->date ? $sch->date->locale('id')->isoFormat('dddd, D MMMM Y') : $sch->dayLabel();
                                $schIsJoined = in_array($sch->id, $joinedScheduleIds);
                                $initRegistered = $sch->activeParticipantsCount();
                                $initCapacity = $sch->capacity;
                                $initRemaining = $sch->remainingSlots();
                                $initIsFull = $initCapacity !== null && $initRegistered >= $initCapacity;
                            @endphp
                            <div x-data="{
                                registeredCount: {{ $initRegistered }},
                                capacity: {{ $initCapacity !== null ? $initCapacity : 'null' }},
                                remaining: {{ $initRemaining !== null ? $initRemaining : 'null' }},
                                isFull: {{ $initIsFull ? 'true' : 'false' }},
                                status: '{{ $sch->status }}',
                                fetchAvailability() {
                                    if (document.hidden) return;
                                    fetch('{{ route('user.schedules.availability', $sch->id) }}')
                                        .then(res => res.json())
                                        .then(data => {
                                            this.registeredCount = data.registered_count;
                                            this.capacity = data.capacity;
                                            this.remaining = data.remaining;
                                            this.isFull = data.is_full;
                                            this.status = data.status;
                                        })
                                        .catch(() => {});
                                },
                                init() {
                                    setInterval(() => this.fetchAvailability(), 30000);
                                    document.addEventListener('visibilitychange', () => {
                                        if (!document.hidden) this.fetchAvailability();
                                    });
                                }
                            }" class="rounded-2xl border border-slate-200 p-4 bg-slate-50/60 hover:bg-white hover:shadow-xs transition-all flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border {{ $sch->levelBadgeClass() }}">
                                                {{ $sch->levelLabel() }}
                                            </span>
                                            @if($sch->series_id)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                                    </svg>
                                                    <span>Seri</span>
                                                </span>
                                            @endif
                                            @if($sch->streak_enabled)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z" />
                                                    </svg>
                                                    <span>Streak Aktif</span>
                                                </span>
                                            @endif
                                        </div>
                                        <span class="text-xs font-bold text-slate-500">
                                            {{ $schDateFormatted }}
                                        </span>
                                    </div>
                                    <h4 class="text-sm font-bold text-slate-900 mt-2 cursor-pointer hover:text-blue-600 transition-colors"
                                        @click="openScheduleModal({
                                            id: {{ $sch->id }},
                                            title: '{{ addslashes($sch->title) }}',
                                            dateFull: '{{ $schDateFull }}',
                                            time: '{{ substr($sch->start_time, 0, 5) }} - {{ substr($sch->end_time, 0, 5) }} WIB',
                                            location: '{{ addslashes($sch->location) }}',
                                            mapsUrl: '{{ $sch->maps_url }}',
                                            description: '{{ addslashes($sch->description ?? '') }}',
                                            levelLabel: '{{ $sch->levelLabel() }}',
                                            levelBadgeClass: '{{ $sch->levelBadgeClass() }}',
                                            streakEnabled: {{ $sch->streak_enabled ? 'true' : 'false' }},
                                            seriesId: '{{ $sch->series_id }}',
                                            capacity: {{ $initCapacity !== null ? $initCapacity : 'null' }},
                                            registeredCount: registeredCount,
                                            remaining: remaining,
                                            isFull: isFull,
                                            isJoined: {{ $schIsJoined ? 'true' : 'false' }},
                                            availabilityUrl: '{{ route('user.schedules.availability', $sch->id) }}',
                                            joinUrl: '{{ route('user.schedules.join', $sch->id) }}'
                                        })">{{ $sch->title }}</h4>
                                    <p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $sch->description ?? 'Latihan bersama rekan komunitas.' }}</p>

                                    <div class="mt-2 text-xs text-slate-600">
                                        <span class="font-semibold" x-text="capacity ? `${registeredCount} peserta • Sisa ${remaining !== null ? remaining : (capacity - registeredCount)} dari ${capacity}` : `${registeredCount} peserta • Tanpa batas slot`">
                                            {{ $initCapacity ? "{$initRegistered} peserta • Sisa {$initRemaining} dari {$initCapacity}" : "{$initRegistered} peserta • Tanpa batas slot" }}
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs gap-2 flex-wrap">
                                    <span class="font-bold text-blue-600">{{ substr($sch->start_time, 0, 5) }} - {{ substr($sch->end_time, 0, 5) }} WIB</span>
                                    
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <button type="button"
                                                @click="openScheduleModal({
                                                    id: {{ $sch->id }},
                                                    title: '{{ addslashes($sch->title) }}',
                                                    dateFull: '{{ $schDateFull }}',
                                                    time: '{{ substr($sch->start_time, 0, 5) }} - {{ substr($sch->end_time, 0, 5) }} WIB',
                                                    location: '{{ addslashes($sch->location) }}',
                                                    mapsUrl: '{{ $sch->maps_url }}',
                                                    description: '{{ addslashes($sch->description ?? '') }}',
                                                    levelLabel: '{{ $sch->levelLabel() }}',
                                                    levelBadgeClass: '{{ $sch->levelBadgeClass() }}',
                                                    streakEnabled: {{ $sch->streak_enabled ? 'true' : 'false' }},
                                                    seriesId: '{{ $sch->series_id }}',
                                                    capacity: {{ $initCapacity !== null ? $initCapacity : 'null' }},
                                                    registeredCount: registeredCount,
                                                    remaining: remaining,
                                                    isFull: isFull,
                                                    isJoined: {{ $schIsJoined ? 'true' : 'false' }},
                                                    availabilityUrl: '{{ route('user.schedules.availability', $sch->id) }}',
                                                    joinUrl: '{{ route('user.schedules.join', $sch->id) }}'
                                                })"
                                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition">
                                            Detail
                                        </button>

                                        @if($schIsJoined)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                </svg>
                                                <span>Terdaftar</span>
                                            </span>
                                            <form method="POST" action="{{ route('user.participation.cancel') }}" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan keikutsertaan dalam jadwal ini?')">
                                                @csrf
                                                <input type="hidden" name="type" value="schedule">
                                                <input type="hidden" name="id" value="{{ $sch->id }}">
                                                <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                                    Batalkan
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('user.schedules.join', $sch->id) }}">
                                                @csrf
                                                <button type="submit"
                                                        :disabled="isFull"
                                                        :class="isFull ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'btn-primary'"
                                                        class="text-xs py-1.5 px-3 rounded-lg font-bold transition"
                                                        x-text="isFull ? 'Penuh' : 'Ikuti Sesi'">
                                                    {{ $initIsFull ? 'Penuh' : 'Ikuti Sesi' }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    @endif

                    @forelse($community->events as $event)
                        @php
                            $eventDate = \Carbon\Carbon::parse($event->event_date);
                        @endphp
                        <div class="rounded-2xl border border-slate-200 p-4 bg-slate-50/60 hover:bg-white hover:shadow-xs transition-all flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-blue-100 text-blue-700 uppercase">{{ $event->type }}</span>
                                    <span class="text-xs font-bold {{ $event->registration_fee > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                                        {{ $event->registration_fee > 0 ? 'Rp ' . number_format($event->registration_fee, 0, ',', '.') : 'Gratis' }}
                                    </span>
                                </div>
                                <h4 class="text-sm font-bold text-slate-900 mt-2">{{ $event->title }}</h4>
                                <p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $event->description ?? 'Kegiatan olahraga terbuka.' }}</p>
                            </div>
                            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <span class="font-bold text-blue-600">{{ $eventDate->translatedFormat('d M Y') }}, {{ substr($event->start_time, 0, 5) }} WIB</span>
                                @if($event->isFull())
                                    <span class="text-xs font-bold text-slate-400 px-3 py-1.5 rounded-lg bg-slate-100">Penuh</span>
                                @else
                                    <form method="POST" action="{{ route('user.events.join', $event->id) }}">
                                        @csrf
                                        <button type="submit" class="btn-primary text-xs py-1.5 px-3 rounded-lg">Ikuti Event</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        @if(!isset($community->schedules) || $community->schedules->isEmpty())
                            <div class="sm:col-span-2 p-8 text-center bg-slate-50/70 rounded-2xl border border-slate-200/60">
                                <p class="text-xs text-slate-500 font-medium">Belum ada agenda atau event yang dijadwalkan saat ini.</p>
                            </div>
                        @endif
                    @endforelse
                </div>
            </div>

            {{-- ------------------------------------------------------
                 TAB 3: ANGGOTA KOMUNITAS
                 ------------------------------------------------------ --}}
            <div x-show="activeTab === 'anggota'"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="rounded-3xl bg-white border border-slate-200/80 p-6 sm:p-8 shadow-xs space-y-6">
                
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2.5">
                        <span class="w-1.5 h-6 rounded-full bg-blue-600"></span>
                        <h3 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                            Anggota &amp; Struktur Komunitas
                        </h3>
                    </div>
                    <span class="text-xs font-semibold text-slate-500">{{ number_format($community->members_count ?? 0) }} Member</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3.5">
                    {{-- Koordinator / Owner --}}
                    <div @if($owner) @click="openMemberModal({{ $owner->id }})" @endif
                         class="p-3.5 rounded-2xl bg-blue-50/50 border border-blue-200/80 hover:border-blue-400 transition-colors flex items-center justify-between gap-3 {{ $owner ? 'cursor-pointer' : '' }}">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-blue-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0 shadow-2xs">
                                {{ $ownerInitials }}
                            </div>
                            <div class="truncate">
                                <div class="text-xs font-bold text-slate-900 truncate">{{ $owner?->name ?? 'Koordinator Komunitas' }}</div>
                                <div class="text-[10px] font-bold text-blue-600">Founder &amp; Host</div>
                            </div>
                        </div>
                        @if(auth()->check() && $owner && auth()->id() !== $owner->id)
                            <a href="{{ route('user.reports.user.create', ['user' => $owner->id, 'community_id' => $community->id]) }}"
                               @click.stop
                               class="text-[11px] font-bold text-rose-600 hover:text-rose-700 hover:underline flex-shrink-0">
                                Laporkan
                            </a>
                        @endif
                    </div>

                    {{-- Real Members --}}
                    @foreach($community->members as $member)
                        @if($member->user && $member->user_id !== $owner?->id)
                            @php
                                $mInitials = collect(explode(' ', $member->user->name ?? 'Member'))
                                    ->map(fn($w) => strtoupper(substr($w, 0, 1)))
                                    ->take(2)->implode('');
                                $mInfo = $memberProfiles[$member->user->id] ?? null;
                            @endphp
                            <div @click="openMemberModal({{ $member->user->id }})"
                                 class="p-3.5 rounded-2xl bg-slate-50/70 border border-slate-100 hover:border-blue-300 hover:bg-blue-50/30 transition-all flex items-center justify-between gap-3 cursor-pointer">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-cyan-500 to-blue-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
                                        {{ $mInitials }}
                                    </div>
                                    <div class="truncate">
                                        <div class="text-xs font-bold text-slate-900 truncate">{{ $member->user->name }}</div>
                                        <div class="text-[10px] text-slate-500 font-medium">
                                            Lv. {{ $mInfo['level'] ?? 1 }} &bull; {{ $mInfo['current_streak'] ?? 0 }}m streak
                                        </div>
                                    </div>
                                </div>
                                @if(auth()->check() && auth()->id() !== $member->user->id)
                                    <a href="{{ route('user.reports.user.create', ['user' => $member->user->id, 'community_id' => $community->id]) }}"
                                       @click.stop
                                       class="text-[11px] font-bold text-rose-600 hover:text-rose-700 hover:underline flex-shrink-0">
                                        Laporkan
                                    </a>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>

        </div>

        {{-- ==========================================================
             KOLOM KANAN (4 COLS): Widget Sidebar Informasi Tambahan
             ========================================================== --}}
        <div class="lg:col-span-4 space-y-6">
            
            {{-- WIDGET 1: KOORDINATOR KOMUNITAS --}}
            <div class="rounded-3xl bg-white border border-slate-200/80 p-6 shadow-xs">
                
                <div class="flex items-center gap-2.5 mb-4">
                    <span class="w-1.5 h-5 rounded-full bg-blue-600"></span>
                    <h3 class="text-sm font-extrabold text-slate-900 tracking-tight">
                        Koordinator Komunitas
                    </h3>
                </div>

                <div class="p-4 rounded-2xl bg-gradient-to-br from-blue-50/60 to-cyan-50/40 border border-blue-100/80 flex items-center gap-3.5">
                    {{-- Avatar Koordinator --}}
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-600 to-cyan-500 text-white font-extrabold text-sm flex items-center justify-center flex-shrink-0 shadow-xs border border-white">
                        @if($owner?->avatar && \Illuminate\Support\Facades\Storage::disk('public')->exists($owner->avatar))
                            <img src="{{ asset('storage/' . $owner->avatar) }}" alt="{{ $owner->name }}" class="w-full h-full object-cover rounded-xl">
                        @else
                            {{ $ownerInitials }}
                        @endif
                    </div>

                    {{-- Nama & Kredensial --}}
                    <div class="min-w-0">
                        <div class="text-xs sm:text-sm font-extrabold text-slate-900 leading-snug truncate">
                            {{ $owner?->name ?? 'Koordinator Komunitas' }}
                        </div>
                        <div class="text-[11px] font-semibold text-blue-600">
                            {{ $owner?->isCommunityOwner() ? 'Founder & Host' : 'Koordinator Komunitas' }}
                        </div>
                        <div class="text-[10px] text-slate-400 font-medium flex items-center gap-1 mt-0.5">
                            <span class="text-cyan-600 font-bold">✓</span> Pengelola Komunitas Aktif
                        </div>
                    </div>
                </div>

            </div>

            {{-- WIDGET 2: WILAYAH KOMUNITAS (Sesuai kota yang dimasukkan penyedia, tanpa lokasi dummy/maps) --}}
            <div class="rounded-3xl bg-white border border-slate-200/80 p-6 shadow-xs space-y-4">

                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-1.5 h-5 rounded-full bg-blue-600"></span>
                        <h3 class="text-sm font-extrabold text-slate-900 tracking-tight">
                            Lokasi Komunitas
                        </h3>
                    </div>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-100 text-xs space-y-3">
                    <div class="flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-cyan-100 text-cyan-600 flex items-center justify-center flex-shrink-0 mt-0.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Wilayah / Kota</span>
                            <span class="font-bold text-slate-800 text-xs sm:text-sm">
                                {{ $community->city ?: '-' }}{{ $community->province ? ', ' . $community->province : '' }}
                            </span>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-200/70 flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center flex-shrink-0 mt-0.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Venue / Basecamp Rutin</span>
                            @if(!empty(trim((string) $community->location)))
                                <span class="font-bold text-slate-800 text-xs sm:text-sm break-words">
                                    {{ $community->location }}
                                </span>
                            @else
                                <span class="font-medium italic text-slate-400 text-xs sm:text-sm">
                                    Belum diisi
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

            </div>

            {{-- WIDGET 3: ANGGOTA AKTIF --}}
            <div class="rounded-3xl bg-white border border-slate-200/80 p-6 shadow-xs space-y-4">
                
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-1.5 h-5 rounded-full bg-blue-600"></span>
                        <h3 class="text-sm font-extrabold text-slate-900 tracking-tight">
                            Anggota Komunitas
                        </h3>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-blue-50 text-blue-600 border border-blue-100">
                        {{ $community->members_count ?? 0 }} Anggota
                    </span>
                </div>

                @if($community->members->isEmpty())
                    <div class="p-5 text-center rounded-2xl bg-slate-50/70 border border-slate-100">
                        <p class="text-xs text-slate-400 font-medium">Belum ada anggota yang bergabung.</p>
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach($community->members->take(5) as $i => $member)
                            @if($member->user)
                                @php
                                    $mInit = collect(explode(' ', $member->user->name ?? 'M'))
                                        ->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                                    $gradients = ['from-blue-600 to-cyan-500','from-teal-500 to-emerald-600','from-purple-500 to-indigo-600','from-orange-500 to-amber-600','from-pink-500 to-rose-600'];
                                    $g = $gradients[$i % count($gradients)];
                                    $wInfo = $memberProfiles[$member->user->id] ?? null;
                                @endphp
                                <div @click="openMemberModal({{ $member->user->id }})"
                                     class="p-2.5 rounded-2xl bg-slate-50/70 border border-slate-100 hover:border-blue-300 hover:bg-blue-50/30 transition-all flex items-center gap-3 cursor-pointer">
                                    <div class="w-8 h-8 rounded-lg bg-gradient-to-br {{ $g }} text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
                                        {{ $mInit }}
                                    </div>
                                    <div class="truncate">
                                        <div class="text-xs font-bold text-slate-900 truncate">{{ $member->user->name }}</div>
                                        <div class="text-[10px] text-slate-500 font-medium">
                                            Lv. {{ $wInfo['level'] ?? 1 }} &bull; {{ $wInfo['current_streak'] ?? 0 }}m streak
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                        @if(($community->members_count ?? 0) > 5)
                            <p class="text-[11px] text-center text-slate-400 font-medium pt-1">+{{ ($community->members_count - 5) }} anggota lainnya</p>
                        @endif
                    </div>
                @endif

            </div>

            {{-- WIDGET 4: KOMUNITAS SERUPA --}}
            <div class="rounded-3xl bg-white border border-slate-200/80 p-6 shadow-xs space-y-4">
                
                <div class="flex items-center gap-2.5">
                    <span class="w-1.5 h-5 rounded-full bg-blue-600"></span>
                    <h3 class="text-sm font-extrabold text-slate-900 tracking-tight">
                        Komunitas Serupa
                    </h3>
                </div>

                <div class="space-y-2.5">
                    @forelse($similarCommunities ?? [] as $sim)
                        @php
                            $simInit = collect(explode(' ', $sim->name ?? 'K'))
                                ->map(fn($w) => strtoupper(substr($w,0,1)))->take(3)->implode('');
                        @endphp
                        <a href="{{ route('user.communities.show', $sim->id) }}"
                           class="p-3 rounded-2xl bg-slate-50/70 hover:bg-blue-50/50 border border-slate-100 hover:border-blue-200 flex items-center justify-between transition-all group">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-blue-100 text-blue-700 font-extrabold text-[10px] flex items-center justify-center flex-shrink-0">
                                    {{ $simInit }}
                                </div>
                                <div class="truncate">
                                    <div class="text-xs font-bold text-slate-800 group-hover:text-blue-600 transition-colors truncate">
                                        {{ $sim->name }}
                                    </div>
                                    <div class="text-[10px] text-slate-400 font-medium">
                                        {{ ucfirst($sim->sport_category ?? 'Olahraga') }} • {{ number_format($sim->members_count ?? 0) }} Anggota
                                    </div>
                                </div>
                            </div>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-300 group-hover:text-blue-600 group-hover:translate-x-0.5 transition-all flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </a>
                    @empty
                        <a href="{{ route('user.explore') }}"
                           class="p-3 rounded-2xl bg-blue-50/60 hover:bg-blue-100/60 border border-blue-100 flex items-center justify-center gap-2 text-xs font-bold text-blue-600 transition-all group">
                            <span>Jelajahi Komunitas Lainnya</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 group-hover:translate-x-0.5 transition-all" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </a>
                    @endforelse
                </div>

            </div>

        </div>

    </div>

    {{-- MODAL DETAIL JADWAL --}}
    <div x-show="scheduleModalOpen"
         x-cloak
         class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         @keydown.escape.window="scheduleModalOpen = false">
        <template x-if="modalSchedule">
            <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-slate-100 relative space-y-5"
                 @click.away="scheduleModalOpen = false">
                
                {{-- Close button --}}
                <button type="button" @click="scheduleModalOpen = false" class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>

                {{-- Badges --}}
                <div class="flex items-center gap-2 flex-wrap pr-8">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border"
                          :class="modalSchedule.levelBadgeClass"
                          x-text="modalSchedule.levelLabel"></span>
                    
                    <template x-if="modalSchedule.seriesId">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                            </svg>
                            <span>Seri Rutin</span>
                        </span>
                    </template>

                    <template x-if="modalSchedule.streakEnabled">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-xs font-bold">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z" />
                            </svg>
                            <span>Streak Aktif</span>
                        </span>
                    </template>
                </div>

                {{-- Judul & Deskripsi --}}
                <div>
                    <h3 class="text-xl font-extrabold text-slate-900 leading-snug" x-text="modalSchedule.title"></h3>
                    <p class="text-xs text-slate-500 mt-1" x-text="modalSchedule.description || 'Latihan bersama rekan komunitas olahraga.'"></p>
                </div>

                {{-- Detail Box --}}
                <div class="p-4 rounded-2xl bg-blue-50/70 border border-blue-100 space-y-3 text-xs">
                    <div class="flex items-start gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center shrink-0 mt-0.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div>
                            <span class="block font-bold text-slate-900" x-text="modalSchedule.dateFull"></span>
                            <span class="text-slate-500 font-medium" x-text="modalSchedule.time"></span>
                        </div>
                    </div>

                    <div class="flex items-start gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-cyan-100 text-cyan-600 flex items-center justify-center shrink-0 mt-0.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <div class="space-y-1">
                            <span class="block font-bold text-slate-900" x-text="modalSchedule.location"></span>
                            <template x-if="modalSchedule.mapsUrl">
                                <a :href="modalSchedule.mapsUrl" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-blue-600 hover:underline font-bold">
                                    <span>Buka di Google Maps</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                    </svg>
                                </a>
                            </template>
                        </div>
                    </div>

                    <div class="flex items-start gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0 mt-0.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </div>
                        <div>
                            <span class="block font-bold text-slate-900">Kapasitas Slot</span>
                            <span class="text-slate-600" x-text="modalSchedule.capacity ? `${modalSchedule.registeredCount || 0}/${modalSchedule.capacity} peserta terdaftar` : `${modalSchedule.registeredCount || 0} peserta terdaftar · Tanpa batas slot`"></span>
                        </div>
                    </div>
                </div>

                {{-- Action Footer --}}
                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap">
                    <button type="button" @click="scheduleModalOpen = false" class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 transition">
                        Tutup
                    </button>

                    <div>
                        {{-- Jika sudah terdaftar --}}
                        <template x-if="modalSchedule.isJoined">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span>Terdaftar</span>
                                </span>
                                <form method="POST" action="{{ route('user.participation.cancel') }}" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan keikutsertaan dalam jadwal ini?')">
                                    @csrf
                                    <input type="hidden" name="type" value="schedule">
                                    <input type="hidden" name="id" :value="modalSchedule.id">
                                    <button type="submit" class="px-4 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                        Batalkan Pendaftaran
                                    </button>
                                </form>
                            </div>
                        </template>

                        {{-- Jika belum terdaftar --}}
                        <template x-if="!modalSchedule.isJoined">
                            <form method="POST" :action="modalSchedule.joinUrl">
                                @csrf
                                <button type="submit"
                                        :disabled="modalSchedule.isFull"
                                        :class="modalSchedule.isFull ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'btn-primary'"
                                        class="px-5 py-2.5 rounded-xl font-bold text-xs transition shadow-xs"
                                        x-text="modalSchedule.isFull ? 'Kuota Penuh' : 'Ikuti Sesi Ini →'">
                                </button>
                            </form>
                        </template>
                    </div>
                </div>

            </div>
        </template>
    </div>

    {{-- MODAL DETAIL ANGGOTA KOMUNITAS (Klik langsung kartu anggota) --}}
    <div x-show="memberModalOpen"
         x-cloak
         class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         @keydown.escape.window="memberModalOpen = false">
        <template x-if="selectedMember">
            <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 relative space-y-5"
                 @click.away="memberModalOpen = false">
                <button type="button" @click="memberModalOpen = false"
                        class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition cursor-pointer"
                        aria-label="Tutup detail anggota">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>

                <div class="flex items-center gap-3.5 pr-8">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-600 to-cyan-500 text-white font-extrabold text-sm flex items-center justify-center shrink-0"
                         x-text="selectedMember.initials"></div>
                    <div class="min-w-0">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-[10px] font-bold"
                              x-text="selectedMember.role_label"></span>
                        <h3 class="text-base font-extrabold text-slate-900 truncate mt-1" x-text="selectedMember.name"></h3>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3.5 rounded-2xl bg-blue-50/60 border border-blue-100">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-blue-700">Level</span>
                        <strong class="text-sm font-extrabold text-slate-900 mt-0.5 block" x-text="'Level ' + selectedMember.level + ' · ' + selectedMember.level_name"></strong>
                        <span class="text-[11px] text-slate-500" x-text="selectedMember.total_points.toLocaleString('id-ID') + ' Poin Gerak'"></span>
                    </div>
                    <div class="p-3.5 rounded-2xl bg-emerald-50/60 border border-emerald-100">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">Weekly Streak</span>
                        <strong class="text-sm font-extrabold text-slate-900 mt-0.5 block" x-text="selectedMember.current_streak + ' Minggu'"></strong>
                        <span class="text-[11px] text-slate-500" x-text="'Rekor: ' + selectedMember.longest_streak + ' minggu'"></span>
                    </div>
                </div>

                <dl class="rounded-2xl bg-slate-50 border border-slate-100 p-4 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 font-medium">Nama</dt>
                        <dd class="text-slate-900 font-bold text-right truncate" x-text="selectedMember.name"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 pt-2 border-t border-slate-200/70">
                        <dt class="text-slate-500 font-medium">Email</dt>
                        <dd class="text-slate-800 font-semibold text-right break-all" x-text="selectedMember.email"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 pt-2 border-t border-slate-200/70">
                        <dt class="text-slate-500 font-medium">Nomor Telepon</dt>
                        <dd class="text-slate-800 font-mono font-semibold text-right" x-text="selectedMember.phone"></dd>
                    </div>
                </dl>

                <div class="flex justify-end">
                    <button type="button" @click="memberModalOpen = false"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-50 transition cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>
        </template>
    </div>

</div>
@endsection