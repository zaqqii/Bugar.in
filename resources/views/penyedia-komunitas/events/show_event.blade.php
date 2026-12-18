@extends('layouts.penyedia-komunitas')

@section('title', 'Kelola Event: ' . $event->title . ' - Penyedia Komunitas')

@section('content')
<div class="max-w-6xl mx-auto pb-16 space-y-6" x-data="{
    confirmModalOpen: false,
    confirmActionUrl: '',
    confirmMethod: 'POST',
    confirmReturnEventId: null,
    confirmReason: null,
    confirmTitle: '',
    confirmMessage: '',
    confirmBtnText: '',
    confirmBtnClass: '',
    isSubmitting: false,
    openConfirm(url, title, message, btnText, btnClass, method = 'POST', returnEventId = null, reason = null) {
        this.confirmActionUrl = url;
        this.confirmMethod = method;
        this.confirmReturnEventId = returnEventId;
        this.confirmReason = reason;
        this.confirmTitle = title;
        this.confirmMessage = message;
        this.confirmBtnText = btnText;
        this.confirmBtnClass = btnClass;
        this.isSubmitting = false;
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
                    <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-primary-50 text-primary-700 text-xs font-bold uppercase tracking-wider">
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
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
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
                    <span class="text-3xl font-extrabold {{ $capacity['is_full'] ? 'text-amber-700' : 'text-slate-900' }}">
                        {{ $capacity['filled'] }}
                    </span>
                    <span class="text-xs text-slate-500 font-semibold">
                        / {{ $capacity['limit'] ? $capacity['limit'] . ' Peserta' : '∞ (Tanpa Batas)' }}
                    </span>
                </div>
                @if($capacity['limit'] !== null)
                    <div class="w-full h-2 bg-slate-200 rounded-full mt-3 overflow-hidden">
                        <div class="h-full rounded-full {{ $capacity['is_full'] ? 'bg-amber-500' : ($capacity['percentage'] >= 80 ? 'bg-amber-500' : 'bg-blue-600') }}"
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
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                </svg>
                <span>Event berstatus <strong>{{ $event->status }}</strong>. Halaman ini dalam mode hanya-baca. Tombol presensi dinonaktifkan.</span>
            </div>
        @elseif($windowInfo['message'])
            <div class="p-4 rounded-xl border {{ $windowInfo['is_checkin_open'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-blue-200 bg-blue-50 text-blue-900' }} text-xs font-semibold flex items-center gap-3">
                @if($windowInfo['is_checkin_open'])
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                @else
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                    </svg>
                @endif
                <span>{{ $windowInfo['message'] }}</span>
            </div>
        @endif

        {{-- Meta Info Grid --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-6 border-t border-slate-100 text-xs">
            {{-- Tanggal & Jam --}}
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                    </svg>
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
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="event-management-heading">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <p class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-primary-600">Pengelolaan Event</p>
                <h2 id="event-management-heading" class="mt-1 text-base font-extrabold text-slate-900">Tindakan untuk event ini</h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Kelola publikasi dan pendaftaran. Perubahan tetap mengikuti status serta validasi event.</p>
            </div>
            <div class="flex flex-col items-start lg:items-end gap-2 shrink-0">
                <div class="flex flex-wrap lg:justify-end gap-2">
                    @if($event->canBePublished())
                        <button type="button"
                                @click="openConfirm('{{ route('penyedia-komunitas.events.publish', $event) }}', 'Publikasikan Event?', 'Event ini akan ditampilkan kepada anggota komunitas dan siap menerima pendaftaran.', 'Ya, Publikasikan', 'bg-primary-600 hover:bg-primary-700', 'POST')"
                                class="inline-flex min-h-10 items-center justify-center rounded-xl bg-primary-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-primary-700">
                            Publikasikan
                        </button>
                    @endif

                    @if($event->canCloseRegistration())
                        <button type="button"
                                @click="openConfirm('{{ route('penyedia-komunitas.events.close-registration', $event) }}', 'Tutup Pendaftaran Event?', 'Peserta baru tidak dapat mendaftar setelah pendaftaran ditutup.', 'Ya, Tutup Pendaftaran', 'bg-amber-600 hover:bg-amber-700', 'POST')"
                                class="inline-flex min-h-10 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-bold text-amber-800 transition hover:bg-amber-100">
                            Tutup Pendaftaran
                        </button>
                    @endif

                    @if($event->canBeCancelled() && $event->status !== 'draft')
                        <button type="button"
                                @click="openConfirm('{{ route('penyedia-komunitas.events.cancel', $event) }}', 'Batalkan Event?', 'Event ini akan dibatalkan dan peserta aktif akan diberi notifikasi.', 'Ya, Batalkan Event', 'bg-amber-600 hover:bg-amber-700', 'POST')"
                                class="inline-flex min-h-10 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-bold text-amber-800 transition hover:bg-amber-100">
                            Batalkan Event
                        </button>
                    @endif

                    @if($canDeleteEvent)
                        <button type="button"
                                @click="openConfirm('{{ route('penyedia-komunitas.events.destroy', $event) }}', 'Hapus Event?', 'Event ini akan dihapus permanen dari daftar event komunitas.', 'Ya, Hapus Event', 'bg-red-600 hover:bg-red-700', 'DELETE')"
                                class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 transition hover:border-red-200 hover:bg-red-50 hover:text-red-700">
                            Hapus Event
                        </button>
                    @endif
                </div>
        @if(!$canDeleteEvent)
                    <p class="text-xs text-slate-500 lg:text-right">Event yang memiliki riwayat peserta tidak dapat dihapus. Gunakan Batalkan Event bila perlu.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- Inline Edit Event (mirip Ubah jadwal di halaman detail jadwal) --}}
    @if($event->canBeEdited())
        @php
            $parsed = $parsed ?? [];
            $editCapacityType = old('capacity_type', $event->capacity === null ? 'unlimited' : 'limited');
            $editIsPaid = old('is_paid', (float) ($event->registration_fee ?? 0) > 0 ? '1' : '0');
            $editPaymentCategory = old('payment_category', in_array($event->payment_category ?? null, ['bank', 'qris'], true)
                ? $event->payment_category
                : ((!empty($event->qris_image) || (!$event->payment_account && !empty($event->community?->payment_qris_image))) ? 'qris' : 'bank'));
            $editFormErrors = $errors->hasAny([
                'title', 'type', 'description', 'rundown', 'cover_image',
                'event_date', 'registration_close_at', 'timezone', 'start_time', 'end_time',
                'location', 'maps_url', 'capacity', 'registration_fee',
                'payment_category', 'payment_method', 'payment_account', 'payment_account_name',
                'qris_image', 'requirements', 'organizer_contact',
            ]);
        @endphp
        <details class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden" @if($editFormErrors) open @endif>
            <summary class="cursor-pointer list-none flex items-center justify-between gap-3 p-5 sm:p-6 hover:bg-primary-50/40">
                <span>
                    <span class="block text-sm font-extrabold text-slate-900">Ubah event</span>
                    <span class="block text-xs text-slate-500 mt-1">Edit detail event, waktu pelaksanaan, kuota, dan pengaturan pendaftaran.</span>
                </span>
                <span class="shrink-0 text-primary-600 font-bold text-sm">Buka form</span>
            </summary>
            <div class="border-t border-slate-100 p-4 sm:p-6"
                 x-data="{
                     capacityType: @js($editCapacityType),
                     isPaid: @js($editIsPaid),
                     paymentCategory: @js($editPaymentCategory),
                     paymentAccount: @js(old('payment_account', $event->payment_account ?: ($parsed['payment_account'] ?? $event->community?->payment_account ?? ''))),
                     paymentAccountName: @js(old('payment_account_name', $event->payment_account_name ?: ($event->community?->payment_account_name ?? '')))
                 }">
                <form method="POST" action="{{ route('penyedia-komunitas.events.update', $event) }}" enctype="multipart/form-data" class="space-y-5">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="action" value="{{ $event->status === 'draft' ? 'draft' : 'publish' }}">
                    <input type="hidden" name="status" value="{{ $event->status === 'draft' ? 'draft' : 'published' }}">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label for="inline_title" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Judul Event <span class="text-red-500">*</span></label>
                            <input type="text" id="inline_title" name="title" maxlength="80" required
                                   value="{{ old('title', $event->title) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>

                        <div>
                            <label for="inline_type" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Jenis Event <span class="text-red-500">*</span></label>
                            <select id="inline_type" name="type" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary-500">
                                @foreach(['fun_match' => 'Fun Match', 'tournament' => 'Turnamen', 'gathering' => 'Gathering', 'workshop' => 'Workshop', 'other' => 'Lainnya'] as $typeVal => $typeLabel)
                                    <option value="{{ $typeVal }}" {{ old('type', $event->type) === $typeVal ? 'selected' : '' }}>{{ $typeLabel }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="inline_cover_image" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Ganti Cover Event (Opsional)</label>
                            <input type="file" id="inline_cover_image" name="cover_image" accept="image/jpeg,image/png,image/jpg,image/webp"
                                   class="block w-full rounded-xl border border-slate-200 bg-white text-xs text-slate-600 file:mr-3 file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:font-bold file:text-primary-700">
                        </div>

                        <div class="sm:col-span-2">
                            <label for="inline_description" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Deskripsi Event <span class="text-red-500">*</span></label>
                            <textarea id="inline_description" name="description" rows="3" maxlength="5000" required
                                      class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">{{ old('description', $parsed['description'] ?? $event->description) }}</textarea>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="inline_rundown" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Rundown Acara (Opsional)</label>
                            <textarea id="inline_rundown" name="rundown" rows="2" maxlength="5000"
                                      class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">{{ old('rundown', $parsed['rundown'] ?? '') }}</textarea>
                        </div>

                        <div>
                            <label for="inline_event_date" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Tanggal Event <span class="text-red-500">*</span></label>
                            <input type="date" id="inline_event_date" name="event_date" required
                                   value="{{ old('event_date', $event->event_date?->format('Y-m-d')) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>

                        <div>
                            <label for="inline_registration_close_at" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Batas Pendaftaran <span class="text-red-500">*</span></label>
                            <input type="date" id="inline_registration_close_at" name="registration_close_at" required
                                   value="{{ old('registration_close_at', $event->registration_close_at?->format('Y-m-d')) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>

                        <div class="grid grid-cols-3 gap-2 sm:col-span-2">
                            <div>
                                <label for="inline_timezone" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Zona Waktu</label>
                                <select id="inline_timezone" name="timezone" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary-500">
                                    @foreach(['WIB', 'WITA', 'WIT'] as $tzOpt)
                                        <option value="{{ $tzOpt }}" {{ old('timezone', $parsed['timezone'] ?? 'WIB') === $tzOpt ? 'selected' : '' }}>{{ $tzOpt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="inline_start_time" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Jam Mulai <span class="text-red-500">*</span></label>
                                <input type="time" id="inline_start_time" name="start_time" required
                                       value="{{ old('start_time', $event->start_time ? substr($event->start_time, 0, 5) : '') }}"
                                       class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            </div>
                            <div>
                                <label for="inline_end_time" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Jam Selesai</label>
                                <input type="time" id="inline_end_time" name="end_time"
                                       value="{{ old('end_time', $event->end_time ? substr($event->end_time, 0, 5) : '') }}"
                                       class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            </div>
                        </div>

                        <div>
                            <label for="inline_location" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Lokasi <span class="text-red-500">*</span></label>
                            <input type="text" id="inline_location" name="location" maxlength="255" required
                                   value="{{ old('location', $event->location) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>

                        <div>
                            <label for="inline_maps_url" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Tautan Maps (Opsional)</label>
                            <input type="url" id="inline_maps_url" name="maps_url" maxlength="255"
                                   value="{{ old('maps_url', $event->maps_url) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Kapasitas Peserta</label>
                            <div class="flex items-center gap-3">
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <input type="radio" name="capacity_type" value="unlimited" x-model="capacityType" class="text-primary-600 focus:ring-primary-500">
                                    <span>Tanpa Batas</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <input type="radio" name="capacity_type" value="limited" x-model="capacityType" class="text-primary-600 focus:ring-primary-500">
                                    <span>Batasi Kuota</span>
                                </label>
                            </div>
                            <div x-show="capacityType === 'limited'" class="mt-2">
                                <input type="number" name="capacity" min="1" max="100000"
                                       :disabled="capacityType !== 'limited'"
                                       :required="capacityType === 'limited'"
                                       value="{{ old('capacity', $event->capacity ?? 20) }}"
                                       placeholder="Contoh: 20"
                                       class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Biaya Pendaftaran</label>
                            <div class="flex items-center gap-3">
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <input type="radio" name="is_paid" value="0" x-model="isPaid" class="text-primary-600 focus:ring-primary-500">
                                    <span>Gratis</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <input type="radio" name="is_paid" value="1" x-model="isPaid" class="text-primary-600 focus:ring-primary-500">
                                    <span>Berbayar</span>
                                </label>
                            </div>
                            <div x-show="isPaid === '1'" class="mt-2">
                                <input type="number" name="registration_fee" min="1" max="9999999" step="1"
                                       :disabled="isPaid !== '1'"
                                       value="{{ old('registration_fee', (int) ($event->registration_fee ?? 0)) }}"
                                       placeholder="Nominal Rp"
                                       class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                            </div>
                        </div>

                        <div x-show="isPaid === '1'" class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50/60 p-4 space-y-3">
                            <div class="flex items-center gap-4">
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <input type="radio" name="payment_category" value="bank" x-model="paymentCategory" :disabled="isPaid !== '1'" class="text-primary-600 focus:ring-primary-500">
                                    <span>Transfer Bank / VA</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <input type="radio" name="payment_category" value="qris" x-model="paymentCategory" :disabled="isPaid !== '1'" class="text-primary-600 focus:ring-primary-500">
                                    <span>QRIS</span>
                                </label>
                            </div>
                            <div x-show="paymentCategory === 'bank'" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <input type="text" name="payment_method" :disabled="isPaid !== '1' || paymentCategory !== 'bank'"
                                       value="{{ old('payment_method', $event->payment_method ?: ($event->community?->payment_bank ?? '')) }}"
                                       placeholder="Nama Bank"
                                       class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-primary-500">
                                <input type="text" name="payment_account" x-model="paymentAccount" inputmode="numeric" maxlength="20"
                                       :disabled="isPaid !== '1' || paymentCategory !== 'bank'"
                                       @input="paymentAccount = ($event.target.value || '').replace(/[^0-9]/g, '').slice(0, 20)"
                                       placeholder="Nomor VA / Rekening (angka)"
                                       class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-primary-500">
                                <input type="text" name="payment_account_name" x-model="paymentAccountName" maxlength="255"
                                       :disabled="isPaid !== '1' || paymentCategory !== 'bank'"
                                       @input="paymentAccountName = ($event.target.value || '').replace(/[0-9]/g, '')"
                                       placeholder="Nama Pemilik (huruf)"
                                       class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-primary-500">
                            </div>
                            <div x-show="paymentCategory === 'qris'">
                                <input type="file" name="qris_image" accept="image/jpeg,image/png,image/jpg,image/webp" :disabled="isPaid !== '1' || paymentCategory !== 'qris'"
                                       class="block w-full rounded-xl border border-slate-200 bg-white text-xs text-slate-600 file:mr-3 file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:font-bold file:text-primary-700">
                            </div>
                        </div>

                        <div>
                            <label for="inline_organizer_contact" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Kontak Panitia (Opsional)</label>
                            <input type="text" id="inline_organizer_contact" name="organizer_contact" maxlength="255"
                                   value="{{ old('organizer_contact', $parsed['organizer_contact'] ?? '') }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>

                        <div>
                            <label for="inline_requirements" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Persyaratan Peserta (Opsional)</label>
                            <input type="text" id="inline_requirements" name="requirements" maxlength="5000"
                                   value="{{ old('requirements', $parsed['requirements'] ?? $event->requirements) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
                        </div>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3 border-t border-slate-100 pt-4">
                        <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white font-bold text-sm transition">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </details>
    @endif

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
        <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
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
            <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                <form method="GET" action="{{ route('penyedia-komunitas.events.show', $event) }}" class="flex items-center gap-2">
                    @if($filterStatus)
                        <input type="hidden" name="status" value="{{ $filterStatus }}">
                    @endif
                    <div class="relative flex-1 sm:w-56">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                            </svg>
                        </span>
                        <input type="search"
                               name="search"
                               value="{{ $participantSearch ?? '' }}"
                               placeholder="Cari nama peserta..."
                               aria-label="Cari nama peserta"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-8 pr-3 text-xs font-medium text-slate-700 focus:border-primary-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary-100">
                    </div>
                    <button type="submit" class="inline-flex h-9 items-center justify-center rounded-xl bg-primary-600 px-3 text-xs font-bold text-white transition hover:bg-primary-700">
                        Cari
                    </button>
                    @if(!empty($participantSearch))
                        <a href="{{ route('penyedia-komunitas.events.show', array_filter(['event' => $event, 'status' => $filterStatus])) }}"
                           class="inline-flex h-9 items-center justify-center rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            Reset
                        </a>
                    @endif
                </form>
                <span class="px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold self-start sm:self-auto whitespace-nowrap">
                    {{ $participants->total() }} Peserta
                </span>
            </div>
        </div>

        @if($participants->isEmpty())
            <div class="py-16 px-6 text-center">
                <div class="w-16 h-16 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-4 text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                    </svg>
                </div>
                @if(!empty($participantSearch) || $filterStatus)
                    <h4 class="text-sm font-bold text-slate-800">Tidak Ada Peserta yang Cocok</h4>
                    <p class="text-xs text-slate-400 max-w-xs mx-auto mt-1">
                        Tidak ditemukan peserta dengan nama atau status filter tersebut.
                        <a href="{{ route('penyedia-komunitas.events.show', $event) }}" class="text-blue-600 font-semibold hover:underline block mt-1">Tampilkan semua peserta</a>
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
                            <th class="py-3 px-4 w-12">No</th>
                            <th class="py-3 px-4 min-w-[230px]">Peserta</th>
                            <th class="py-3 px-5">Status</th>
                            @if($isPaidEvent)
                                <th class="py-3 px-5">Pembayaran</th>
                            @endif
                            <th class="py-3 px-5">Waktu Daftar</th>
                            <th class="py-3 px-5">Presensi</th>
                            <th class="py-3 px-5 text-center min-w-[200px]">Aksi</th>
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
                                            <div class="w-9 h-9 rounded-full bg-primary-100 text-primary-700 font-bold flex items-center justify-center shrink-0 text-sm border border-primary-200">
                                                {{ strtoupper(substr($participant->user->name ?? 'P', 0, 1)) }}
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <span class="block font-bold text-slate-900 truncate max-w-xs text-sm">
                                                {{ $participant->user->name ?? 'Peserta #' . $participant->user_id }}
                                            </span>
                                            <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                                @if($isPriorityLevel5)
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-gradient-to-r from-blue-600 to-cyan-500 text-white text-[10px] font-extrabold whitespace-nowrap shadow-xs">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" viewBox="0 0 24 24" fill="currentColor">
                                                            <path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.007 5.404.433c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.433 2.082-5.006z" clip-rule="evenodd" />
                                                        </svg>
                                                        Prioritas · Level 5 ({{ $pLevel['name'] }})
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-semibold whitespace-nowrap">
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
                                <td class="py-3.5 px-5 text-center min-w-[200px]">
                                    @if($blockInfo['is_blocked'])
                                        <p class="mb-2 break-words text-[11px] font-semibold text-amber-700">{{ $blockInfo['label'] }}</p>
                                    @endif
                                    <div class="flex flex-wrap lg:flex-nowrap items-center justify-center gap-1.5">
                                        <x-penyedia-komunitas.participant-actions :participant="$participant" />

                                        @if($participant->status === 'registered')
                                            {{-- Tombol Hadir --}}
                                            @if($windowInfo['is_actionable'] && $windowInfo['is_checkin_open'])
                                                <button type="button"
                                                        @click="openConfirm('{{ route('penyedia-komunitas.events.checkin.manual', [$event, $participant]) }}', 'Konfirmasi Kehadiran', 'Tandai {{ addslashes($participant->user->name ?? 'peserta ini') }} sebagai HADIR?', 'Ya, Tandai Hadir', 'bg-emerald-600 hover:bg-emerald-700')"
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 px-2.5 text-[11px] font-semibold whitespace-nowrap transition"
                                                        title="Tandai Hadir">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <span>Hadir</span>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-slate-100 text-slate-400 border border-slate-200 px-2.5 text-[11px] font-semibold whitespace-nowrap cursor-not-allowed"
                                                        title="{{ $windowInfo['message'] ?: 'Presensi manual belum dapat dilakukan saat ini' }}">
                                                    <span>Hadir</span>
                                                </button>
                                            @endif

                                            {{-- Tombol Tidak Hadir --}}
                                            @if($windowInfo['is_actionable'] && $windowInfo['is_noshow_open'])
                                                <button type="button"
                                                        @click="openConfirm('{{ route('penyedia-komunitas.events.mark-no-show', [$event, $participant]) }}', 'Konfirmasi Tidak Hadir', 'Tandai {{ addslashes($participant->user->name ?? 'peserta ini') }} sebagai TIDAK HADIR? Kursi peserta akan dilepas.', 'Ya, Tandai Tidak Hadir', 'bg-amber-600 hover:bg-amber-700')"
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 px-2.5 text-[11px] font-semibold whitespace-nowrap transition"
                                                        title="Tandai Tidak Hadir">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                    <span>Tidak Hadir</span>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-slate-100 text-slate-400 border border-slate-200 px-2.5 text-[11px] font-semibold whitespace-nowrap cursor-not-allowed"
                                                        title="Penandaan tidak hadir hanya dapat dilakukan setelah acara dimulai">
                                                    <span>Tidak Hadir</span>
                                                </button>
                                            @endif

                                        @elseif($participant->status === 'no_show')
                                            {{-- Koreksi Hadir --}}
                                            @if($windowInfo['is_actionable'] && $windowInfo['is_checkin_open'])
                                                <button type="button"
                                                        @click="openConfirm('{{ route('penyedia-komunitas.events.checkin.manual', [$event, $participant]) }}', 'Koreksi Kehadiran', 'Koreksi status {{ addslashes($participant->user->name ?? 'peserta ini') }} menjadi HADIR? Poin dan kursi akan disesuaikan.', 'Ya, Koreksi Hadir', 'bg-emerald-600 hover:bg-emerald-700')"
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 px-2.5 text-[11px] font-semibold whitespace-nowrap transition"
                                                        title="Koreksi Menjadi Hadir">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <span>Koreksi Hadir</span>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-slate-100 text-slate-400 border border-slate-200 px-2.5 text-[11px] font-semibold whitespace-nowrap cursor-not-allowed"
                                                        title="{{ $windowInfo['message'] ?: 'Presensi manual belum dapat dilakukan saat ini' }}">
                                                    <span>Koreksi Hadir</span>
                                                </button>
                                            @endif

                                        @elseif($participant->status === 'attended')
                                            <span class="inline-flex h-8 items-center gap-1 text-emerald-700 font-bold text-[11px] whitespace-nowrap">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                </svg>
                                                <span>Sudah Hadir</span>
                                            </span>

                                        @elseif($participant->status === 'waiting_payment')
                                            @if($isPaidEvent && $participantPayment?->status === \App\Models\Payment::STATUS_PROOF_UPLOADED)
                                                <div class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center">
                                                    @if($paymentInfo['can_approve'] ?? false)
                                                        <button type="button"
                                                                @click="openConfirm('{{ route('penyedia-komunitas.pembayaran.approve', $participantPayment) }}', 'Setujui Pembayaran?', 'Setujui pembayaran ini dan konfirmasi pendaftaran peserta?', 'Ya, Setujui', 'bg-emerald-600 hover:bg-emerald-700', 'POST', '{{ $event->getKey() }}')"
                                                                class="inline-flex h-8 w-full items-center justify-center rounded-lg bg-emerald-600 px-3 text-[11px] font-bold text-white whitespace-nowrap transition hover:bg-emerald-700 sm:w-auto">
                                                            Setujui
                                                        </button>
                                                    @else
                                                        <p class="max-w-[12rem] whitespace-normal text-xs font-semibold text-amber-700">Kuota penuh.</p>
                                                    @endif
                                                    <form method="POST" action="{{ route('penyedia-komunitas.pembayaran.reject', $participantPayment) }}" @submit.prevent="if ($el.reportValidity()) openConfirm('{{ route('penyedia-komunitas.pembayaran.reject', $participantPayment) }}', 'Tolak Bukti Pembayaran?', 'Tolak bukti transfer ini? Peserta dapat melihat alasan penolakan.', 'Ya, Tolak Bukti', 'bg-red-600 hover:bg-red-700', 'POST', '{{ $event->getKey() }}', $el.querySelector('input[name=reason]').value)" class="flex min-w-52 flex-col gap-1.5">
                                                        @csrf
                                                        <input type="hidden" name="return_event_id" value="{{ $event->getKey() }}">
                                                        <label for="payment-reason-{{ $participantPayment->getKey() }}" class="sr-only">Alasan penolakan (minimal 10 karakter)</label>
                                                        <input id="payment-reason-{{ $participantPayment->getKey() }}" name="reason" type="text" minlength="10" maxlength="1000" required value="{{ old('reason') }}" placeholder="Alasan penolakan (min. 10 karakter)" class="h-8 min-w-0 rounded-lg border border-slate-200 bg-white px-2.5 text-xs focus:border-primary-400 focus:outline-none focus:ring-2 focus:ring-primary-100">
                                                        <button type="submit" class="inline-flex h-8 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 text-[11px] font-bold text-slate-700 transition hover:bg-slate-100">Tolak bukti</button>
                                                    </form>
                                                </div>
                                            @else
                                                <span class="text-[11px] text-slate-400 font-medium">Menunggu pembayaran</span>
                                            @endif

                                        @elseif($participant->status === 'waiting_list')
                                            <span class="text-[11px] text-slate-400 font-medium">Menunggu antrean</span>

                                        @elseif($participant->status === 'cancelled')
                                            <span class="text-[11px] text-slate-400 font-medium">Pendaftaran dibatalkan</span>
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

    {{-- Modal Konfirmasi Aksi Event & Presensi (Single Alpine Modal) --}}
    <div x-show="confirmModalOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-xl border border-slate-200 space-y-4"
             @click.away="if (!isSubmitting) confirmModalOpen = false">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-extrabold text-slate-900" x-text="confirmTitle"></h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed" x-text="confirmMessage"></p>
                </div>
            </div>

            <form :action="confirmActionUrl" method="POST" @submit="isSubmitting = true">
                @csrf
                <template x-if="confirmMethod !== 'POST'">
                    <input type="hidden" name="_method" :value="confirmMethod">
                </template>
                <template x-if="confirmReturnEventId !== null">
                    <input type="hidden" name="return_event_id" :value="confirmReturnEventId">
                </template>
                <template x-if="confirmReason !== null">
                    <input type="hidden" name="reason" :value="confirmReason">
                </template>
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
        </div>
    </div>
</div>
@endsection
