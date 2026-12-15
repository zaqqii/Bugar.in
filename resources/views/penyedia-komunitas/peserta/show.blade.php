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

<main class="mx-auto max-w-4xl space-y-6 px-3 pb-16 sm:px-0" x-data="{
    confirmModalOpen: false,
    confirmType: 'form',
    confirmActionUrl: '',
    confirmTitle: '',
    confirmMessage: '',
    confirmBtnText: '',
    confirmBtnClass: '',
    reportPayload: null,
    isSubmitting: false,
    openBlockConfirm(url) {
        this.confirmType = 'form';
        this.confirmActionUrl = url;
        this.confirmTitle = 'Blokir Peserta 1 Hari?';
        this.confirmMessage = 'Peserta tidak bisa mendaftar ke jadwal dan event komunitas ini selama 1 hari.';
        this.confirmBtnText = 'Ya, Blokir 1 Hari';
        this.confirmBtnClass = 'bg-amber-600 hover:bg-amber-700';
        this.isSubmitting = false;
        this.confirmModalOpen = true;
    },
    openReportConfirm(payload) {
        this.confirmType = 'report';
        this.reportPayload = payload;
        this.confirmTitle = 'Laporkan Peserta?';
        this.confirmMessage = 'Laporan akan ditinjau admin. Identitas pelapor tidak ditampilkan kepada peserta yang dilaporkan.';
        this.confirmBtnText = 'Lanjutkan Laporan';
        this.confirmBtnClass = 'bg-amber-600 hover:bg-amber-700';
        this.isSubmitting = false;
        this.confirmModalOpen = true;
    },
    proceedReport() {
        const payload = this.reportPayload;
        this.confirmModalOpen = false;
        if (payload) {
            this.$dispatch('provider-participant-report', payload);
        }
    }
}">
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
                        <button type="button"
                                @click="openBlockConfirm('{{ $blockActionUrl }}')"
                                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-slate-300">
                            Blokir 1 hari
                        </button>
                    @endif

                    <button type="button"
                            data-user-id="{{ $profile['id'] }}"
                            data-user-name="{{ $profile['name'] }}"
                            data-report-url="{{ $reportUrl }}"
                            @click="openReportConfirm({ id: $el.dataset.userId, name: $el.dataset.userName, url: $el.dataset.reportUrl })"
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

    {{-- Modal Konfirmasi Blokir / Laporan (Alpine) --}}
    <div x-show="confirmModalOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-xl border border-slate-200 space-y-4"
             @click.away="if (!isSubmitting) confirmModalOpen = false">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-extrabold text-slate-900" x-text="confirmTitle"></h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed" x-text="confirmMessage"></p>
                </div>
            </div>

            <template x-if="confirmType === 'form'">
                <form :action="confirmActionUrl" method="POST" @submit="isSubmitting = true">
                    @csrf
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button"
                                @click="confirmModalOpen = false"
                                :disabled="isSubmitting"
                                class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 min-h-[44px] transition">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="isSubmitting"
                                :class="confirmBtnClass"
                                class="w-full sm:w-auto px-4 py-2.5 rounded-xl text-white text-xs font-bold shadow-md min-h-[44px] inline-flex items-center justify-center gap-2 transition disabled:opacity-50">
                            <span x-show="isSubmitting" class="animate-spin inline-block w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full"></span>
                            <span x-text="confirmBtnText"></span>
                        </button>
                    </div>
                </form>
            </template>

            <template x-if="confirmType === 'report'">
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button"
                            @click="confirmModalOpen = false"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 min-h-[44px] transition">
                        Batal
                    </button>
                    <button type="button"
                            @click="proceedReport()"
                            :class="confirmBtnClass"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl text-white text-xs font-bold shadow-md min-h-[44px] inline-flex items-center justify-center gap-2 transition">
                        <span x-text="confirmBtnText"></span>
                    </button>
                </div>
            </template>
        </div>
    </div>
</main>
@endsection
