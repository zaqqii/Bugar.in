@extends('layouts.penyedia-komunitas')

@section('title', 'Profil Peserta - Penyedia Komunitas')

@section('content')
@php
    $avatar = $profile['avatar'] ?? null;
    $avatarUrl = $avatar && \Illuminate\Support\Str::startsWith($avatar, ['http://', 'https://'])
        ? $avatar
        : ($avatar ? \Illuminate\Support\Facades\Storage::url($avatar) : null);
    $joinedAt = !empty($profile['joined_at'])
        ? \Illuminate\Support\Carbon::parse($profile['joined_at'])->locale('id')->translatedFormat('d F Y')
        : 'Belum tersedia';
    $reportUrl = route('penyedia-komunitas.laporan.peserta.store', ['user' => $profile['id']]);
    $rawReturnTo = request()->query('return_to');
    $backUrl = route('penyedia-komunitas.dashboard');
    $backLabel = 'Kembali ke Dashboard Penyedia';

    if (is_string($rawReturnTo) && \Illuminate\Support\Str::startsWith($rawReturnTo, '/penyedia-komunitas/') && !\Illuminate\Support\Str::startsWith($rawReturnTo, '//')) {
        $backUrl = $rawReturnTo;
        if (\Illuminate\Support\Str::startsWith($rawReturnTo, '/penyedia-komunitas/events/')) {
            $backLabel = 'Kembali ke Detail Event';
        } elseif (\Illuminate\Support\Str::startsWith($rawReturnTo, '/penyedia-komunitas/jadwal/')) {
            $backLabel = 'Kembali ke Detail Jadwal';
        }
    }
@endphp

<main class="mx-auto max-w-4xl space-y-6 px-3 pb-16 sm:px-0">
    <a href="{{ $backUrl }}" class="inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-slate-500 transition hover:text-primary-600">
        <span aria-hidden="true">←</span> {{ $backLabel }}
    </a>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="border-b border-slate-100 bg-slate-50/70 px-4 py-5 sm:px-6">
            <p class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-primary-600">Profil Peserta</p>
            <h1 class="mt-1 text-xl font-extrabold text-slate-900 sm:text-2xl">Informasi peserta</h1>
        </header>

        <div class="space-y-6 p-4 sm:p-6">
            <div class="flex min-w-0 flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex min-w-0 items-center gap-4">
                    @if($avatarUrl)
                        <img src="{{ $avatarUrl }}" alt="" class="h-16 w-16 shrink-0 rounded-full border border-slate-200 bg-slate-50 object-cover">
                    @else
                        <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xl font-extrabold text-primary-700" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($profile['name'] ?? 'P'), 0, 1)) ?: 'P' }}</div>
                    @endif
                    <div class="min-w-0">
                        <h2 class="break-words text-lg font-extrabold text-slate-900">{{ $profile['name'] }}</h2>
                        <p class="mt-1 text-xs text-slate-500">Bergabung {{ $joinedAt }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if(!empty($activeBlock))
                        <span class="inline-flex min-h-11 items-center rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-bold text-amber-800">
                            {{ $blockLabel }}
                        </span>
                    @elseif(!empty($blockActionUrl))
                        <form method="POST"
                              action="{{ $blockActionUrl }}"
                              onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Peserta tidak bisa mendaftar ke jadwal dan event komunitas ini selama 1 hari.'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                            @csrf
                            <button type="submit"
                                    class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-slate-300">
                                Blokir 1 hari
                            </button>
                        </form>
                    @endif

                    <button type="button"
                            data-user-id="{{ $profile['id'] }}"
                            data-user-name="{{ $profile['name'] }}"
                            data-report-url="{{ $reportUrl }}"
                            @click="if (confirm('Laporan akan ditinjau admin. Identitas pelapor tidak ditampilkan kepada peserta yang dilaporkan. Lanjutkan?')) $dispatch('provider-participant-report', { id: $el.dataset.userId, name: $el.dataset.userName, url: $el.dataset.reportUrl })"
                            class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm font-bold text-amber-800 transition hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-amber-300">
                        Laporkan peserta
                    </button>
                </div>
            </div>

            <section aria-labelledby="participant-attendance-heading">
                <h2 id="participant-attendance-heading" class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Ringkasan kehadiran di komunitas ini</h2>
                <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-3"><dt class="text-[10px] font-semibold text-slate-500">Total kegiatan</dt><dd class="mt-1 text-lg font-extrabold text-slate-900">{{ $profile['attendance_summary']['total_participations'] }}</dd></div>
                    <div class="rounded-xl border border-emerald-100 bg-emerald-50/60 p-3"><dt class="text-[10px] font-semibold text-emerald-700">Hadir</dt><dd class="mt-1 text-lg font-extrabold text-emerald-800">{{ $profile['attendance_summary']['attended'] }}</dd></div>
                    <div class="rounded-xl border border-amber-100 bg-amber-50/60 p-3"><dt class="text-[10px] font-semibold text-amber-700">Tidak hadir</dt><dd class="mt-1 text-lg font-extrabold text-amber-800">{{ $profile['attendance_summary']['no_show'] }}</dd></div>
                    <div class="rounded-xl border border-blue-100 bg-blue-50/60 p-3"><dt class="text-[10px] font-semibold text-blue-700">Terdaftar</dt><dd class="mt-1 text-lg font-extrabold text-blue-800">{{ $profile['attendance_summary']['registered'] }}</dd></div>
                </dl>
            </section>
        </div>
    </section>

    <x-penyedia-komunitas.participant-report-profile-modals />
</main>
@endsection
