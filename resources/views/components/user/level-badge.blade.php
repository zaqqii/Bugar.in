{{--
    Komponen: x-user.level-badge
    Menerima:
      - $progress  : array hasil UserLevelService::progress($user)
      - $size      : 'full' (default) | 'compact'
    Komponen hanya membaca kunci $progress dan config('points.levels').
    Tidak ada query database dan tidak ada logika aturan bisnis di sini.
    Semua nilai tepi (total 0, tepat pada batas, level 5, kunci null/hilang) ditangani.
--}}
@props([
    'progress' => [],
    'size'     => 'full',
])

@php
    // --- Baca kunci progress dengan fallback aman ---
    $level       = (int)   ($progress['level']               ?? 1);
    $name        = (string)($progress['name']                ?? ($progress['nama'] ?? 'Pemula'));
    $totalPoints = (int)   ($progress['total_points']        ?? 0);
    $pointsToNext= (int)   ($progress['points_to_next']      ?? $progress['points_to_next_level'] ?? 0);
    $progressPct = (int)   ($progress['progress_percentage'] ?? $progress['persen_progres'] ?? 0);
    $isMax       = (bool)  ($progress['is_max']              ?? false);
    $nextLevel   = $isMax ? null : ($progress['next_level'] ?? $progress['level_berikutnya'] ?? null);

    // Clamp nilai agar selalu valid untuk tampilan
    $progressPct = max(0, min(100, $progressPct));

    // Ambil nama level berikutnya dari config (tidak hardcode)
    $levelsConfig     = config('points.levels', [
        1 => ['name' => 'Pemula',      'min_points' => 0,    'max_points' => 199],
        2 => ['name' => 'Aktif',       'min_points' => 200,  'max_points' => 499],
        3 => ['name' => 'Konsisten',   'min_points' => 500,  'max_points' => 999],
        4 => ['name' => 'Berkembang',  'min_points' => 1000, 'max_points' => 1999],
        5 => ['name' => 'All-Rounder', 'min_points' => 2000, 'max_points' => null],
    ]);
    $nextLevelName    = ($nextLevel && isset($levelsConfig[$nextLevel]))
                        ? $levelsConfig[$nextLevel]['name']
                        : null;

    // Teks label badge
    $badgeLabel = 'Level ' . $level . ' · ' . $name;
    if ($isMax) {
        $badgeLabel .= ' · Level maksimum';
    }

    // Teks progres
    $totalPointsFormatted = number_format($totalPoints, 0, ',', '.');
@endphp

@if($size === 'compact')
    {{-- ============================================================
         VARIANT COMPACT — satu baris badge + bar mini
         ============================================================ --}}
    <div class="flex flex-col gap-2 w-full">
        {{-- Badge level --}}
        <div class="flex items-center gap-2 flex-wrap">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-gradient-to-r from-blue-600 to-cyan-500 px-3 py-1 text-xs font-bold text-white shadow-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                </svg>
                {{ $badgeLabel }}
            </span>
            <span class="text-xs font-semibold text-slate-600">{{ $totalPointsFormatted }} Poin Gerak</span>
        </div>

        {{-- Progress bar --}}
        <div class="h-1.5 overflow-hidden rounded-full bg-slate-200/70 w-full">
            <div
                class="h-full rounded-full bg-gradient-to-r from-lime-500 to-lime-400 transition-all duration-700"
                style="width: {{ $progressPct }}%"
                aria-valuenow="{{ $progressPct }}"
                aria-valuemin="0"
                aria-valuemax="100"
            ></div>
        </div>

        {{-- Teks progres --}}
        @if($isMax)
            <p class="text-[11px] text-lime-700 font-semibold inline-flex items-center gap-1">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-lime-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172"/>
                </svg>
                <span>Kamu sudah di level tertinggi</span>
            </p>
        @elseif($nextLevel && $nextLevelName)
            <p class="text-[11px] text-slate-500">{{ number_format($pointsToNext, 0, ',', '.') }} poin lagi menuju Level {{ $nextLevel }} ({{ $nextLevelName }})</p>
        @endif
    </div>

@else
    {{-- ============================================================
         VARIANT FULL — kartu lengkap dengan header, bar, dan teks
         ============================================================ --}}
    <div class="glass-card rounded-2xl border border-cyan-100 bg-gradient-to-r from-white via-blue-50/70 to-cyan-50/80 p-5 sm:p-6">

        {{-- Header: Badge Level + Total Poin --}}
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex flex-col gap-1 min-w-0">
                {{-- Label kecil --}}
                <p class="text-xs font-bold uppercase tracking-wide text-cyan-700">Level Pengguna</p>

                {{-- Badge nama level --}}
                <span class="inline-flex items-center gap-1.5 self-start rounded-full bg-gradient-to-r from-blue-600 to-cyan-500 px-3.5 py-1.5 text-sm font-extrabold text-white shadow-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 opacity-80 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                    </svg>
                    {{ $badgeLabel }}
                </span>
            </div>

            {{-- Total Poin Gerak --}}
            <div class="rounded-full bg-white px-4 py-2 shadow-sm border border-blue-100 flex items-center gap-2 shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-lime-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                <span class="text-sm font-extrabold text-slate-800">{{ $totalPointsFormatted }}</span>
                <span class="text-xs font-bold text-lime-600">Poin Gerak</span>
            </div>
        </div>

        {{-- Progress bar lime --}}
        <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-white/70 shadow-inner">
            <div
                class="h-full rounded-full bg-gradient-to-r from-lime-500 to-lime-400 transition-all duration-700"
                style="width: {{ $progressPct }}%"
                aria-valuenow="{{ $progressPct }}"
                aria-valuemin="0"
                aria-valuemax="100"
            ></div>
        </div>

        {{-- Teks status progres --}}
        <div class="mt-2.5">
            @if($isMax)
                <p class="text-sm font-bold text-lime-700 flex items-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span>Kamu sudah di level tertinggi</span>
                </p>
            @elseif($nextLevel && $nextLevelName)
                <p class="text-xs text-slate-500 leading-relaxed">
                    {{ number_format($pointsToNext, 0, ',', '.') }} poin lagi menuju Level {{ $nextLevel }} ({{ $nextLevelName }})
                </p>
            @endif
        </div>

    </div>
@endif
