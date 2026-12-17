@extends('layouts.penyedia-komunitas')

@section('title', 'Dashboard Penyedia Komunitas - Bugar.in')

@section('content')

    {{-- EMPTY STATE — Community belum dibuat --}}
    @if(!$community)
        <div class="flex flex-col items-center justify-center py-24 text-center">
            <div class="w-20 h-20 rounded-2xl bg-primary-50 flex items-center justify-center mb-6">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                     stroke="currentColor" class="w-10 h-10 text-primary-500">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                </svg>
            </div>
            <h2 class="text-2xl font-extrabold text-slate-900 mb-2">Komunitas Belum Dibuat</h2>
            <p class="text-slate-500 max-w-md mb-8">
                Kamu belum memiliki komunitas olahraga. Buat komunitas pertamamu dan mulai kelola anggota, event, serta jadwal latihan.
            </p>
            <a href="#" class="btn btn--primary">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none"
                     viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                Buat Komunitas Sekarang
            </a>
        </div>
    @else
        {{-- FLASH SUCCESS MESSAGE --}}
        @if(session('success'))
            <div class="mb-6 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold flex items-center justify-between shadow-sm" x-data="{ show: true }" x-show="show">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-xl bg-emerald-500 text-white flex items-center justify-center shadow-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" @click="show = false" class="text-emerald-500 hover:text-emerald-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        @endif

        {{-- PAGE HEADER --}}
        {{-- UNVERIFIED / PENDING / REJECTED NOTICE BANNER --}}
        @if(!$community->isVerified())
            @if($community->verification_status === 'pending' && !empty($community->verification_requested_at))
                <div class="mb-6 p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-amber-50 to-yellow-50 border border-amber-200 text-slate-800 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-slate-900">Pengajuan Verifikasi Sedang Ditinjau Admin</h4>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Permohonan verifikasi komunitas Anda telah diajukan dan sedang dalam antrean verifikasi admin. Fitur event berbayar dan streak akan terbuka setelah disetujui.
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi']) }}"
                       class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-md shadow-amber-500/20 shrink-0 transition">
                        Cek Status Verifikasi →
                    </a>
                </div>
            @elseif($community->verification_status === 'rejected')
                <div class="mb-6 p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-rose-50 to-red-50 border border-rose-200 text-slate-800 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-10 h-10 rounded-xl bg-rose-500 text-white flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-rose-900">Pengajuan Verifikasi Ditolak</h4>
                            <p class="text-xs text-rose-700 mt-0.5">
                                Alasan: {{ $community->rejection_reason ?? 'Informasi profil atau dokumen belum memenuhi standar regulasi.' }}
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi']) }}"
                       class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-md shadow-rose-500/20 shrink-0 transition">
                        Ajukan Ulang Verifikasi →
                    </a>
                </div>
            @else
                <div class="mb-6 p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-cyan-50 via-teal-50/70 to-blue-50/70 border border-cyan-200 text-slate-800 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-10 h-10 rounded-xl bg-primary-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-slate-900">Verifikasikan Akun Komunitasmu Sekarang!</h4>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                Buka benefit penuh sebagai host resmi: buat <strong>event berbayar &amp; jual tiket</strong>, dapatkan <strong>lencana terverifikasi</strong>, tampil lebih prioritas di pencarian, serta aktifkan <strong>QR check-in streak</strong> untuk anggota.
                                Verifikasi gratis tersedia saat mencapai 15 pengikut (progres saat ini: <strong>{{ $stats['followers'] }}/15</strong>) atau ajukan verifikasi instan.
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('penyedia-komunitas.akun.index', ['tab' => 'verifikasi']) }}"
                       class="px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-bold shadow-md shadow-primary-500/20 shrink-0 transition">
                        Verifikasi Sekarang →
                    </a>
                </div>
            @endif
        @endif

        {{-- PAGE HEADER --}}
        <div class="admin-page-header">
            <div class="admin-page-header__left">
                <div class="admin-page-header__badge">
                    <span class="admin-page-header__badge-dot"></span>
                    PORTAL HOST RESMI
                    &bull;
                    {{ strtoupper($community->sport_category) }}
                    &bull;
                    @if($community->isVerified())
                        <span class="inline-flex items-center gap-1 text-emerald-600 font-bold">
                            <span>TERVERIFIKASI</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                        </span>
                    @elseif($community->verification_status === 'pending')
                        <span class="inline-flex items-center gap-1 text-amber-600 font-bold">
                            <span>MENUNGGU VERIFIKASI</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </span>
                    @elseif($community->verification_status === 'rejected')
                        <span class="inline-flex items-center gap-1 text-rose-600 font-bold">
                            <span>VERIFIKASI DITOLAK</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </span>
                    @else
                        <span class="text-slate-500 font-bold">BELUM TERVERIFIKASI</span>
                    @endif
                </div>
                <h1 class="admin-page-header__title">
                    Selamat Datang, Admin {{ $community->name }}
                </h1>
                <p class="admin-page-header__subtitle">
                    Kelola kegiatan, pantau perkembangan anggota, dan buat jadwal olahraga mingguan dari satu kontrol pusat.
                </p>
                @if($community->city)
                    <div class="mt-2.5">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/80 border border-slate-200/80 text-xs font-semibold text-slate-600 shadow-xs">
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none"
                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" class="text-primary-500 shrink-0">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>{{ $community->city }}{{ $community->province ? ', ' . $community->province : '' }}</span>
                        </span>
                    </div>
                @endif
            </div>
            <div class="admin-page-header__actions">
                <a href="{{ route('penyedia-komunitas.jadwal.blocks') }}" class="btn btn--white btn--sm">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24"
                         stroke="currentColor" stroke-width="2" class="text-slate-500">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M12 9v3.75m0-10.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.249-8.25-3.286z" />
                    </svg>
                    Daftar Peserta Terblokir
                </a>
                <a href="{{ route('penyedia-komunitas.events.create') }}" class="btn btn--primary btn--sm">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24"
                         stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    Buat Event Baru
                </a>
            </div>
        </div>

        {{-- STAT CARDS --}}
        <div class="admin-stats-grid">

            <x-penyedia-komunitas.stat-card
                title="Anggota Aktif"
                value="{{ number_format($stats['active_members']) }}"
                subvalue="member"
                badgeText="{{ number_format($stats['followers']) }} followers"
                badgeType="primary"
                iconBgClass="bg-blue-100 text-blue-600">
                <x-slot name="icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </x-slot>
            </x-penyedia-komunitas.stat-card>

            <x-penyedia-komunitas.stat-card
                title="Total Peserta Hadir"
                value="{{ number_format($stats['attended_participants']) }}"
                subvalue="kehadiran terverifikasi"
                badgeText="{{ number_format($stats['upcoming_activities']) }} kegiatan mendatang"
                badgeType="success"
                iconBgClass="bg-cyan-100 text-cyan-600">
                <x-slot name="icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                </x-slot>
            </x-penyedia-komunitas.stat-card>

            <x-penyedia-komunitas.stat-card
                title="Pendapatan Penyedia (90%)"
                value="Rp {{ number_format($stats['provider_share'], 0, ',', '.') }}"
                subvalue="kotor Rp {{ number_format($stats['gross_revenue'], 0, ',', '.') }}"
                badgeText="{{ number_format($stats['approved_payments_count']) }} transaksi &bull; Platform 10%: Rp {{ number_format($stats['platform_share'], 0, ',', '.') }}"
                badgeType="success"
                iconBgClass="bg-emerald-100 text-emerald-600">
                <x-slot name="icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                    </svg>
                </x-slot>
            </x-penyedia-komunitas.stat-card>

            <x-penyedia-komunitas.stat-card
                title="Laporan Komunitas"
                value="{{ number_format($stats['reports_count']) }}"
                subvalue="laporan masuk"
                badgeText="{{ $stats['reports_count'] > 0 ? 'Perlu perhatian' : 'Status aman' }}"
                badgeType="{{ $stats['reports_count'] > 0 ? 'danger' : 'success' }}"
                iconBgClass="{{ $stats['reports_count'] > 0 ? 'bg-amber-100 text-amber-600' : 'bg-emerald-100 text-emerald-600' }}">
                <x-slot name="icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                </x-slot>
            </x-penyedia-komunitas.stat-card>

        </div>

        {{-- BOTTOM GRID --}}
        <div class="admin-dashboard-grid">

            {{-- LEFT: Event & Jadwal --}}
            <div class="admin-card admin-events">
                <div class="admin-card__header">
                    <div class="admin-card__title-group">
                        <h2 class="admin-card__title">Event Aktif &amp; Mendatang</h2>
                        <p class="admin-card__subtitle">Jadwal sesi olahraga yang sedang membuka registrasi atau siap dilaksanakan</p>
                    </div>
                    <a href="{{ route('penyedia-komunitas.events.index') }}" class="btn btn--white btn--sm" style="color: var(--color-primary-600); font-weight: 700;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24"
                             stroke="currentColor" stroke-width="2" style="margin-right: 4px;">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                        Lihat Semua Event &rarr;
                    </a>
                </div>

                @if($upcomingItems->isEmpty())
                    <div class="flex flex-col items-center justify-center py-14 text-center">
                        <div class="w-12 h-12 rounded-xl bg-primary-50 flex items-center justify-center mb-4">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                 stroke-width="1.5" stroke="currentColor" class="w-6 h-6 text-primary-500">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                            </svg>
                        </div>
                        <p class="text-slate-600 font-semibold text-sm">Belum ada event atau jadwal aktif</p>
                        <p class="text-slate-400 text-xs mt-1">Buat event baru untuk mulai menerima peserta</p>
                    </div>
                @else
                    <div class="admin-table-container">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>NAMA EVENT &amp; JADWAL</th>
                                    <th>LOKASI / VENUE</th>
                                    <th>SLOT KUOTA</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($upcomingItems as $item)
                                    <tr>
                                        <td>
                                            <div class="event-info">
                                                <div class="event-date">
                                                    <span class="month">{{ $item['date_month'] }}</span>
                                                    <span class="day">{{ $item['date_day'] }}</span>
                                                </div>
                                                <div class="event-details">
                                                    <strong class="event-title">{{ $item['title'] }}</strong>
                                                    <span class="event-time">
                                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                  d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                        {{ $item['time_label'] }}
                                                        @if($item['type'] === 'schedule')
                                                            <span class="ml-1 text-xs text-slate-400">({{ !empty($item['is_recurring']) ? 'Rutin' : 'Sesi' }})</span>
                                                        @endif
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="event-location">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                                     viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                          d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                          d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                                </svg>
                                                {{ $item['location'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="event-quota">
                                                <div class="quota-text">
                                                    <strong>{{ $item['slots_filled'] }} / {{ $item['slots_total'] }}</strong>
                                                    <span class="quota-percentage"
                                                          style="color: {{ $item['is_full'] ? 'var(--color-danger-500)' : 'var(--color-primary-500)' }}">
                                                        {{ $item['is_full'] ? 'Penuh' : $item['percentage'] }}
                                                    </span>
                                                </div>
                                                <div class="quota-bar">
                                                    <div class="quota-fill"
                                                         style="width: {{ $item['percentage'] }};
                                                                background-color: {{ $item['is_full'] ? 'var(--color-danger-500)' : 'var(--color-primary-500)' }}">
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge"
                                                  style="background-color: {{ $item['status_color'] }}; color: var(--color-gray-800);">
                                                <span class="status-dot" style="background-color: {{ $item['status_dot_color'] }};"></span>
                                                {{ $item['status_label'] }}
                                            </span>
                                        </td>
                                        <td>
                                            @if(!empty($item['action_url']))
                                                <a href="{{ $item['action_url'] }}" class="btn btn--outline btn--sm"
                                                   style="border-color: var(--color-gray-300); color: var(--color-primary-600);">
                                                    Kelola
                                                </a>
                                            @else
                                                <button class="btn btn--outline btn--sm"
                                                        style="border-color: var(--color-gray-300); color: var(--color-primary-600);">
                                                    Kelola
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- RIGHT: Pending Approvals --}}
            <div class="admin-card admin-approvals">
                <div class="admin-card__header">
                    <div class="admin-card__title-group">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span class="status-dot" style="background-color: var(--color-primary-500);"></span>
                            <h2 class="admin-card__title">Permohonan Masuk</h2>
                            @if($pendingMembers->count() > 0)
                                <span class="badge badge--primary">{{ $pendingMembers->count() }} Baru</span>
                            @endif
                        </div>
                        <p class="admin-card__subtitle">
                            Pengguna yang mengajukan permintaan bergabung ke komunitas ini dan menunggu persetujuan.
                        </p>
                    </div>
                </div>

                @if($pendingMembers->isEmpty())
                    <div class="flex flex-col items-center justify-center py-10 text-center">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                 stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-emerald-500">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <p class="text-slate-600 font-semibold text-sm">Tidak ada permohonan</p>
                        <p class="text-slate-400 text-xs mt-1">Semua permintaan sudah diproses</p>
                    </div>
                @else
                    <div class="approval-list">
                        @foreach($pendingMembers as $member)
                            @php $applicant = $member->user; @endphp
                            @if($applicant)
                                <div class="approval-item">
                                    <div class="approval-user">
                                        @if($applicant->avatar)
                                            <img src="{{ \Illuminate\Support\Str::startsWith($applicant->avatar, ['http://', 'https://']) ? $applicant->avatar : \Illuminate\Support\Facades\Storage::url($applicant->avatar) }}"
                                                 alt="{{ $applicant->name }}"
                                                 class="approval-avatar"
                                                 onerror="this.style.display='none'">
                                        @else
                                            <div class="approval-avatar flex items-center justify-center
                                                        bg-gradient-to-br from-primary-400 to-primary-600
                                                        text-white font-bold text-xs">
                                                {{ strtoupper(substr($applicant->name, 0, 2)) }}
                                            </div>
                                        @endif
                                        <div class="approval-user-info">
                                            <strong class="approval-name">{{ $applicant->name }}</strong>
                                            <span class="approval-target">
                                                Daftar: {{ $member->joined_at?->diffForHumans() ?? '-' }}
                                            </span>
                                        </div>
                                        <div class="approval-stat">
                                            <span class="stat-label">Sport</span>
                                            <strong class="stat-value">{{ ucfirst($community->sport_category) }}</strong>
                                        </div>
                                    </div>
                                    <div class="approval-actions">
                                        <button class="btn btn--primary btn--sm approval-btn-accept">Terima</button>
                                        <button class="btn btn--white btn--sm approval-btn-reject"
                                                style="color: var(--color-primary-600);">Tolak</button>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    @if($pendingMembers->count() > 1)
                        <button class="btn btn--white btn--sm"
                                style="width: 100%; margin-top: 1rem; color: var(--color-primary-600); font-weight: 700;">
                            Terima Semua ({{ $pendingMembers->count() }})
                        </button>
                    @endif
                @endif

                <div class="tips-card">
                    <div class="tips-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="tips-content">
                        <strong>Tips Host</strong>
                        <p>Gunakan check-in berbasis QR pada jadwal rutin ber-streak, atau catat presensi manual Hadir / Tidak Hadir pada halaman detail event.</p>
                    </div>
                </div>
            </div>

        </div>
    @endif

@endsection
