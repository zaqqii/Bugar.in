@extends('layouts.penyedia-komunitas')

@section('title', 'Check-in Sesi: ' . $schedule->title . ' - Bugar.in')

@push('head')
{{-- CDN html5-qrcode versi persis 2.3.8 dengan fallback ke jsDelivr --}}
<script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    if (typeof Html5Qrcode === 'undefined') {
        document.write('<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"><\/script>');
    }
</script>
<style>
    #reader video {
        border-radius: 0.75rem;
        object-fit: cover;
        width: 100% !important;
    }
    #reader {
        border: none !important;
    }
</style>
@endpush

@php
    $initialParticipantsData = $participants->map(function ($p) use ($attendances) {
        $att = $attendances->get($p->id);
        $tz = config('app.timezone', 'Asia/Jakarta');
        $avatarUrl = null;
        if ($p->user?->avatar) {
            $avatarUrl = \Illuminate\Support\Str::startsWith($p->user->avatar, ['http://', 'https://'])
                ? $p->user->avatar
                : \Illuminate\Support\Facades\Storage::url($p->user->avatar);
        }
        return [
            'id' => $p->id,
            'user_id' => $p->user_id,
            'user_name' => $p->user?->name ?? 'Peserta #' . $p->user_id,
            'user_username' => $p->user?->username,
            'user_avatar' => $avatarUrl,
            'status' => $p->status,
            'status_label' => $p->statusLabel(),
            'status_color' => $p->statusColor(),
            'check_in_time' => $att && $att->check_in_at ? $att->check_in_at->timezone($tz)->format('H:i') : null,
            'method' => $att?->method,
        ];
    })->values();
@endphp

