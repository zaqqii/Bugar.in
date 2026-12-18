@extends('layouts.penyedia-komunitas')

@section('title', 'Statistik Komunitas - Penyedia Komunitas')

@section('content')
<div class="max-w-6xl mx-auto space-y-6" x-data="{ period: @js($selectedPeriod) }">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="min-w-0">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-primary-50 text-primary-700 border border-primary-200/80 text-xs font-bold tracking-wide uppercase mb-2">
                <span class="w-2 h-2 rounded-full bg-primary-500"></span>
                <span>Statistik &amp; Bagi Hasil</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight break-words">
                Statistik Komunitas
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Pantau kehadiran peserta, laporan terhadap komunitas, serta rincian pendapatan dari pembayaran event yang telah terkonfirmasi.
            </p>
        </div>

        <a href="{{ route('penyedia-komunitas.dashboard') }}"
           class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white hover:bg-primary-50 text-primary-700 border border-primary-200 text-xs font-bold transition shrink-0">
            &larr; Kembali ke Dashboard
        </a>
    </div>

    @if(! $community)
        {{-- Empty State: Komunitas Belum Tersedia --}}
        <div class="bg-white rounded-2xl border border-primary-200/80 p-8 sm:p-12 text-center shadow-xs space-y-3">
            <div class="w-14 h-14 rounded-2xl bg-primary-50 text-primary-600 flex items-center justify-center mx-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                </svg>
            </div>
            <h2 class="text-lg font-bold text-slate-900">Komunitas Belum Tersedia</h2>
            <p class="text-sm text-slate-500 max-w-md mx-auto">
                Lengkapi profil komunitas Anda terlebih dahulu untuk melihat statistik kegiatan, kehadiran peserta, dan pendapatan event.
            </p>
        </div>
    @else
        {{-- Filter Periode --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="text-sm font-bold text-slate-900">{{ $stats['community']['name'] }}</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Periode aktif:
                        <span class="font-semibold text-primary-700">{{ $stats['period']['label'] }}</span>
                        @if($stats['period']['start_date'] || $stats['period']['end_date'])
                            <span class="font-mono text-slate-500">
                                ({{ $stats['period']['start_date'] ?? '...' }} s/d {{ $stats['period']['end_date'] ?? '...' }})
                            </span>
                        @endif
                    </p>
                </div>
            </div>

            @if($filterError)
                <div role="alert" class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                    {{ $filterError }}
                </div>
            @endif

            <form method="GET" action="{{ route('penyedia-komunitas.statistik.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <div>
                    <label for="period" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        Periode
                    </label>
                    <select id="period"
                            name="period"
                            x-model="period"
                            class="w-full rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-sm text-slate-800 focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                        @foreach($periodOptions as $key => $label)
                            <option value="{{ $key }}" @selected($selectedPeriod === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="period === 'custom'" x-cloak>
                    <label for="start_date" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        Tanggal Mulai
                    </label>
                    <input id="start_date"
                           type="date"
                           name="start_date"
                           value="{{ $startDate }}"
                           class="w-full rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-sm text-slate-800 focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>

                <div x-show="period === 'custom'" x-cloak>
                    <label for="end_date" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        Tanggal Akhir
                    </label>
                    <input id="end_date"
                           type="date"
                           name="end_date"
                           value="{{ $endDate }}"
                           class="w-full rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-sm text-slate-800 focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit"
                            class="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        Terapkan Filter
                    </button>
                    @if($selectedPeriod !== \App\Services\ProviderStatsService::PERIOD_ALL)
                        <a href="{{ route('penyedia-komunitas.statistik.index') }}"
                           class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        @if(! $hasAnyData)
            {{-- Empty State: Belum Ada Data pada Periode Terpilih --}}
            <div class="bg-white rounded-2xl border border-primary-200/70 p-8 sm:p-12 text-center shadow-xs space-y-4">
                <div class="w-14 h-14 rounded-2xl bg-primary-50 text-primary-600 flex items-center justify-center mx-auto">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                    </svg>
                </div>
                <div class="space-y-1">
                    <h2 class="text-lg font-bold text-slate-900">Belum Ada Data Statistik</h2>
                    <p class="text-sm text-slate-500 max-w-md mx-auto">
                        Belum ada event, kehadiran peserta, transaksi pembayaran disetujui, maupun laporan komunitas pada periode <strong>{{ $stats['period']['label'] }}</strong>.
                    </p>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-3 pt-1">
                    <a href="{{ route('penyedia-komunitas.events.create') }}"
                       class="px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-bold shadow-xs transition">
                        + Buat Event Pertama
                    </a>
                    @if($selectedPeriod !== \App\Services\ProviderStatsService::PERIOD_ALL)
                        <a href="{{ route('penyedia-komunitas.statistik.index') }}"
                           class="px-4 py-2.5 rounded-xl bg-primary-50 hover:bg-primary-100 text-primary-700 text-xs font-bold transition">
                            Lihat Semua Waktu
                        </a>
                    @endif
                </div>
            </div>
        @else
            {{-- Editorial Asymmetric Summary Grid --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

<<<<<<< Updated upstream
                {{-- Hero Card: Pendapatan Event Terkonfirmasi --}}
                <div class="lg:col-span-2 rounded-2xl bg-gradient-to-br from-rose-600 via-rose-600 to-rose-700 text-white p-5 sm:p-6 shadow-md flex flex-col justify-between gap-5">
=======
                {{-- Hero Card: Pendapatan & Bagi Hasil 10%/90% --}}
                <div class="lg:col-span-2 rounded-2xl bg-gradient-to-br from-primary-600 via-primary-600 to-primary-700 text-white p-5 sm:p-6 shadow-md flex flex-col justify-between gap-5">
>>>>>>> Stashed changes
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/15 text-primary-50 text-[11px] font-bold uppercase tracking-wider">
                                Pendapatan Event Aktif
                            </span>
                            <div class="text-3xl sm:text-4xl font-extrabold tracking-tight mt-2 break-words">
                                Rp {{ number_format($stats['summary']['gross_revenue'], 0, ',', '.') }}
                            </div>
                            <p class="text-xs text-primary-100 mt-1">
                                Pendapatan kotor dari <strong>{{ number_format($stats['summary']['approved_payments_count']) }}</strong> pembayaran disetujui (berdasarkan nominal snapshot pembayaran).
                            </p>
                        </div>
                        <div class="w-11 h-11 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                            </svg>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="rounded-xl bg-white/15 backdrop-blur-xs p-3.5 border border-white/15">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-primary-100">
                                Bagian Penyedia (90%)
                            </div>
                            <div class="text-xl sm:text-2xl font-extrabold text-white mt-1">
                                Rp {{ number_format($stats['summary']['provider_share'], 0, ',', '.') }}
                            </div>
                            <div class="text-[11px] text-primary-100/90 mt-0.5">Estimasi hak bersih penyedia</div>
                        </div>

                        <div class="rounded-xl bg-slate-950/20 backdrop-blur-xs p-3.5 border border-white/15">
<<<<<<< Updated upstream
                            <div class="text-[11px] font-bold uppercase tracking-wider text-rose-100">
                                Pendapatan Bersih Penyedia (100%)
=======
                            <div class="text-[11px] font-bold uppercase tracking-wider text-primary-100">
                                Bagian Platform (10%)
>>>>>>> Stashed changes
                            </div>
                            <div class="text-xl sm:text-2xl font-extrabold text-white mt-1">
                                Rp {{ number_format($stats['summary']['platform_share'], 0, ',', '.') }}
                            </div>
                            <div class="text-[11px] text-primary-100/90 mt-0.5">Dibulatkan ke rupiah penuh</div>
                        </div>
                    </div>

<<<<<<< Updated upstream
                    <div class="rounded-xl bg-white/10 border border-white/15 px-3.5 py-2.5 text-xs text-rose-50 leading-relaxed">
                        <strong>Catatan Pendapatan:</strong> {{ $stats['summary']['revenue_note'] }} Seluruh pembayaran event yang telah dikonfirmasi masuk 100% ke pendapatan penyedia.
=======
                    <div class="rounded-xl bg-white/10 border border-white/15 px-3.5 py-2.5 text-xs text-primary-50 leading-relaxed">
                        <strong>Catatan Bagi Hasil:</strong> {{ $stats['summary']['revenue_note'] }} Pembayar mentransfer langsung ke rekening/QRIS penyedia, sehingga penagihan bagian platform 10% dilakukan di luar sistem.
>>>>>>> Stashed changes
                    </div>
                </div>

                {{-- Side Tiles: Kehadiran & Laporan --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-4">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-3">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Kehadiran Peserta</span>
                            <span class="w-9 h-9 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                        </div>
                        <div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-3xl font-extrabold text-slate-900">{{ number_format($stats['summary']['attended_count']) }}</span>
                                <span class="text-xs font-semibold text-slate-500">peserta hadir</span>
                            </div>
                            <p class="text-xs text-slate-500 mt-1">
                                Dari <strong class="text-slate-700">{{ number_format($stats['summary']['registrants_count']) }}</strong> pendaftar pada <strong class="text-slate-700">{{ number_format($stats['summary']['events_count']) }}</strong> event.
                            </p>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-3">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Laporan Komunitas</span>
                            <span class="w-9 h-9 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                </svg>
                            </span>
                        </div>
                        <div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-3xl font-extrabold text-slate-900">{{ number_format($stats['summary']['reports_count']) }}</span>
                                <span class="text-xs font-semibold text-slate-500">laporan</span>
                            </div>
                            <p class="text-xs text-slate-500 mt-1">
                                Total laporan yang ditujukan terhadap komunitas Anda pada periode terpilih.
                            </p>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Catatan Terpisah Event Dibatalkan dengan Pembayaran Disetujui (K3) --}}
            @if($stats['cancelled_events']['events_count'] > 0)
                <div class="rounded-2xl bg-amber-50 border border-amber-200 p-5 shadow-xs space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold uppercase tracking-wider">
                                Catatan Terpisah &bull; Event Dibatalkan
                            </div>
                            <h2 class="text-base font-bold text-slate-900">
                                Pembayaran Disetujui pada Event yang Dibatalkan
                            </h2>
                            <p class="text-xs text-amber-900/90 leading-relaxed">
                                {{ $stats['cancelled_events']['note'] }}
                            </p>
                        </div>
                        <div class="shrink-0 text-left sm:text-right">
                            <div class="text-xs text-amber-800 font-semibold">Total Pembayaran Event Batal</div>
                            <div class="text-xl font-extrabold text-amber-950">
                                Rp {{ number_format($stats['cancelled_events']['gross_revenue'], 0, ',', '.') }}
                            </div>
                            <div class="text-[11px] text-amber-800">
                                {{ number_format($stats['cancelled_events']['approved_payments_count']) }} pembayaran pada {{ number_format($stats['cancelled_events']['events_count']) }} event
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-amber-200/80 bg-white">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-amber-50/70 border-b border-amber-200/80 text-amber-900 uppercase tracking-wider text-[10px] font-bold">
                                    <th class="py-2.5 px-4">Event Dibatalkan</th>
                                    <th class="py-2.5 px-4 text-right">Pembayaran Disetujui</th>
                                    <th class="py-2.5 px-4 text-right">Nominal Kotor</th>
                                    <th class="py-2.5 px-4 text-right">Bagian Platform (10%)</th>
                                    <th class="py-2.5 px-4 text-right">Bagian Penyedia (90%)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-amber-100">
                                @foreach($stats['cancelled_events']['items'] as $cancelledItem)
                                    <tr>
                                        <td class="py-3 px-4">
                                            <div class="font-bold text-slate-900">{{ $cancelledItem['title'] }}</div>
                                            @if($cancelledItem['event_date'])
                                                <div class="text-[11px] text-slate-500 font-mono">{{ $cancelledItem['event_date'] }}</div>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-right font-mono font-semibold text-slate-700">
                                            {{ number_format($cancelledItem['approved_payments_count']) }}
                                        </td>
                                        <td class="py-3 px-4 text-right font-mono font-bold text-slate-900">
                                            Rp {{ number_format($cancelledItem['gross_revenue'], 0, ',', '.') }}
                                        </td>
                                        <td class="py-3 px-4 text-right font-mono text-slate-700">
                                            Rp {{ number_format($cancelledItem['platform_share'], 0, ',', '.') }}
                                        </td>
                                        <td class="py-3 px-4 text-right font-mono text-slate-700">
                                            Rp {{ number_format($cancelledItem['provider_share'], 0, ',', '.') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Rincian Statistik per Event --}}
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Rincian Statistik per Event</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Ringkasan peserta, kehadiran, dan bagi hasil berdasarkan pembayaran yang telah disetujui.
                        </p>
                    </div>
                    <span class="px-3 py-1 rounded-full bg-primary-50 text-primary-700 border border-primary-200/80 text-xs font-bold w-fit">
                        {{ count($stats['events']) }} Event
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px] font-bold">
                                <th class="py-3 px-4">Event</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-right">Pendaftar</th>
                                <th class="py-3 px-4 text-right">Hadir</th>
                                <th class="py-3 px-4 text-right">Bayar Disetujui</th>
                                <th class="py-3 px-4 text-right">Pendapatan Kotor</th>
                                <th class="py-3 px-4 text-right">Platform (10%)</th>
                                <th class="py-3 px-4 text-right">Penyedia (90%)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($stats['events'] as $eventRow)
                                <tr class="hover:bg-primary-50/30 transition-colors">
                                    <td class="py-3.5 px-4 min-w-[180px]">
                                        <div class="font-bold text-slate-900 break-words">{{ $eventRow['title'] }}</div>
                                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                                            {{ $eventRow['event_date'] ?? 'Tanggal belum diatur' }}
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        @if($eventRow['is_cancelled'])
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                {{ $eventStatusLabels[$eventRow['status']] ?? 'Dibatalkan' }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-primary-50 text-primary-700 border border-primary-200/70">
                                                {{ $eventStatusLabels[$eventRow['status']] ?? ucfirst($eventRow['status']) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono font-semibold text-slate-700">
                                        {{ number_format($eventRow['registrants_count']) }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono font-semibold text-emerald-700">
                                        {{ number_format($eventRow['attended_count']) }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono text-slate-700">
                                        {{ number_format($eventRow['approved_payments_count']) }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                        Rp {{ number_format($eventRow['gross_revenue'], 0, ',', '.') }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono text-slate-600 whitespace-nowrap">
                                        Rp {{ number_format($eventRow['platform_share'], 0, ',', '.') }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono font-bold text-primary-700 whitespace-nowrap">
                                        Rp {{ number_format($eventRow['provider_share'], 0, ',', '.') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="py-8 px-4 text-center text-slate-500">
                                        Belum ada rincian event pada periode ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif

</div>
@endsection
