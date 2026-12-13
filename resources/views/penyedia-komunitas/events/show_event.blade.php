@extends('layouts.penyedia-komunitas')

@section('title', 'Kelola Event: ' . $event->title . ' - Penyedia Komunitas')

@section('content')
<div class="max-w-6xl mx-auto pb-16 space-y-6" x-data="{
    confirmModalOpen: false,
    confirmActionUrl: '',
    confirmTitle: '',
    confirmMessage: '',
    confirmBtnText: '',
    confirmBtnClass: '',
    isSubmitting: false,
    openConfirm(url, title, message, btnText, btnClass) {
        this.confirmActionUrl = url;
        this.confirmTitle = title;
        this.confirmMessage = message;
        this.confirmBtnText = btnText;
        this.confirmBtnClass = btnClass;
        this.confirmModalOpen = true;
    }
}">

    {{-- Breadcrumb & Back Navigation --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <a href="{{ route('penyedia-komunitas.events.index') }}"
           class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-blue-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali ke Daftar Event
        </a>

        <div class="flex items-center gap-2 flex-wrap">
            @if($event->canBeEdited())
                <a href="{{ route('penyedia-komunitas.events.edit', $event) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" />
                    </svg>
                    <span>Edit Event</span>
                </a>
            @endif
        </div>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold flex items-center justify-between shadow-xs" x-data="{ show: true }" x-show="show">
            <div class="flex items-center gap-3">
                <div class="w-7 h-7 rounded-lg bg-emerald-500 text-white flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" @click="show = false" class="text-emerald-500 hover:text-emerald-700">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold flex items-center justify-between shadow-xs" x-data="{ show: true }" x-show="show">
            <div class="flex items-center gap-3">
                <div class="w-7 h-7 rounded-lg bg-rose-500 text-white flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </div>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" @click="show = false" class="text-rose-500 hover:text-rose-700">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
            <p class="font-bold">Aksi pembayaran belum berhasil.</p>
            <ul class="mt-1 list-inside list-disc space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Event Header Overview Card --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-xs space-y-6">
        <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-6">
            <div class="space-y-3 flex-1 min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-rose-50 text-rose-700 text-xs font-bold uppercase tracking-wider">
                        {{ $event->community->sport_category ?? 'Olahraga' }}
                    </span>
                    @php
                        $statusBadge = match($event->status) {
                            'published'           => ['label' => 'Pendaftaran Dibuka', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                            'ongoing'             => ['label' => 'Sedang Berlangsung', 'class' => 'bg-blue-50 text-blue-700 border-blue-200'],
                            'registration_closed' => ['label' => 'Pendaftaran Ditutup', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
                            'completed'           => ['label' => 'Selesai', 'class' => 'bg-slate-100 text-slate-700 border-slate-200'],
                            'draft'               => ['label' => 'Draft', 'class' => 'bg-purple-50 text-purple-700 border-purple-200'],
                            'cancelled'           => ['label' => 'Dibatalkan', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
                            default               => ['label' => ucfirst($event->status), 'class' => 'bg-slate-100 text-slate-700 border-slate-200'],
                        };
                    @endphp
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border {{ $statusBadge['class'] }}">
                        {{ $statusBadge['label'] }}
                    </span>
                    @if($capacity['is_full'])
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            Kuota Penuh
                        </span>
                    @endif
                </div>

                <h1 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-slate-900 tracking-tight break-words">
                    {{ $event->title }}
                </h1>

                @if($event->description)
                    <p class="text-slate-600 text-xs sm:text-sm whitespace-pre-line leading-relaxed max-w-3xl line-clamp-3">
                        {{ explode("\n\n--- RUNDOWN ACARA ---\n", $event->description)[0] }}
                    </p>
                @endif
            </div>

            {{-- Kuota Badge Box --}}
            <div class="p-5 rounded-2xl bg-slate-50 border border-slate-100 min-w-[220px] shrink-0">
                <span class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider">Kapasitas Terisi</span>
                <div class="flex items-baseline gap-1.5 mt-1">
                    <span class="text-3xl font-extrabold {{ $capacity['is_full'] ? 'text-rose-600' : 'text-slate-900' }}">
                        {{ $capacity['filled'] }}
                    </span>
                    <span class="text-xs text-slate-500 font-semibold">
                        / {{ $capacity['limit'] ? $capacity['limit'] . ' Peserta' : '∞ (Tanpa Batas)' }}
                    </span>
                </div>
                @if($capacity['limit'] !== null)
                    <div class="w-full h-2 bg-slate-200 rounded-full mt-3 overflow-hidden">
                        <div class="h-full rounded-full {{ $capacity['is_full'] ? 'bg-rose-500' : ($capacity['percentage'] >= 80 ? 'bg-amber-500' : 'bg-blue-600') }}"
                             style="width: {{ $capacity['percentage'] }}%"></div>
                    </div>
                    <span class="block text-[11px] mt-1.5 {{ $capacity['is_full'] ? 'font-bold text-rose-600' : 'text-slate-500' }}">
                        {{ $capacity['is_full'] ? 'Kapasitas Penuh' : 'Tersisa ' . $capacity['remaining'] . ' slot' }} &bull; {{ $capacity['percentage'] }}% terisi
                    </span>
                @else
                    <span class="block text-[11px] text-emerald-600 font-bold mt-2">
                        Pendaftaran tanpa batasan kuota
                    </span>
                @endif
            </div>
        </div>

        {{-- Petunjuk Visual Jendela Waktu & Status Event --}}
        @if(!$windowInfo['is_actionable'])
            <div class="p-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-xs font-semibold flex items-center gap-3">
                <span class="text-lg">⚠️</span>
                <span>Event berstatus <strong>{{ $event->status }}</strong>. Halaman ini dalam mode hanya-baca. Tombol presensi dinonaktifkan.</span>
            </div>
        @elseif($windowInfo['message'])
            <div class="p-4 rounded-xl border {{ $windowInfo['is_checkin_open'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-blue-200 bg-blue-50 text-blue-900' }} text-xs font-semibold flex items-center gap-3">
                <span class="text-lg">{{ $windowInfo['is_checkin_open'] ? '⏰' : 'ℹ️' }}</span>
                <span>{{ $windowInfo['message'] }}</span>
            </div>
        @endif

        {{-- Meta Info Grid --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-6 border-t border-slate-100 text-xs">
            {{-- Tanggal & Jam --}}
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 text-sm font-bold">
                    📅
                </div>
                <div>
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Waktu Pelaksanaan</span>
                    <span class="font-extrabold text-slate-800 text-sm block">
                        {{ $event->event_date ? $event->event_date->locale('id')->isoFormat('dddd, D MMMM Y') : 'Belum ditentukan' }}
                    </span>
                    <span class="text-slate-500 block mt-0.5">
                        {{ $event->start_time ? substr($event->start_time, 0, 5) : '--:--' }} - {{ $event->end_time ? substr($event->end_time, 0, 5) : 'Selesai' }} {{ $windowInfo['timezone_label'] }}
                    </span>
                </div>
            </div>

            {{-- Tempat Event --}}
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Lokasi</span>
                    <span class="font-extrabold text-slate-800 text-sm break-words block" title="{{ $event->location }}">
                        {{ $event->location ?: 'Belum ditentukan' }}
                    </span>
                    @if($event->maps_url)
                        <a href="{{ $event->maps_url }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 font-semibold hover:underline inline-flex items-center gap-1 mt-0.5">
                            Buka di Google Maps &nearr;
                        </a>
                    @endif
                </div>
            </div>

            {{-- Penyelenggara --}}
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                    </svg>
                </div>
                <div>
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Komunitas Penyelenggara</span>
                    <span class="font-extrabold text-slate-800 text-sm block">{{ $event->community->name ?? '-' }}</span>
                    <span class="text-slate-500 block">{{ $event->community->city ?? 'Indonesia' }}</span>
                </div>
            </div>

            {{-- Biaya pendaftaran --}}
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 text-sm font-bold">Rp</div>
                <div>
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Biaya Pendaftaran</span>
                    <span class="font-extrabold text-slate-800 text-sm block">
                        {{ $isPaidEvent ? 'Rp ' . number_format((float) $event->registration_fee, 0, ',', '.') : 'Gratis' }}
                    </span>
                    @if($isPaidEvent)
                        <span class="text-slate-500 block mt-0.5">Pembayaran transfer manual</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Aksi pengelolaan event: semua perubahan tetap memakai route/controller yang sudah ada. --}}
    <section class="rounded-2xl border border-rose-100 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="event-management-heading">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <p class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-rose-600">Pengelolaan Event</p>
                <h2 id="event-management-heading" class="mt-1 text-base font-extrabold text-slate-900">Tindakan untuk event ini</h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Kelola publikasi dan pendaftaran. Perubahan tetap mengikuti status serta validasi event.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($event->canBeEdited())
                    <a href="{{ route('penyedia-komunitas.events.edit', $event) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-50">Edit Event</a>
                @endif

                @if($event->canBePublished())
                    <form method="POST" action="{{ route('penyedia-komunitas.events.publish', $event) }}" onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Publikasikan event ini?'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-rose-700">Publikasikan</button>
                    </form>
                @endif

                @if($event->canCloseRegistration())
                    <form method="POST" action="{{ route('penyedia-komunitas.events.close-registration', $event) }}" onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Tutup pendaftaran event ini?'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-bold text-amber-800 transition hover:bg-amber-100">Tutup Pendaftaran</button>
                    </form>
                @endif

                @if($event->canBeCancelled() && $event->status !== 'draft')
                    <form method="POST" action="{{ route('penyedia-komunitas.events.cancel', $event) }}" onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Batalkan event ini? Peserta aktif akan diberi notifikasi.'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50">Batalkan Event</button>
                    </form>
                @endif

                @if($canDeleteEvent)
                    <form method="POST" action="{{ route('penyedia-komunitas.events.destroy', $event) }}" onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Hapus event ini?'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50">Hapus Event</button>
                    </form>
                @else
                    <p class="basis-full text-xs text-slate-500 lg:text-right">Event yang memiliki riwayat peserta tidak dapat dihapus. Gunakan Batalkan Event bila perlu.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- Kartu Ringkasan Status (Filter Interaktif) --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
        {{-- 1. Semua --}}
        <a href="{{ route('penyedia-komunitas.events.show', $event) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === null ? 'bg-slate-900 border-slate-900 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-slate-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === null ? 'text-slate-300' : 'text-slate-400' }}">Semua</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['total'] }}</span>
        </a>

        {{-- 2. Terdaftar --}}
        <a href="{{ route('penyedia-komunitas.events.show', [$event, 'status' => 'registered']) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === 'registered' ? 'bg-emerald-600 border-emerald-600 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-emerald-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === 'registered' ? 'text-emerald-100' : 'text-slate-400' }}">Terdaftar</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['registered'] }}</span>
        </a>

        {{-- 3. Hadir --}}
        <a href="{{ route('penyedia-komunitas.events.show', [$event, 'status' => 'attended']) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === 'attended' ? 'bg-blue-600 border-blue-600 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-blue-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === 'attended' ? 'text-blue-100' : 'text-slate-400' }}">Hadir</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['attended'] }}</span>
        </a>

        {{-- 4. Tidak Hadir --}}
        <a href="{{ route('penyedia-komunitas.events.show', [$event, 'status' => 'no_show']) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === 'no_show' ? 'bg-amber-500 border-amber-500 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-amber-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === 'no_show' ? 'text-amber-100' : 'text-slate-400' }}">Tidak Hadir</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['no_show'] }}</span>
        </a>

        {{-- 5. Menunggu Bayar --}}
        <a href="{{ route('penyedia-komunitas.events.show', [$event, 'status' => 'waiting_payment']) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === 'waiting_payment' ? 'bg-orange-500 border-orange-500 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-orange-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === 'waiting_payment' ? 'text-orange-100' : 'text-slate-400' }}">Menunggu Bayar</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['waiting_payment'] }}</span>
        </a>

        {{-- 6. Menunggu Antrean --}}
        <a href="{{ route('penyedia-komunitas.events.show', [$event, 'status' => 'waiting_list']) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === 'waiting_list' ? 'bg-indigo-600 border-indigo-600 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-indigo-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === 'waiting_list' ? 'text-indigo-100' : 'text-slate-400' }}">Antrean</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['waiting_list'] }}</span>
        </a>

        {{-- 7. Dibatalkan --}}
        <a href="{{ route('penyedia-komunitas.events.show', [$event, 'status' => 'cancelled']) }}"
           class="p-3.5 rounded-2xl border text-center transition min-h-[44px] flex flex-col justify-center {{ $filterStatus === 'cancelled' ? 'bg-rose-700 border-rose-700 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:border-rose-300' }}">
            <span class="text-[10px] font-bold uppercase tracking-wider {{ $filterStatus === 'cancelled' ? 'text-rose-100' : 'text-slate-400' }}">Dibatalkan</span>
            <span class="text-xl font-extrabold mt-0.5">{{ $statusCounts['cancelled'] }}</span>
        </a>
    </div>

    {{-- Daftar Peserta Table Card --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">
                    @if($filterStatus)
                        Daftar Peserta: {{ match($filterStatus) {
                            'registered'      => 'Terdaftar',
                            'attended'        => 'Hadir',
                            'no_show'         => 'Tidak Hadir',
                            'waiting_payment' => 'Menunggu Pembayaran',
                            'waiting_list'    => 'Menunggu Antrean',
                            'cancelled'       => 'Dibatalkan',
                            default           => ucfirst($filterStatus),
                        } }}
                    @else
                        Seluruh Peserta Event
                    @endif
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    @if($filterStatus)
                        Menampilkan hasil filter status. <a href="{{ route('penyedia-komunitas.events.show', $event) }}" class="text-blue-600 font-semibold hover:underline">Tampilkan semua status</a>
                    @else
                        Daftar pengguna yang mendaftar ke kegiatan event ini. Peserta Level 5 (All-Rounder) otomatis diprioritaskan paling atas.
                    @endif
                </p>
            </div>
            <span class="px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold self-start sm:self-auto">
                {{ $participants->total() }} Peserta
            </span>
        </div>

        @if($participants->isEmpty())
            <div class="py-16 px-6 text-center">
                <div class="w-16 h-16 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-4 text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                    </svg>
                </div>
                @if($filterStatus)
                    <h4 class="text-sm font-bold text-slate-800">Tidak Ada Peserta</h4>
                    <p class="text-xs text-slate-400 max-w-xs mx-auto mt-1">
                        Tidak ditemukan peserta dengan status filter ini.
                        <a href="{{ route('penyedia-komunitas.events.show', $event) }}" class="text-blue-600 font-semibold hover:underline block mt-1">Kembali ke semua status</a>
                    </p>
                @else
                    <h4 class="text-sm font-bold text-slate-800">Belum Ada Peserta</h4>
                    <p class="text-xs text-slate-400 max-w-xs mx-auto mt-1">
                        Peserta yang telah mendaftar akan tercatat secara otomatis di tabel ini.
                    </p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs min-w-[700px]">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 uppercase tracking-wider font-bold border-b border-slate-100">
                            <th class="py-3 px-5 w-12">No</th>
                            <th class="py-3 px-5">Peserta</th>
                            <th class="py-3 px-5">Status</th>
                            @if($isPaidEvent)
                                <th class="py-3 px-5">Pembayaran</th>
                            @endif
                            <th class="py-3 px-5">Waktu Daftar</th>
                            <th class="py-3 px-5">Presensi</th>
                            <th class="py-3 px-5 text-right min-w-[200px]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @foreach($participants as $index => $participant)
                            @php
                                $paymentInfo = $paymentDisplay[$participant->id] ?? [];
                                $participantPayment = $paymentInfo['payment'] ?? null;
                                $blockInfo = $participantBlockDisplay[$participant->id] ?? ['is_blocked' => false, 'label' => null];
                                $badgeConfig = match($participant->status) {
                                    'registered'      => ['label' => 'Terdaftar', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                    'attended'        => ['label' => 'Hadir', 'class' => 'bg-blue-50 text-blue-700 border-blue-200'],
                                    'no_show'         => ['label' => 'Tidak Hadir', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
                                    'waiting_payment' => ['label' => 'Menunggu Pembayaran', 'class' => 'bg-orange-50 text-orange-700 border-orange-200'],
                                    'waiting_list'    => ['label' => 'Menunggu Antrean', 'class' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
                                    'cancelled'       => ['label' => 'Dibatalkan', 'class' => 'bg-slate-100 text-slate-600 border-slate-200'],
                                    default           => ['label' => ucfirst($participant->status), 'class' => 'bg-slate-100 text-slate-600 border-slate-200'],
                                };

                                $att = $participant->attendance;
                                $checkInTimeStr = $att?->check_in_at
                                    ? $att->check_in_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i')
                                    : null;

                                // Avatar URL (aman tanpa data pribadi lain)
                                $avatarUrl = null;
                                if ($participant->user?->avatar) {
                                    $avatarUrl = \Illuminate\Support\Str::startsWith($participant->user->avatar, ['http://', 'https://'])
                                        ? $participant->user->avatar
                                        : \Illuminate\Support\Facades\Storage::url($participant->user->avatar);
                                }

                                $pLevel = $participantLevels[$participant->id] ?? ['level' => 1, 'name' => 'Pemula'];
                                $isPriorityLevel5 = ($pLevel['level'] ?? 1) >= 5;
                            @endphp
                            <tr class="{{ $isPriorityLevel5 ? 'bg-cyan-50/40 hover:bg-cyan-50/70' : 'hover:bg-slate-50/70' }} transition-colors">
                                <td class="py-3.5 px-5 font-semibold text-slate-400">
                                    {{ $participants->firstItem() + $index }}
                                </td>
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center gap-3">
                                        @if($avatarUrl)
                                            <img src="{{ $avatarUrl }}"
                                                 alt=""
                                                 class="w-9 h-9 rounded-full object-cover shrink-0 bg-slate-100 border border-slate-200">
                                        @else
                                            <div class="w-9 h-9 rounded-full bg-rose-100 text-rose-700 font-bold flex items-center justify-center shrink-0 text-sm border border-rose-200">
                                                {{ strtoupper(substr($participant->user->name ?? 'P', 0, 1)) }}
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <span class="block font-bold text-slate-900 truncate max-w-xs text-sm">
                                                {{ $participant->user->name ?? 'Peserta #' . $participant->user_id }}
                                            </span>
                                            <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                                @if($isPriorityLevel5)
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-gradient-to-r from-blue-600 to-cyan-500 text-white text-[10px] font-extrabold shadow-xs">
                                                        ★ Prioritas · Level 5 ({{ $pLevel['name'] }})
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-semibold">
                                                        Level {{ $pLevel['level'] }} · {{ $pLevel['name'] }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $badgeConfig['class'] }}">
                                        {{ $badgeConfig['label'] }}
                                    </span>
                                </td>
                                @if($isPaidEvent)
                                    @php
                                        $paymentBadge = match($participantPayment?->status) {
                                            'awaiting_proof' => ['Menunggu bukti', 'bg-amber-50 text-amber-700 border-amber-200'],
                                            'proof_uploaded' => ['Bukti diunggah', 'bg-blue-50 text-blue-700 border-blue-200'],
                                            'approved' => ['Lunas', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                            'rejected' => ['Ditolak', 'bg-rose-50 text-rose-700 border-rose-200'],
                                            'expired' => ['Kedaluwarsa', 'bg-slate-100 text-slate-600 border-slate-200'],
                                            default => [$participant->status === 'waiting_payment' ? 'Menunggu bukti' : '—', 'bg-slate-50 text-slate-500 border-slate-200'],
                                        };
                                    @endphp
                                    <td class="py-3.5 px-5 whitespace-nowrap">
                                        <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $paymentBadge[1] }}">{{ $paymentBadge[0] }}</span>
                                        @if($paymentInfo['deadline'] ?? false)
                                            <p class="mt-2 text-xs text-slate-600 whitespace-normal">Batas pembayaran: <strong>{{ $paymentInfo['deadline'] }}</strong></p>
                                        @endif
                                        @if($paymentInfo['remaining'] ?? false)
                                            <p class="mt-1 text-xs font-bold text-rose-700">{{ $paymentInfo['remaining'] }}</p>
                                        @endif
                                        @if($paymentInfo['slot_released_message'] ?? false)
                                            <p class="mt-2 max-w-xs whitespace-normal rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800">{{ $paymentInfo['slot_released_message'] }}</p>
                                        @elseif($participantPayment?->status === \App\Models\Payment::STATUS_PROOF_UPLOADED)
                                            <p class="mt-2 text-xs text-slate-500">Menunggu pemeriksaan penerima.</p>
                                        @endif
                                        @if($participantPayment && $participant->status === 'waiting_payment' && $participantPayment->status === \App\Models\Payment::STATUS_PROOF_UPLOADED)
                                            <div class="mt-3 min-w-64 max-w-sm whitespace-normal rounded-xl border border-blue-100 bg-blue-50/60 p-3 text-xs text-slate-600">
                                                <p>Nama pengirim: <strong class="text-slate-800">{{ $participantPayment->sender_name ?: 'Belum diisi' }}</strong></p>
                                                <p class="mt-1">Jumlah: <strong class="text-slate-800">Rp {{ number_format((float) $participantPayment->amount, 0, ',', '.') }}</strong></p>
                                                <p class="mt-1">Waktu transfer: <strong class="text-slate-800">{{ $participantPayment->transferred_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') ?? '—' }} {{ $participantPayment->transferred_at ? 'WIB' : '' }}</strong></p>
                                                @if($participantPayment->method === \App\Models\Payment::METHOD_VIRTUAL_ACCOUNT)
                                                    <p class="mt-2">Tujuan transfer:</p>
                                                    <p class="mt-1 break-words font-semibold text-slate-800">{{ $participantPayment->destination_bank ?: 'Transfer bank' }} · {{ $participantPayment->destination_account ?: '—' }}</p>
                                                    <p class="mt-1 break-words">Atas nama {{ $participantPayment->destination_name ?: '—' }}</p>
                                                @else
                                                    @php
                                                        $destinationQrisUrl = $participantPayment->destination_qris
                                                            ? (\Illuminate\Support\Str::startsWith($participantPayment->destination_qris, ['http://', 'https://'])
                                                                ? $participantPayment->destination_qris
                                                                : url('/media/' . ltrim($participantPayment->destination_qris, '/')))
                                                            : null;
                                                    @endphp
                                                    <p class="mt-2">Tujuan transfer: <strong class="text-slate-800">QRIS</strong></p>
                                                    @if($destinationQrisUrl)
                                                        <img src="{{ $destinationQrisUrl }}" alt="QRIS tujuan pembayaran event" class="mt-2 max-h-32 max-w-full rounded-lg border border-slate-200 object-contain">
                                                    @endif
                                                @endif
                                                @if($participantPayment->proof_path)
                                                    <a href="{{ route('payments.proof', $participantPayment) }}" target="_blank" rel="noopener" class="mt-2 inline-flex min-h-10 items-center font-bold text-blue-700 underline">Lihat bukti transfer</a>
                                                @endif
                                            </div>
                                        @elseif($participantPayment?->status === \App\Models\Payment::STATUS_REJECTED && $participantPayment->rejection_reason)
                                            <p class="mt-2 max-w-xs whitespace-normal text-xs text-rose-700">Alasan penolakan: {{ $participantPayment->rejection_reason }}</p>
                                        @endif
                                    </td>
                                @endif
                                <td class="py-3.5 px-5 text-slate-500 whitespace-nowrap">
                                    {{ $participant->registered_at ? $participant->registered_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') : '-' }}
                                </td>
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    @if($checkInTimeStr)
                                        <span class="inline-flex items-center gap-1 text-emerald-700 font-bold text-xs">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                            </svg>
                                            {{ $checkInTimeStr }} {{ $windowInfo['timezone_label'] }}
                                        </span>
                                    @else
                                        <span class="text-slate-300 font-medium">—</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 text-right min-w-[220px]">
                                    @if($blockInfo['is_blocked'])
                                        <p class="mb-2 break-words text-xs font-semibold text-rose-700">{{ $blockInfo['label'] }}</p>
                                    @endif
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <x-penyedia-komunitas.participant-actions :participant="$participant" />

                                        @if($participant->status === 'registered')
                                            {{-- Tombol Hadir --}}
                                            @if($windowInfo['is_actionable'] && $windowInfo['is_checkin_open'])
                                                <button type="button"
                                                        @click="openConfirm('{{ route('penyedia-komunitas.events.checkin.manual', [$event, $participant]) }}', 'Konfirmasi Kehadiran', 'Tandai {{ addslashes($participant->user->name ?? 'peserta ini') }} sebagai HADIR?', 'Ya, Tandai Hadir', 'bg-emerald-600 hover:bg-emerald-700')"
                                                        class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 text-xs font-bold transition min-h-[44px] inline-flex items-center gap-1.5"
                                                        title="Tandai Hadir">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <span>Hadir</span>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="px-3 py-2 rounded-xl bg-slate-100 text-slate-400 border border-slate-200 text-xs font-bold cursor-not-allowed min-h-[44px] inline-flex items-center gap-1.5"
                                                        title="{{ $windowInfo['message'] ?: 'Check-in tidak dapat dilakukan saat ini' }}">
                                                    <span>Hadir</span>
                                                </button>
                                            @endif

                                            {{-- Tombol Tidak Hadir --}}
                                            @if($windowInfo['is_actionable'] && $windowInfo['is_noshow_open'])
                                                <button type="button"
                                                        @click="openConfirm('{{ route('penyedia-komunitas.events.mark-no-show', [$event, $participant]) }}', 'Konfirmasi Tidak Hadir', 'Tandai {{ addslashes($participant->user->name ?? 'peserta ini') }} sebagai TIDAK HADIR? Kursi peserta akan dilepas.', 'Ya, Tandai Tidak Hadir', 'bg-rose-600 hover:bg-rose-700')"
                                                        class="px-3 py-2 rounded-xl bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 text-xs font-bold transition min-h-[44px] inline-flex items-center gap-1.5"
                                                        title="Tandai Tidak Hadir">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                    <span>Tidak Hadir</span>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="px-3 py-2 rounded-xl bg-slate-100 text-slate-400 border border-slate-200 text-xs font-bold cursor-not-allowed min-h-[44px] inline-flex items-center gap-1.5"
                                                        title="Penandaan tidak hadir hanya dapat dilakukan setelah acara dimulai">
                                                    <span>Tidak Hadir</span>
                                                </button>
                                            @endif

                                        @elseif($participant->status === 'no_show')
                                            {{-- Koreksi Hadir --}}
                                            @if($windowInfo['is_actionable'] && $windowInfo['is_checkin_open'])
                                                <button type="button"
                                                        @click="openConfirm('{{ route('penyedia-komunitas.events.checkin.manual', [$event, $participant]) }}', 'Koreksi Kehadiran', 'Koreksi status {{ addslashes($participant->user->name ?? 'peserta ini') }} menjadi HADIR? Poin dan kursi akan disesuaikan.', 'Ya, Koreksi Hadir', 'bg-emerald-600 hover:bg-emerald-700')"
                                                        class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 text-xs font-bold transition min-h-[44px] inline-flex items-center gap-1.5"
                                                        title="Koreksi Menjadi Hadir">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <span>Koreksi Hadir</span>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="px-3 py-2 rounded-xl bg-slate-100 text-slate-400 border border-slate-200 text-xs font-bold cursor-not-allowed min-h-[44px] inline-flex items-center gap-1.5"
                                                        title="{{ $windowInfo['message'] ?: 'Check-in tidak dapat dilakukan saat ini' }}">
                                                    <span>Koreksi Hadir</span>
                                                </button>
                                            @endif

                                        @elseif($participant->status === 'attended')
                                            <span class="inline-flex items-center gap-1 text-emerald-700 font-bold text-xs py-2">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                </svg>
                                                <span>Sudah Hadir</span>
                                            </span>

                                        @elseif($participant->status === 'waiting_payment')
                                            @if($isPaidEvent && $participantPayment?->status === \App\Models\Payment::STATUS_PROOF_UPLOADED)
                                                <div class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center">
                                                    @if($paymentInfo['can_approve'] ?? false)
                                                        <form method="POST" action="{{ route('penyedia-komunitas.pembayaran.approve', $participantPayment) }}" onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Setujui pembayaran ini dan konfirmasi pendaftaran peserta?'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                                                            @csrf
                                                            <input type="hidden" name="return_event_id" value="{{ $event->getKey() }}">
                                                            <button type="submit" class="inline-flex min-h-10 w-full items-center justify-center rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-emerald-700 sm:w-auto">Setujui</button>
                                                        </form>
                                                    @else
                                                        <p class="max-w-[12rem] whitespace-normal text-xs font-semibold text-rose-700">Kuota penuh.</p>
                                                    @endif
                                                    <form method="POST" action="{{ route('penyedia-komunitas.pembayaran.reject', $participantPayment) }}" onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Tolak bukti transfer ini? Peserta dapat melihat alasan penolakan.'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;" class="flex min-w-56 flex-col gap-2">
                                                        @csrf
                                                        <input type="hidden" name="return_event_id" value="{{ $event->getKey() }}">
                                                        <label for="payment-reason-{{ $participantPayment->getKey() }}" class="sr-only">Alasan penolakan (minimal 10 karakter)</label>
                                                        <input id="payment-reason-{{ $participantPayment->getKey() }}" name="reason" type="text" minlength="10" maxlength="1000" required value="{{ old('reason') }}" placeholder="Alasan penolakan (min. 10 karakter)" class="min-h-10 min-w-0 rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-100">
                                                        <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50">Tolak bukti</button>
                                                    </form>
                                                </div>
                                            @else
                                                <span class="text-xs text-slate-400 font-medium py-2">Menunggu pembayaran</span>
                                            @endif

                                        @elseif($participant->status === 'waiting_list')
                                            <span class="text-xs text-slate-400 font-medium py-2">Menunggu antrean</span>

                                        @elseif($participant->status === 'cancelled')
                                            <span class="text-xs text-slate-400 font-medium py-2">Pendaftaran dibatalkan</span>
                                        @endif

                                        @if(!$blockInfo['is_blocked'])
                                            <form method="POST"
                                                  action="{{ route('penyedia-komunitas.events.participants.block', [$event, $participant]) }}"
                                                  onsubmit="if(this.dataset.submitting==='true')return false;if(!confirm('Peserta tidak bisa mendaftar ke jadwal dan event komunitas ini selama 1 hari.'))return false;this.dataset.submitting='true';this.querySelector('button[type=submit]').disabled=true;">
                                                @csrf
                                                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-60">Blokir 1 hari</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Paginasi --}}
            @if($participants->hasPages())
                <div class="p-4 sm:p-5 border-t border-slate-100">
                    {{ $participants->links() }}
                </div>
            @endif
        @endif
    </div>

    <x-penyedia-komunitas.participant-report-profile-modals />

    {{-- Modal Konfirmasi Aksi Presensi (Single Alpine Modal) --}}
    <div x-show="confirmModalOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4"
             @click.away="if (!isSubmitting) confirmModalOpen = false">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center font-bold text-lg shrink-0">
                    📋
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900" x-text="confirmTitle"></h3>
                    <p class="text-xs text-slate-500 mt-0.5" x-text="confirmMessage"></p>
                </div>
            </div>

            <form :action="confirmActionUrl" method="POST" @submit="isSubmitting = true">
                @csrf
                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button"
                            @click="confirmModalOpen = false"
                            :disabled="isSubmitting"
                            class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 min-h-[44px] transition">
                        Batal
                    </button>
                    <button type="submit"
                            :disabled="isSubmitting"
                            :class="confirmBtnClass"
                            class="px-4 py-2.5 rounded-xl text-white text-xs font-bold shadow-md min-h-[44px] inline-flex items-center gap-2 transition disabled:opacity-50">
                        <span x-show="isSubmitting" class="animate-spin inline-block w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full"></span>
                        <span x-text="confirmBtnText"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
