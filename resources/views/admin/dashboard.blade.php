@extends('layouts.admin')

@section('title', 'Dashboard Analitik — Bugar.in Console Ops')

@section('content')
@php
    $totalCommunitiesSafe = max(1, (int) $stats['total_communities']);
    $verifiedPct = round(($stats['verified_communities'] / $totalCommunitiesSafe) * 100);
    $pendingPct = round(($stats['pending_verifications'] / $totalCommunitiesSafe) * 100);
    $rejectedPct = max(0, 100 - $verifiedPct - $pendingPct);

    $activeCommunityPct = round(($stats['active_communities'] / $totalCommunitiesSafe) * 100);
    $totalUsersSafe = max(1, (int) $stats['total_users']);
    $activeUsersPct = round(($stats['active_users'] / $totalUsersSafe) * 100);

    $reportsTotalSafe = max(1, (int) $stats['reports_total']);
    $reportsResolvedPct = round(($stats['reports_resolved'] / $reportsTotalSafe) * 100);
@endphp

<div class="space-y-8">

    {{-- 1. Hero Header Console Banner --}}
    <div class="relative overflow-hidden rounded-3xl border border-slate-800 bg-gradient-to-r from-slate-900 via-slate-900/90 to-blue-950/40 p-6 sm:p-8 shadow-xl">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/20 text-blue-400 text-xs font-bold mb-3 shadow-2xs">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Dashboard Analitik &bull; Platform Operations</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight leading-tight">
                    Selamat bertugas, {{ auth()->user()->name ?? 'Administrator' }}
                </h1>
                <p class="text-xs sm:text-sm text-slate-400 mt-1.5 max-w-2xl leading-relaxed">
                    Pantau tren pertumbuhan pengguna, performa komunitas olahraga, rasio verifikasi, serta jejak audit administratif Bugar.in secara real-time.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 shrink-0 md:justify-end">
                <a href="{{ route('admin.verifications.index') }}" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-md shadow-blue-500/20 transition-all inline-flex items-center gap-2 whitespace-nowrap">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Verifikasi</span>
                </a>
                <a href="{{ route('admin.communities.index') }}" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white font-semibold text-xs border border-slate-700 transition-all inline-flex items-center gap-2 whitespace-nowrap">
                    <span>Kelola Komunitas</span>
                </a>
            </div>
        </div>
    </div>

    {{-- 2. KPI / Platform Metrics Tiles --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
        {{-- Card 1: Pengguna Aktif --}}
        <a href="{{ route('admin.users.index') }}" class="group p-5 rounded-2xl bg-slate-900 border border-slate-800 shadow-sm hover:border-blue-500/40 transition-all block">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pengguna Aktif</span>
                <div class="w-9 h-9 rounded-xl bg-blue-500/10 text-blue-400 border border-blue-500/20 flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                    </svg>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-white tracking-tight">
                {{ number_format($stats['total_users']) }}
            </div>
            <div class="mt-2 flex items-center gap-2 text-xs text-slate-400">
                <span class="text-emerald-400 font-bold font-mono">+{{ $stats['new_users_this_month'] }}</span>
                <span>pendaftar baru bulan ini</span>
            </div>
        </a>

        {{-- Card 2: Total Komunitas --}}
        <a href="{{ route('admin.communities.index') }}" class="group p-5 rounded-2xl bg-slate-900 border border-slate-800 shadow-sm hover:border-cyan-500/40 transition-all block">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Komunitas</span>
                <div class="w-9 h-9 rounded-xl bg-cyan-500/10 text-cyan-400 border border-cyan-500/20 flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                    </svg>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-white tracking-tight">
                {{ number_format($stats['total_communities']) }}
            </div>
            <div class="mt-2 flex items-center justify-between text-xs">
                <span class="text-emerald-400 font-semibold">{{ $stats['verified_communities'] }} Terverifikasi</span>
                @if($stats['pending_verifications'] > 0)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                        {{ $stats['pending_verifications'] }} Menunggu
                    </span>
                @else
                    <span class="text-slate-400">0 Pending</span>
                @endif
            </div>
        </a>

        {{-- Card 3: Event Olahraga --}}
        <a href="{{ route('admin.events.index') }}" class="group p-5 rounded-2xl bg-slate-900 border border-slate-800 shadow-sm hover:border-orange-500/40 transition-all block">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Event Olahraga</span>
                <div class="w-9 h-9 rounded-xl bg-orange-500/10 text-orange-400 border border-orange-500/20 flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.004 0A6.75 6.75 0 0015 7.5V6a2.25 2.25 0 00-2.25-2.25h-1.5A2.25 2.25 0 009 6v1.5a6.75 6.75 0 002.625 5.375" />
                    </svg>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-white tracking-tight">
                {{ number_format($stats['total_events']) }}
            </div>
            <div class="mt-2 flex items-center gap-2 text-xs text-slate-400">
                <span class="text-orange-400 font-bold font-mono">{{ $stats['active_events'] }}</span>
                <span>event aktif / terbuka</span>
            </div>
        </a>

        {{-- Card 4: Partisipasi Sesi --}}
        <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 shadow-sm hover:border-slate-700 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Partisipasi Sesi</span>
                <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" />
                    </svg>
                </div>
            </div>
            <div class="text-3xl font-extrabold text-white tracking-tight">
                {{ number_format($stats['total_participations']) }}
            </div>
            <div class="mt-2 flex items-center gap-2 text-xs text-slate-400">
                <span class="text-slate-300 font-semibold font-mono">{{ $stats['total_schedules'] }}</span>
                <span>sesi jadwal latihan aktif</span>
            </div>
        </div>
    </div>

    {{-- 3. Dashboard Analitik: Tren Pertumbuhan 6 Bulan Terakhir (Interactive) --}}
    <section
        x-data="{
            metric: 'users',
            series: @js($monthlyAnalytics),
            meta: {
                users: { label: 'Pengguna Baru', unit: 'akun', barClass: 'from-blue-600 to-cyan-400', textClass: 'text-blue-400' },
                communities: { label: 'Komunitas Baru', unit: 'klub', barClass: 'from-cyan-600 to-emerald-400', textClass: 'text-cyan-400' },
                participations: { label: 'Partisipasi Sesi', unit: 'peserta', barClass: 'from-emerald-600 to-teal-400', textClass: 'text-emerald-400' },
                events: { label: 'Event Dibuat', unit: 'event', barClass: 'from-orange-600 to-amber-400', textClass: 'text-orange-400' }
            },
            get maxVal() {
                const vals = this.series.map(item => Number(item[this.metric] || 0));
                return Math.max(1, ...vals);
            },
            get totalVal() {
                return this.series.reduce((sum, item) => sum + Number(item[this.metric] || 0), 0);
            },
            get latestVal() {
                return this.series.length ? Number(this.series[this.series.length - 1][this.metric] || 0) : 0;
            },
            barHeight(val) {
                const n = Number(val || 0);
                if (n <= 0) return 6;
                return Math.max(14, Math.round((n / this.maxVal) * 100));
            }
        }"
        class="p-6 rounded-3xl bg-slate-900 border border-slate-800 shadow-xl space-y-6">

        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-slate-800">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="w-2.5 h-2.5 rounded-full bg-blue-500"></span>
                    <h2 class="text-base sm:text-lg font-extrabold text-white tracking-tight">Analitik Pertumbuhan Platform (6 Bulan Terakhir)</h2>
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    Pantau pergerakan bulanan pendaftar baru, pertumbuhan komunitas, event, dan partisipasi peserta.
                </p>
            </div>

            <div class="inline-flex flex-wrap rounded-xl bg-slate-950 p-1 border border-slate-800 text-xs gap-1 self-start lg:self-auto">
                <button type="button" @click="metric = 'users'"
                        :class="metric === 'users' ? 'bg-blue-600 text-white font-bold shadow-xs' : 'text-slate-400 hover:text-white'"
                        class="px-3 py-1.5 rounded-lg transition-all cursor-pointer">
                    Pengguna
                </button>
                <button type="button" @click="metric = 'communities'"
                        :class="metric === 'communities' ? 'bg-cyan-600 text-white font-bold shadow-xs' : 'text-slate-400 hover:text-white'"
                        class="px-3 py-1.5 rounded-lg transition-all cursor-pointer">
                    Komunitas
                </button>
                <button type="button" @click="metric = 'participations'"
                        :class="metric === 'participations' ? 'bg-emerald-600 text-white font-bold shadow-xs' : 'text-slate-400 hover:text-white'"
                        class="px-3 py-1.5 rounded-lg transition-all cursor-pointer">
                    Partisipasi
                </button>
                <button type="button" @click="metric = 'events'"
                        :class="metric === 'events' ? 'bg-orange-600 text-white font-bold shadow-xs' : 'text-slate-400 hover:text-white'"
                        class="px-3 py-1.5 rounded-lg transition-all cursor-pointer">
                    Event
                </button>
            </div>
        </div>

        {{-- Ringkasan Angka Metrik Aktif --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Metrik Dipilih</div>
                <div class="text-base font-extrabold mt-1" :class="meta[metric].textClass" x-text="meta[metric].label"></div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Total 6 Bulan Terakhir</div>
                <div class="text-xl font-extrabold text-white mt-0.5 font-mono">
                    <span x-text="totalVal.toLocaleString('id-ID')"></span>
                    <span class="text-xs font-sans font-medium text-slate-400" x-text="meta[metric].unit"></span>
                </div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Capaian Bulan Ini</div>
                <div class="text-xl font-extrabold text-white mt-0.5 font-mono">
                    <span x-text="latestVal.toLocaleString('id-ID')"></span>
                    <span class="text-xs font-sans font-medium text-slate-400" x-text="meta[metric].unit"></span>
                </div>
            </div>
        </div>

        {{-- Bar Chart 6 Bulan --}}
        <div class="rounded-2xl bg-slate-950/50 border border-slate-800/80 p-5">
            <div class="grid grid-cols-6 gap-3 sm:gap-5 items-end h-52 pt-6">
                <template x-for="item in series" :key="item.label">
                    <div class="flex flex-col items-center h-full justify-end gap-2 group">
                        <span class="text-xs font-mono font-bold text-slate-300 group-hover:text-white transition-colors"
                              x-text="Number(item[metric] || 0).toLocaleString('id-ID')"></span>
                        <div class="w-full max-w-[48px] flex-1 flex items-end bg-slate-900/90 rounded-xl p-1 border border-slate-800/70">
                            <div class="w-full rounded-lg bg-gradient-to-t transition-all duration-500 ease-out"
                                 :class="meta[metric].barClass"
                                 :style="{ height: barHeight(item[metric]) + '%' }"
                                 :title="item.label + ': ' + (item[metric] || 0) + ' ' + meta[metric].unit"></div>
                        </div>
                        <span class="text-[11px] font-semibold text-slate-400 truncate max-w-full" x-text="item.short"></span>
                    </div>
                </template>
            </div>
        </div>
    </section>

    {{-- 4. Grid Dua Kolom Analitik: Kesehatan Platform & Kategori Cabor Terpopuler --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        {{-- Kolom Kiri: Kesehatan Operasional & Rasio Verifikasi (7 Kolom) --}}
        <div class="lg:col-span-7 p-6 rounded-3xl bg-slate-900 border border-slate-800 shadow-xl space-y-5">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
                    <h3 class="text-sm sm:text-base font-bold text-white tracking-tight">Kesehatan Ekosistem &amp; Moderasi</h3>
                </div>
                <span class="text-xs font-mono text-slate-400">Live Ratio</span>
            </div>

            {{-- Distribusi Verifikasi Komunitas --}}
            <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-200">Rasio Verifikasi Komunitas</span>
                    <a href="{{ route('admin.verifications.index') }}" class="text-[11px] font-semibold text-blue-400 hover:text-blue-300 transition-colors">
                        Buka Verifikasi &rarr;
                    </a>
                </div>
                <div class="w-full h-3 rounded-full bg-slate-800 overflow-hidden flex">
                    <div class="h-full bg-emerald-500" style="width: {{ $verifiedPct }}%" title="Terverifikasi: {{ $stats['verified_communities'] }}"></div>
                    <div class="h-full bg-amber-400" style="width: {{ $pendingPct }}%" title="Menunggu: {{ $stats['pending_verifications'] }}"></div>
                    <div class="h-full bg-rose-500" style="width: {{ $rejectedPct }}%" title="Ditolak/Dicabut: {{ $stats['rejected_or_revoked_communities'] }}"></div>
                </div>
                <div class="grid grid-cols-3 gap-2 text-[11px]">
                    <div class="flex items-center gap-1.5 text-slate-300">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Verified: <strong class="text-white font-mono">{{ $stats['verified_communities'] }}</strong></span>
                    </div>
                    <div class="flex items-center gap-1.5 text-slate-300">
                        <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                        <span>Pending: <strong class="text-white font-mono">{{ $stats['pending_verifications'] }}</strong></span>
                    </div>
                    <div class="flex items-center gap-1.5 text-slate-300">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        <span>Lainnya: <strong class="text-white font-mono">{{ $stats['rejected_or_revoked_communities'] }}</strong></span>
                    </div>
                </div>
            </div>

            {{-- Kartu Metrik Operasional 3 Kolom --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80 space-y-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Komunitas Aktif</span>
                    <div class="text-xl font-extrabold text-emerald-400 font-mono">{{ $activeCommunityPct }}%</div>
                    <p class="text-[11px] text-slate-400">
                        {{ $stats['active_communities'] }} aktif &bull; {{ $stats['suspended_communities'] }} ditangguhkan
                    </p>
                </div>

                <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80 space-y-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Akun Pengguna Aktif</span>
                    <div class="text-xl font-extrabold text-blue-400 font-mono">{{ $activeUsersPct }}%</div>
                    <p class="text-[11px] text-slate-400">
                        {{ $stats['active_users'] }} aktif &bull; {{ $stats['suspended_users'] }} ditangguhkan
                    </p>
                </div>

                <a href="{{ route('admin.reports.index') }}" class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800/80 hover:border-rose-500/40 transition-all space-y-1 block">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Penyelesaian Laporan</span>
                    <div class="text-xl font-extrabold {{ $stats['reports_pending'] > 0 ? 'text-amber-400' : 'text-emerald-400' }} font-mono">
                        {{ $stats['reports_total'] > 0 ? $reportsResolvedPct . '%' : '100%' }}
                    </div>
                    <p class="text-[11px] text-slate-400">
                        {{ $stats['reports_pending'] }} menunggu &bull; {{ $stats['reports_resolved'] }} selesai
                    </p>
                </a>
            </div>
        </div>

        {{-- Kolom Kanan: Kategori Cabor Terpopuler (Dipertahankan — 5 Kolom) --}}
        <div class="lg:col-span-5 p-6 rounded-3xl bg-slate-900 border border-slate-800 shadow-xl space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <h3 class="text-sm sm:text-base font-bold text-white tracking-tight">Kategori Cabor Terpopuler</h3>
                </div>
                <span class="text-xs font-mono text-slate-400">Komunitas</span>
            </div>

            <div class="space-y-3.5">
                @php
                    $maxSportCount = $sportDistribution->max('count') ?: 1;
                @endphp
                @forelse($sportDistribution as $sp)
                    @php
                        $percentage = round(($sp->count / $maxSportCount) * 100);
                    @endphp
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-bold text-slate-200 capitalize">{{ $sp->sport_category }}</span>
                            <span class="font-mono text-slate-400">{{ $sp->count }} klub</span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-800 overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r from-blue-500 to-cyan-400"
                                 style="width: {{ $percentage }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-slate-400">Belum ada data cabang olahraga.</div>
                @endforelse
            </div>
        </div>

    </div>

    {{-- 5. Audit Log & Recent Activity Panel (Dipertahankan — AD-07 SPA / AJAX) --}}
    <section id="recent-activity"
             x-data="{
                 filterAction: 'all',
                 isLoading: false,
                 async fetchLogs(url = null) {
                     this.isLoading = true;
                     const targetUrl = new URL(url || '{{ route('admin.audit-logs.recent-activity') }}', window.location.origin);
                     if (this.filterAction !== 'all') {
                         targetUrl.searchParams.set('action', this.filterAction);
                     }
                     try {
                         const response = await fetch(targetUrl, {
                             headers: {
                                 'X-Requested-With': 'XMLHttpRequest',
                                 'Accept': 'text/html'
                             }
                         });
                         if (response.ok) {
                             const html = await response.text();
                             this.$refs.logContainer.innerHTML = html;
                         }
                     } catch (e) {
                         console.error('Gagal mengambil data log audit:', e);
                     } finally {
                         this.isLoading = false;
                     }
                 }
             }"
             class="p-5 sm:p-6 rounded-3xl bg-slate-900 border border-slate-800 shadow-xl space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-800">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="w-2.5 h-2.5 rounded-full bg-cyan-400 animate-pulse"></span>
                    <h2 class="text-base sm:text-lg font-extrabold text-white tracking-tight">Aktivitas dan log audit terbaru</h2>
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    Jejak rekaman aktivitas administratif terkini pada platform Bugar.in.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                {{-- Filter Kategori Aksi Cepat (SPA / AJAX) --}}
                <div class="inline-flex rounded-xl bg-slate-950 p-1 border border-slate-800 text-xs">
                    <button type="button"
                            @click="filterAction = 'all'; fetchLogs()"
                            :class="filterAction === 'all' ? 'bg-cyan-600 text-white shadow-xs font-bold' : 'text-slate-400 hover:text-white'"
                            class="px-2.5 py-1 rounded-lg transition-all cursor-pointer">
                        Semua
                    </button>
                    <button type="button"
                            @click="filterAction = 'community'; fetchLogs()"
                            :class="filterAction === 'community' ? 'bg-cyan-600 text-white shadow-xs font-bold' : 'text-slate-400 hover:text-white'"
                            class="px-2.5 py-1 rounded-lg transition-all cursor-pointer">
                        Komunitas
                    </button>
                    <button type="button"
                            @click="filterAction = 'report'; fetchLogs()"
                            :class="filterAction === 'report' ? 'bg-cyan-600 text-white shadow-xs font-bold' : 'text-slate-400 hover:text-white'"
                            class="px-2.5 py-1 rounded-lg transition-all cursor-pointer">
                        Laporan
                    </button>
                    <button type="button"
                            @click="filterAction = 'user'; fetchLogs()"
                            :class="filterAction === 'user' ? 'bg-cyan-600 text-white shadow-xs font-bold' : 'text-slate-400 hover:text-white'"
                            class="px-2.5 py-1 rounded-lg transition-all cursor-pointer">
                        Pengguna
                    </button>
                </div>

                <a href="{{ route('admin.audit-logs.index') }}"
                   class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold border border-slate-700 transition-all inline-flex items-center gap-1.5">
                    <span>Lihat log lengkap</span>
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                    </svg>
                </a>
            </div>
        </div>

        {{-- Log Container dengan Animasi Loading --}}
        <div class="relative min-h-[160px]">
            <div x-show="isLoading"
                 class="absolute inset-0 bg-slate-900/70 backdrop-blur-2xs rounded-2xl flex items-center justify-center z-10"
                 style="display: none;">
                <div class="flex items-center gap-2 text-xs font-mono text-cyan-400">
                    <svg class="animate-spin h-4 w-4 text-cyan-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Memperbarui data...</span>
                </div>
            </div>

            <div x-ref="logContainer" class="space-y-2.5">
                @include('admin.audit-logs._list', ['auditLogs' => $auditLogs])
            </div>
        </div>
    </section>

</div>
@endsection