@section('content')
<div class="w-full max-w-full space-y-5 sm:space-y-6 min-w-0"
     x-data='checkinScanner({
         scheduleId: {{ $schedule->id }},
         scanEndpoint: "{{ route('penyedia-komunitas.jadwal.checkin.scan', $schedule) }}",
         participantsEndpoint: "{{ route('penyedia-komunitas.jadwal.checkin.participants', $schedule) }}",
         noShowEndpointTemplate: "{{ route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, '__participant__']) }}",
         manualCheckinBase: "{{ url('/penyedia-komunitas/jadwal/' . $schedule->id . '/checkin/manual') }}",
         csrfToken: "{{ csrf_token() }}",
         initialParticipants: @json($initialParticipantsData),
         initialCounts: {
             total: {{ $totalCount }},
             attended: {{ $attendedCount }},
             registered: {{ $registeredCount }}
         },
         isToday: {{ $isToday ? 'true' : 'false' }},
         isWindowOpen: {{ $isWindowOpen ? 'true' : 'false' }}
     })'
     x-init="initScanner()">

    {{-- Breadcrumb & Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-2 border-b border-slate-200 min-w-0 w-full max-w-full">
        <div class="min-w-0 flex-1">
            <div class="flex items-center flex-wrap gap-1.5 text-xs font-semibold text-slate-500 mb-1">
                <a href="{{ route('penyedia-komunitas.jadwal.index') }}" class="hover:text-blue-600 transition shrink-0">Jadwal</a>
                <span>›</span>
                <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}" class="hover:text-blue-600 transition truncate max-w-[150px] sm:max-w-[200px]">{{ $schedule->title }}</a>
                <span>›</span>
                <span class="text-blue-700 font-bold shrink-0">Check-in QR</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex flex-wrap items-center gap-2 sm:gap-3">
                <span class="break-words">Check-in Sesi: {{ $schedule->title }}</span>
                <span class="text-xs px-2.5 py-1 rounded-full font-bold border shrink-0 {{ $schedule->levelBadgeClass() }}">
                    {{ $schedule->levelLabel() }}
                </span>
                @if($schedule->streak_enabled)
                    <span class="inline-flex items-center gap-1 text-xs px-2.5 py-1 rounded-full font-bold bg-amber-50 text-amber-700 border border-amber-200 shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                        <span>Streak Aktif</span>
                    </span>
                @endif
            </h1>
            <p class="mt-1 text-xs sm:text-sm text-slate-600 flex flex-wrap items-center gap-x-4 gap-y-1">
                <span class="inline-flex items-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span>{{ $schedule->date ? $schedule->date->locale('id')->isoFormat('dddd, D MMMM Y') : $schedule->dayLabel() }}</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>{{ substr($schedule->start_time, 0, 5) }} - {{ substr($schedule->end_time, 0, 5) }} {{ $scheduleTimezone }}</span>
                </span>
                <span class="inline-flex items-center gap-1.5 break-words">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    <span>{{ $schedule->location }}</span>
                </span>
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 transition shadow-xs">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <span>Kembali ke Detail</span>
            </a>
        </div>
    </div>

    {{-- Status Banner Sesi --}}
    @if(!$isToday)
        <div class="w-full max-w-full min-w-0 rounded-xl sm:rounded-2xl border border-amber-200 bg-amber-50 p-3.5 sm:p-4 text-xs sm:text-sm text-amber-900 flex items-start gap-2.5 sm:gap-3">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <div class="min-w-0 flex-1">
                <strong class="font-bold block">Sesi Tidak Dijadwalkan Hari Ini</strong>
                <span>Sesi ini dijadwalkan pada <strong>{{ $schedule->date ? $schedule->date->locale('id')->isoFormat('dddd, D MMMM Y') : '-' }}</strong>. Check-in hanya dapat diproses pada hari sesi berlangsung.</span>
            </div>
        </div>
    @elseif(!$isWindowOpen)
        <div class="w-full max-w-full min-w-0 rounded-xl sm:rounded-2xl border border-blue-200 bg-blue-50 p-3.5 sm:p-4 text-xs sm:text-sm text-blue-900 flex items-start gap-2.5 sm:gap-3">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-blue-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div class="min-w-0 flex-1">
                <strong class="font-bold block">Jendela Check-in Belum Aktif atau Telah Berakhir</strong>
                <span>Check-in dapat dilakukan mulai <strong>{{ $windowStart->format('H:i') }} {{ $scheduleTimezone }}</strong> (30 menit sebelum sesi) hingga <strong>{{ $windowEnd->format('H:i') }} {{ $scheduleTimezone }}</strong>.</span>
            </div>
        </div>
    @else
        <div class="w-full max-w-full min-w-0 rounded-xl sm:rounded-2xl border border-emerald-200 bg-emerald-50 p-3.5 sm:p-4 text-xs sm:text-sm text-emerald-900 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 sm:gap-3">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0 flex-1">
                <span class="relative flex h-3 w-3 shrink-0 mt-1 sm:mt-0">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                </span>
                <div class="min-w-0 flex-1">
                    <strong class="font-bold block sm:inline">Jendela Check-in Sedang Aktif</strong>
                    <span class="text-xs text-emerald-700 block sm:inline">(Batas waktu check-in: pukul {{ $windowEnd->format('H:i') }} {{ $scheduleTimezone }})</span>
                </div>
            </div>
            <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 self-start sm:self-auto shrink-0">Siap Scan</span>
        </div>
    @endif

    {{-- Flash message server jika ada --}}
    @if(session('success'))
        <div class="w-full max-w-full min-w-0 rounded-xl sm:rounded-2xl border border-emerald-200 bg-emerald-50 p-3.5 sm:p-4 text-xs sm:text-sm font-semibold text-emerald-900 flex items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="w-full max-w-full min-w-0 rounded-xl sm:rounded-2xl border border-rose-200 bg-rose-50 p-3.5 sm:p-4 text-xs sm:text-sm font-semibold text-rose-900 flex items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-rose-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
            </svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- Layout Utama: 2 Kolom (Kamera Scanner & Daftar Kehadiran) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6 items-start min-w-0 w-full max-w-full">

        {{-- Kolom Kiri: Pemindai Kamera & Kartu Hasil Scan (lg:col-span-5) --}}
        <div class="lg:col-span-5 space-y-4 sm:space-y-5 min-w-0 w-full max-w-full">
            {{-- Card Scanner Kamera --}}
            <div class="w-full max-w-full rounded-xl sm:rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden min-w-0">
                <div class="p-3.5 sm:p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                    <div class="min-w-0">
                        <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider">Pemindai QR Code</h2>
                        <p class="text-xs text-slate-500">Kamera belakang ponsel atau webcam</p>
                    </div>
                    <div class="flex items-center gap-1.5 self-start sm:self-auto shrink-0">
                        <button type="button"
                                @click="toggleCamera()"
                                :disabled="scannerLoading"
                                :class="scannerRunning ? 'bg-rose-50 text-rose-600 border-rose-200 hover:bg-rose-100' : (scannerLoading ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100')"
                                class="px-3 py-1.5 rounded-xl border text-xs font-bold transition inline-flex items-center gap-1.5">
                            <template x-if="scannerRunning">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <rect x="6" y="6" width="12" height="12" rx="2"/>
                                </svg>
                            </template>
                            <template x-if="!scannerRunning && scannerLoading">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 animate-spin shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                            </template>
                            <template x-if="!scannerRunning && !scannerLoading">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M8 5v14l11-7z"/>
                                </svg>
                            </template>
                            <span x-text="scannerRunning ? 'Matikan Kamera' : (scannerLoading ? 'Memuat...' : 'Nyalakan Kamera')"></span>
                        </button>
                    </div>
                </div>

                {{-- Area Kamera Viewport --}}
                <div class="p-3 sm:p-4 bg-slate-950 flex flex-col items-center justify-center min-h-[280px] sm:min-h-[320px] relative">
                    {{-- Container Reader untuk html5-qrcode --}}
                    <div id="reader"
                         x-show="scannerRunning"
                         class="w-full max-w-full mx-auto rounded-xl overflow-hidden min-h-[240px]"></div>

                    {{-- Loading spinner saat kamera sedang diinisialisasi --}}
                    <div x-show="scannerLoading" x-cloak class="py-12 flex flex-col items-center justify-center gap-3">
                        <div class="h-10 w-10 animate-spin rounded-full border-4 border-slate-600 border-t-blue-400"></div>
                        <p class="text-xs text-slate-300 font-semibold">Menghubungkan ke kamera...</p>
                        <p class="text-[11px] text-slate-400 text-center max-w-[240px]">
                            Jika browser meminta izin kamera, klik <strong class="text-white">Izinkan / Allow</strong>
                        </p>
                    </div>

                    {{-- Placeholder Saat Kamera Belum Menyala --}}
                    <div x-show="!scannerRunning && !scannerLoading && !cameraError" class="text-center py-8 sm:py-10 px-3 sm:px-4 space-y-3">
                        <div class="w-12 h-12 sm:w-14 sm:h-14 mx-auto rounded-full bg-slate-800 text-slate-300 flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 sm:w-7 sm:h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <p class="text-xs text-slate-300 max-w-xs mx-auto">
                            Klik tombol di bawah untuk menyalakan kamera dan memindai QR Code peserta secara otomatis.
                        </p>
                        <button type="button"
                                @click="startScanner()"
                                class="px-4 sm:px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold shadow-md transition">
                            Aktifkan Kamera Sekarang
                        </button>
                    </div>

                    {{-- Pesan Error Izin Kamera / Tidak Ada Kamera --}}
                    <div x-show="cameraError" x-cloak class="text-center py-8 px-3 sm:px-4 space-y-3">
                        <div class="w-12 h-12 mx-auto rounded-full bg-rose-900/60 text-rose-300 flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </div>
                        <strong class="text-xs font-bold text-rose-300 block">Kamera Tidak Dapat Diakses</strong>
                        <p class="text-[11px] text-slate-300 max-w-xs mx-auto" x-text="cameraErrorMessage"></p>
                        <p class="text-[11px] text-slate-400">
                            Gunakan tombol <strong>Check-in Manual</strong> pada tabel di samping untuk mencatat kehadiran peserta secara langsung.
                        </p>
                        <button type="button"
                                @click="startScanner()"
                                class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold transition">
                            Coba Akses Lagi
                        </button>
                    </div>
                </div>

                {{-- Footer Scanner: Tips & Panduan --}}
                <div class="p-3 bg-slate-50 border-t border-slate-100 text-center">
                    <p class="text-[11px] text-slate-500 font-medium">
                        Arahkan kamera ke layar ponsel peserta. QR Code di-refresh berkala untuk mencegah kecurangan.
                    </p>
                </div>
            </div>

            {{-- Card Hasil Pemindaian Terkini --}}
            <div class="w-full max-w-full rounded-xl sm:rounded-2xl border p-4 sm:p-5 shadow-sm transition-all min-w-0"
                 :class="{
                     'border-slate-200 bg-white': scanResult.status === 'idle',
                     'border-blue-300 bg-blue-50/70': scanResult.status === 'processing',
                     'border-emerald-300 bg-emerald-50/80': scanResult.status === 'success',
                     'border-rose-300 bg-rose-50/80': scanResult.status === 'error'
                 }">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-500">Hasil Pemindaian Terkini</span>
                    <span x-show="scanCooldown" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 shrink-0">
                        Jeda Scan (2.5s)
                    </span>
                </div>

                {{-- Status Idle --}}
                <template x-if="scanResult.status === 'idle'">
                    <div class="py-6 text-center text-slate-400 space-y-1.5">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 mx-auto text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"/>
                        </svg>
                        <p class="text-xs font-semibold">Siap memindai QR Code peserta.</p>
                        <p class="text-[11px]">Hasil verifikasi akan langsung muncul di sini.</p>
                    </div>
                </template>

                {{-- Status Processing --}}
                <template x-if="scanResult.status === 'processing'">
                    <div class="py-6 text-center text-blue-700 space-y-2">
                        <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-blue-600 border-t-transparent"></div>
                        <p class="text-xs font-bold">Memverifikasi token QR ke server...</p>
                    </div>
                </template>

                {{-- Status Success --}}
                <template x-if="scanResult.status === 'success'">
                    <div class="space-y-4">
                        <div class="flex items-center gap-3 sm:gap-4">
                            <template x-if="scanResult.user.avatar">
                                <img :src="scanResult.user.avatar" class="w-14 h-14 sm:w-16 sm:h-16 rounded-full object-cover border-2 border-emerald-400 shadow-sm shrink-0" alt="Avatar">
                            </template>
                            <template x-if="!scanResult.user.avatar">
                                <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-emerald-200 text-emerald-800 font-black text-xl sm:text-2xl flex items-center justify-center shrink-0 border-2 border-emerald-400 shadow-sm">
                                    <span x-text="scanResult.user.name ? scanResult.user.name.charAt(0).toUpperCase() : 'U'"></span>
                                </div>
                            </template>
                            <div class="min-w-0 flex-1">
                                <span class="inline-flex items-center gap-1 text-[11px] font-extrabold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full mb-1">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    <span>Check-in Berhasil</span>
                                </span>
                                <h3 class="text-base sm:text-lg font-black text-slate-900 truncate" x-text="scanResult.user.name"></h3>
                                <p class="text-xs text-slate-500 font-semibold">
                                    Jam Hadir: <span class="text-slate-800 font-bold" x-text="scanResult.check_in_at"></span> {{ $scheduleTimezone }}
                                </p>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-emerald-200/60 flex flex-wrap items-center gap-2">
                            <template x-if="scanResult.points_awarded">
                                <span class="px-2.5 py-1 rounded-xl bg-emerald-600 text-white text-xs font-bold shadow-xs">
                                    +<span x-text="scanResult.points_amount"></span> Poin Diberikan
                                </span>
                            </template>
                            <template x-if="!scanResult.points_awarded">
                                <span class="px-2.5 py-1 rounded-xl bg-slate-200 text-slate-700 text-xs font-bold">
                                    Hadir (Tanpa Poin/Streak)
                                </span>
                            </template>
                            <template x-if="scanResult.current_streak > 0">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-amber-100 text-amber-800 text-xs font-bold border border-amber-200">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                    </svg>
                                    <span>Streak: <span x-text="scanResult.current_streak"></span> Pekan</span>
                                </span>
                            </template>
                        </div>
                    </div>
                </template>

                {{-- Status Error --}}
                <template x-if="scanResult.status === 'error'">
                    <div class="space-y-3">
                        <div class="flex items-start gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636l-12.728 12.728M5.636 5.636l12.728 12.728M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/>
                            </svg>
                            <div class="min-w-0">
                                <strong class="text-sm font-bold text-rose-800 block">Check-in Ditolak</strong>
                                <p class="mt-1 text-xs text-rose-700 leading-relaxed break-words" x-text="scanResult.message"></p>
                                <span class="mt-2 inline-block text-[10px] uppercase font-mono px-2 py-0.5 rounded bg-rose-200/70 text-rose-800 font-bold" x-text="scanResult.error_code"></span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Kolom Kanan: Ringkasan Kehadiran & Tabel Peserta (lg:col-span-7) --}}
        <div class="lg:col-span-7 space-y-4 sm:space-y-5 min-w-0 w-full max-w-full">
            <div x-show="noShowFeedback.message"
                 x-cloak
                 role="status"
                 aria-live="polite"
                 :class="noShowFeedback.type === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-rose-200 bg-rose-50 text-rose-800'"
                 class="rounded-xl border p-3 text-sm font-semibold break-words">
                <span x-text="noShowFeedback.message"></span>
            </div>

            {{-- Metric Ringkasan Kehadiran --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 w-full max-w-full">
                <div class="min-w-0 rounded-xl sm:rounded-2xl border border-blue-100 bg-white p-3.5 sm:p-4 shadow-sm">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Hadir</span>
                    <strong class="text-2xl font-black text-emerald-600 block mt-1" x-text="counts.attended"></strong>
                    <span class="text-[11px] text-slate-500 font-medium">Peserta terverifikasi</span>
                </div>
                <div class="min-w-0 rounded-xl sm:rounded-2xl border border-blue-100 bg-white p-3.5 sm:p-4 shadow-sm">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Belum Hadir</span>
                    <strong class="text-2xl font-black text-blue-600 block mt-1" x-text="counts.registered"></strong>
                    <span class="text-[11px] text-slate-500 font-medium">Menunggu check-in</span>
                </div>
                <div class="min-w-0 rounded-xl sm:rounded-2xl border border-blue-100 bg-white p-3.5 sm:p-4 shadow-sm">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Total Terdaftar</span>
                    <strong class="text-2xl font-black text-slate-800 block mt-1" x-text="counts.total"></strong>
                    <span class="text-[11px] text-slate-500 font-medium">
                        {{ $schedule->capacity ? '/ ' . $schedule->capacity . ' Kuota' : 'Kuota tidak terbatas' }}
                    </span>
                </div>
            </div>

            {{-- Progress Bar Kehadiran --}}
            <div class="w-full max-w-full rounded-xl sm:rounded-2xl border border-slate-200 bg-white p-3.5 sm:p-4 shadow-sm min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-1 text-xs font-bold text-slate-700 mb-2">
                    <span>Persentase Kehadiran Sesi</span>
                    <span x-text="attendancePercentage() + '% (' + counts.attended + ' dari ' + counts.total + ' hadir)'"></span>
                </div>
                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                    <div class="bg-gradient-to-r from-blue-600 to-emerald-500 h-2.5 rounded-full transition-all duration-500"
                         :style="'width: ' + attendancePercentage() + '%'"></div>
                </div>
            </div>

            {{-- Card Tabel Peserta --}}
            <div class="rounded-xl sm:rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden w-full max-w-full min-w-0">
                {{-- Header Tabel & Filter --}}
                <div class="p-3.5 sm:p-4 border-b border-slate-100 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider">Daftar Peserta Sesi</h2>
                            <p class="text-xs text-slate-500">Auto-update berkala setiap 15 detik</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button"
                                    @click="fetchParticipants()"
                                    :disabled="refreshing"
                                    class="px-2.5 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" :class="{'animate-spin': refreshing}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                                <span x-text="refreshing ? 'Memperbarui...' : 'Segarkan'"></span>
                            </button>
                        </div>
                    </div>

                    {{-- Search & Tab Filter --}}
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 pt-1">
                        <div class="relative flex-1 min-w-0">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"/>
                                </svg>
                            </span>
                            <input type="text"
                                   x-model="searchQuery"
                                   placeholder="Cari nama peserta..."
                                   class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-blue-500 focus:outline-none">
                        </div>
                        <div class="flex items-center flex-wrap gap-1 p-0.5 rounded-xl bg-slate-100 self-start max-w-full">
                            <button type="button"
                                    @click="statusFilter = 'all'"
                                    :class="statusFilter === 'all' ? 'bg-white text-blue-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-2.5 py-1 rounded-lg text-xs font-bold transition whitespace-nowrap">
                                Semua (<span x-text="counts.total"></span>)
                            </button>
                            <button type="button"
                                    @click="statusFilter = 'registered'"
                                    :class="statusFilter === 'registered' ? 'bg-white text-blue-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-2.5 py-1 rounded-lg text-xs font-bold transition whitespace-nowrap">
                                Belum (<span x-text="counts.registered"></span>)
                            </button>
                            <button type="button"
                                    @click="statusFilter = 'attended'"
                                    :class="statusFilter === 'attended' ? 'bg-white text-emerald-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-2.5 py-1 rounded-lg text-xs font-bold transition whitespace-nowrap">
                                Hadir (<span x-text="counts.attended"></span>)
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Konten List / Tabel Peserta --}}
                <div class="w-full max-w-full overflow-x-auto">
                    <table class="min-w-full w-full text-left text-xs text-slate-700">
                        <thead class="bg-slate-50 text-[10px] sm:text-xs text-slate-500 uppercase tracking-wider font-bold border-b border-slate-100">
                            <tr>
                                <th class="py-3 pl-3 pr-2 sm:px-4 whitespace-nowrap sm:w-[32%]">Peserta</th>
                                <th class="py-3 px-2 sm:px-4 whitespace-nowrap sm:w-[22%]">Status</th>
                                <th class="py-3 px-2 sm:px-4 whitespace-nowrap sm:w-[14%]">Jam</th>
                                <th class="py-3 pl-2 pr-3 sm:px-4 text-left whitespace-nowrap sm:w-[32%]">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="p in filteredParticipants()" :key="p.id">
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="py-3 pl-3 pr-2 sm:px-4 align-middle">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <template x-if="p.user_avatar">
                                                <img :src="p.user_avatar" class="w-7 h-7 sm:w-8 sm:h-8 rounded-full object-cover shrink-0" alt="Avatar">
                                            </template>
                                            <template x-if="!p.user_avatar">
                                                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-blue-100 text-blue-700 font-bold flex items-center justify-center shrink-0 text-[11px] sm:text-xs">
                                                    <span x-text="p.user_name ? p.user_name.charAt(0).toUpperCase() : 'U'"></span>
                                                </div>
                                            </template>
                                            <div class="min-w-0 flex-1 max-w-[84px] sm:max-w-[220px]">
                                                <strong class="block text-slate-900 truncate font-bold text-xs" x-text="p.user_name"></strong>
                                                <template x-if="p.user_username">
                                                    <span class="block text-[10px] sm:text-[11px] text-slate-400 truncate" x-text="'@' + p.user_username"></span>
                                                </template>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-2 sm:px-4 whitespace-nowrap align-middle">
                                        <template x-if="p.status === 'attended'">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                </svg>
                                                <span>Hadir</span>
                                            </span>
                                        </template>
                                        <template x-if="p.status === 'no_show'">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                                <span>Absen</span>
                                            </span>
                                        </template>
                                        <template x-if="p.status === 'registered'">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                </svg>
                                                <span>Belum</span>
                                            </span>
                                        </template>
                                        <template x-if="p.status === 'cancelled'">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                                <span>Batal</span>
                                            </span>
                                        </template>
                                    </td>
                                    <td class="py-3 px-2 sm:px-4 whitespace-nowrap text-slate-500 font-medium align-middle">
                                        <template x-if="p.check_in_time">
                                            <span>
                                                <strong class="text-slate-800" x-text="p.check_in_time"></strong>
                                                <span class="text-[10px] text-slate-400 block" x-text="p.method === 'qr_scan' ? 'via QR' : 'Manual'"></span>
                                            </span>
                                        </template>
                                        <template x-if="!p.check_in_time">
                                            <span class="text-slate-400">—</span>
                                        </template>
                                    </td>
                                    <td class="py-3 pl-2 pr-3 sm:px-4 text-left whitespace-nowrap align-middle">
                                        <template x-if="p.status === 'registered'">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button"
                                                        @click="doManualCheckin(p)"
                                                        :disabled="p.isProcessing"
                                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-[10px] sm:text-[11px] shadow-xs transition"
                                                        title="Tandai peserta Hadir">
                                                    <svg x-show="p.isProcessing" xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 animate-spin shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                    </svg>
                                                    <span x-text="p.isProcessing ? 'Proses...' : 'Hadir'"></span>
                                                </button>
                                                @if($schedule->streak_enabled)
                                                    <button type="button"
                                                            @click="doMarkNoShow(p)"
                                                            :disabled="p.isProcessing"
                                                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 disabled:opacity-50 text-rose-700 font-bold text-[10px] sm:text-[11px] transition"
                                                            title="Tandai peserta Tidak Hadir">
                                                        <span x-text="p.isProcessing ? 'Proses...' : 'Absen'"></span>
                                                    </button>
                                                @endif
                                            </div>
                                        </template>
                                        <template x-if="p.status === 'attended'">
                                            <span class="inline-flex items-center gap-1 text-[11px] sm:text-xs font-semibold text-emerald-600">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                </svg>
                                                <span>Hadir</span>
                                            </span>
                                        </template>
                                        <template x-if="p.status === 'no_show'">
                                            <span class="inline-flex items-center gap-1 text-[11px] sm:text-xs font-semibold text-amber-600">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                                <span>Absen</span>
                                            </span>
                                        </template>
                                        <template x-if="p.status === 'cancelled'">
                                            <span class="text-[11px] sm:text-xs font-semibold text-rose-500">— Batal</span>
                                        </template>
                                    </td>
                                </tr>
                            </template>
                            <template x-if="filteredParticipants().length === 0">
                                <tr>
                                    <td colspan="4" class="py-8 text-center text-slate-400">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 mx-auto mb-1 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                        </svg>
                                        <p class="text-xs">Tidak ada data peserta yang cocok.</p>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function checkinScanner(config) {
    return {
        scheduleId: config.scheduleId,
        scanEndpoint: config.scanEndpoint,
        participantsEndpoint: config.participantsEndpoint,
        noShowEndpointTemplate: config.noShowEndpointTemplate,
        manualCheckinBase: config.manualCheckinBase,
        csrfToken: config.csrfToken,
        participants: config.initialParticipants || [],
        counts: config.initialCounts || { total: 0, attended: 0, registered: 0 },
        isToday: config.isToday,
        isWindowOpen: config.isWindowOpen,

        html5QrCode: null,
        scannerRunning: false,
        scannerLoading: false,
        cameraError: false,
        cameraErrorMessage: '',
        lastScannedToken: '',
        scanCooldown: false,
        refreshing: false,
        searchQuery: '',
        statusFilter: 'all',
        pollIntervalTimer: null,

        scanResult: {
            status: 'idle', // 'idle' | 'processing' | 'success' | 'error'
            message: '',
            error_code: '',
            user: { id: null, name: '', avatar: null },
            check_in_at: '',
            points_awarded: false,
            points_amount: 0,
            current_streak: 0,
            total_points: 0
        },
        noShowFeedback: { type: '', message: '' },

        initScanner() {
            // Polling berkala setiap 15 detik
            this.pollIntervalTimer = setInterval(() => {
                this.fetchParticipants(true);
            }, 15000);
            // Tidak auto-start kamera — user klik tombol sendiri agar browser tidak
            // membatalkan dialog izin kamera karena dipicu sebelum ada interaksi user.
        },

        async startScanner() {
            if (typeof Html5Qrcode === 'undefined') {
                this.cameraError = true;
                this.cameraErrorMessage = 'Library pemindai QR belum termuat. Silakan periksa koneksi internet dan muat ulang halaman.';
                return;
            }

            if (this.scannerRunning || this.scannerLoading) return;

            // Cek navigator mediaDevices
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraError = true;
                this.cameraErrorMessage = 'Browser Anda tidak mendukung akses kamera atau halaman tidak berjalan di koneksi aman (HTTPS / localhost).';
                return;
            }

            this.cameraError = false;
            this.cameraErrorMessage = '';
            this.scannerLoading = true;

            const qrConfig = {
                fps: 10,
                qrbox: { width: 220, height: 220 },
                aspectRatio: 1.0,
                verbose: false
            };

            const onScan = (decodedText) => this.onScanSuccess(decodedText);
            const onErr  = () => { /* abaikan frame tanpa QR */ };

            try {
                if (this.html5QrCode) {
                    try { await this.html5QrCode.stop(); } catch(e) {}
                    try { this.html5QrCode.clear(); } catch(e) {}
                    this.html5QrCode = null;
                }

                // Cek apakah ada kamera yang terdeteksi via getCameras
                let cameras = [];
                try {
                    cameras = await Html5Qrcode.getCameras();
                } catch(e) {
                    console.warn('getCameras error:', e);
                }

                this.html5QrCode = new Html5Qrcode('reader', { verbose: false });

                if (cameras && cameras.length > 0) {
                    // Cari kamera belakang jika ada, jika tidak gunakan kamera pertama (webcam)
                    let selectedCamId = cameras[0].id;
                    for (const cam of cameras) {
                        const lbl = (cam.label || '').toLowerCase();
                        if (lbl.includes('back') || lbl.includes('rear') || lbl.includes('belakang') || lbl.includes('environment')) {
                            selectedCamId = cam.id;
                            break;
                        }
                    }

                    await this.html5QrCode.start(
                        selectedCamId,
                        qrConfig,
                        onScan,
                        onErr
                    );
                } else {
                    // Fallback jika getCameras belum mengembalikan daftar device
                    await this.html5QrCode.start(
                        { facingMode: "user" },
                        qrConfig,
                        onScan,
                        onErr
                    );
                }

                this.scannerLoading = false;
                this.scannerRunning = true;
                return;

            } catch (err) {
                console.error('Error saat menyalakan kamera:', err);
                this.handleCameraError(err);
            }
        },

        handleCameraError(err) {
            this.scannerLoading = false;
            this.scannerRunning = false;
            if (this.html5QrCode) {
                try { this.html5QrCode.stop(); } catch(e) {}
                try { this.html5QrCode.clear(); } catch(e) {}
                this.html5QrCode = null;
            }
            this.cameraError = true;

            const name = (err?.name || '').toLowerCase();
            const msg  = (err?.message || err || '').toString().toLowerCase();

            if (name === 'notallowederror' || msg.includes('permission') || msg.includes('denied') || msg.includes('notallowed')) {
                this.cameraErrorMessage = 'Izin kamera ditolak. Klik ikon 🔒 di address bar browser → "Izinkan" kamera, lalu klik tombol "Coba Akses Lagi" di bawah.';
            } else if (name === 'notfounderror' || msg.includes('notfound') || msg.includes('devicesnotfound') || msg.includes('no camera')) {
                this.cameraErrorMessage = 'Tidak ada kamera yang terdeteksi. Pastikan kamera sudah terhubung dan tidak diblokir sistem.';
            } else if (name === 'notreadableerror' || msg.includes('in use') || msg.includes('busy') || msg.includes('notreadable') || msg.includes('could not start')) {
                this.cameraErrorMessage = 'Kamera sedang digunakan aplikasi lain (Zoom, Teams, tab browser lain, dsb). Tutup aplikasi tersebut lalu coba lagi.';
            } else if (name === 'overconstrainederror') {
                this.cameraErrorMessage = 'Kamera tidak mendukung konfigurasi yang diminta. Silakan coba lagi atau gunakan Check-in Manual.';
            } else {
                this.cameraErrorMessage = err?.message || 'Kamera tidak dapat diakses. Gunakan tombol Check-in Manual di tabel sebelah kanan.';
            }
        },

        stopScanner() {
            if (this.html5QrCode && this.scannerRunning) {
                this.html5QrCode.stop().then(() => {
                    this.scannerRunning = false;
                    try { this.html5QrCode.clear(); } catch(e) {}
                    this.html5QrCode = null;
                }).catch(err => {
                    console.error('Gagal menghentikan kamera:', err);
                    this.scannerRunning = false;
                    this.html5QrCode = null;
                });
            }
        },

        toggleCamera() {
            if (this.scannerRunning) {
                this.stopScanner();
            } else {
                this.startScanner();
            }
        },

        onScanSuccess(token) {
            // Hindari scan ganda berulang dalam jeda cooldown 2.5 detik
            if (this.scanCooldown || !token) return;
            if (this.lastScannedToken === token && this.scanResult.status === 'success') return;

            this.scanCooldown = true;
            this.lastScannedToken = token;
            this.scanResult.status = 'processing';

            fetch(this.scanEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify({ token: token })
            })
            .then(res => res.json().then(data => ({ status: res.status, ok: res.ok, data })))
            .then(({ status, ok, data }) => {
                if (ok && data.success) {
                    this.scanResult = {
                        status: 'success',
                        message: data.message,
                        error_code: '',
                        user: data.user || {},
                        check_in_at: data.check_in_at,
                        points_awarded: data.points_awarded,
                        points_amount: data.points_amount,
                        current_streak: data.current_streak,
                        total_points: data.total_points
                    };
                    // Segarkan daftar peserta langsung setelah scan berhasil
                    this.fetchParticipants(true);
                } else {
                    this.scanResult = {
                        status: 'error',
                        message: data.message || 'Token QR tidak valid.',
                        error_code: data.error_code || 'token_invalid',
                        user: {},
                        check_in_at: '',
                        points_awarded: false,
                        points_amount: 0,
                        current_streak: 0,
                        total_points: 0
                    };
                }
            })
            .catch(err => {
                this.scanResult = {
                    status: 'error',
                    message: 'Gagal menghubungi server saat verifikasi QR.',
                    error_code: 'network_error',
                    user: {},
                    check_in_at: '',
                    points_awarded: false,
                    points_amount: 0,
                    current_streak: 0,
                    total_points: 0
                };
            })
            .finally(() => {
                // Jeda 2.5 detik sebelum scan berikutnya diizinkan
                setTimeout(() => {
                    this.scanCooldown = false;
                }, 2500);
            });
        },

        doManualCheckin(participant) {
            if (participant.isProcessing) return;
            if (!confirm(`Konfirmasi tandai HADIR secara manual untuk ${participant.user_name}?`)) return;

            participant.isProcessing = true;
            const endpoint = `${this.manualCheckinBase}/${participant.id}`;

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                }
            })
            .then(res => res.json().then(data => ({ status: res.status, ok: res.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    this.scanResult = {
                        status: 'success',
                        message: data.message,
                        error_code: '',
                        user: data.user || { name: participant.user_name },
                        check_in_at: data.check_in_at,
                        points_awarded: data.points_awarded,
                        points_amount: data.points_amount,
                        current_streak: data.current_streak,
                        total_points: data.total_points
                    };
                    this.fetchParticipants(true);
                } else {
                    alert(data.message || 'Gagal memproses check-in manual.');
                }
            })
            .catch(err => {
                alert('Terjadi kesalahan jaringan saat check-in manual.');
            })
            .finally(() => {
                participant.isProcessing = false;
            });
        },

        doMarkNoShow(participant) {
            if (participant.isProcessing) return;
            if (!confirm('Tandai peserta ini tidak hadir?')) return;

            participant.isProcessing = true;
            this.noShowFeedback = { type: '', message: '' };

            const endpoint = this.noShowEndpointTemplate.replace('__participant__', encodeURIComponent(participant.id));

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(async response => {
                const data = await response.json().catch(() => ({}));
                return { ok: response.ok, data };
            })
            .then(({ ok, data }) => {
                const message = data.message || 'Permintaan Tidak Hadir tidak dapat diproses.';

                if (!ok || !data.success) {
                    this.noShowFeedback = { type: 'error', message };
                    return;
                }

                participant.status = data.participant?.status || 'no_show';
                this.noShowFeedback = { type: 'success', message };
                this.fetchParticipants(true);
            })
            .catch(() => {
                this.noShowFeedback = {
                    type: 'error',
                    message: 'Terjadi kesalahan jaringan saat menandai peserta Tidak Hadir.'
                };
            })
            .finally(() => {
                participant.isProcessing = false;
            });
        },

        fetchParticipants(isSilent = false) {
            if (!isSilent) this.refreshing = true;

            fetch(this.participantsEndpoint, {
                headers: { 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.participants) {
                    this.participants = data.participants;
                }
                if (data.summary) {
                    this.counts = data.summary;
                }
            })
            .catch(err => {
                console.error('Error auto-refreshing participants:', err);
            })
            .finally(() => {
                if (!isSilent) this.refreshing = false;
            });
        },

        filteredParticipants() {
            return this.participants.filter(p => {
                // Filter tab status
                if (this.statusFilter !== 'all' && p.status !== this.statusFilter) {
                    return false;
                }
                // Filter search input
                if (this.searchQuery.trim() !== '') {
                    const q = this.searchQuery.toLowerCase();
                    const nameMatch = (p.user_name || '').toLowerCase().includes(q);
                    const usernameMatch = (p.user_username || '').toLowerCase().includes(q);
                    return nameMatch || usernameMatch;
                }
                return true;
            });
        },

        attendancePercentage() {
            if (!this.counts.total || this.counts.total === 0) return 0;
            return Math.min(100, Math.round((this.counts.attended / this.counts.total) * 100));
        }
    };
}
</script>
@endpush
