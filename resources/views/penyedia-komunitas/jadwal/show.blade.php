@extends('layouts.penyedia-komunitas')

@section('title', 'Kelola Jadwal: ' . $schedule->title . ' - Penyedia Komunitas')

@section('content')
<div class="max-w-5xl mx-auto pb-16 space-y-6" x-data="{
    blockModalOpen: false,
    blockActionUrl: '',
    blockUserName: '',
    confirmBlock(url, name) {
        this.blockActionUrl = url;
        this.blockUserName = name;
        this.blockModalOpen = true;
    }
}">

    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('penyedia-komunitas.jadwal.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-rose-600 transition-colors">
            <span aria-hidden="true">←</span> Kembali ke Daftar Jadwal
        </a>
        <div class="sm:text-right">
            <p class="text-[11px] font-bold uppercase tracking-wider text-rose-600">Kelola Jadwal</p>
            <p class="text-xs text-slate-500">Detail, peserta, pengaturan, dan tindakan jadwal</p>
        </div>
    </header>
    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold flex items-center justify-between shadow-sm">
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold flex items-center justify-between shadow-sm">
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold shadow-sm" role="alert">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Jadwal Overview Card --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="space-y-2">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-rose-50 text-rose-700 text-xs font-bold uppercase tracking-wider">
                        {{ $community->sport_category ?? 'Olahraga' }}
                    </span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border {{ $schedule->levelBadgeClass() }}">
                        {{ $schedule->levelLabel() }}
                    </span>
                    @if($schedule->series_id)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold">
                            🔗 Bagian Dari Seri
                        </span>
                    @endif
                    @if($schedule->streak_enabled)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-xs font-bold">
                            🔥 Streak Aktif
                        </span>
                    @endif
                    @if($schedule->isCancelled())
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-xs font-bold border border-rose-200">
                            Dibatalkan
                        </span>
                    @elseif($schedule->isFinished())
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-bold">
                            Selesai
                        </span>
                    @elseif($schedule->is_active)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold border border-emerald-200">
                            Aktif
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-xs font-semibold">
                            Nonaktif
                        </span>
                    @endif
                </div>

                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight break-words">
                    {{ $schedule->title }}
                </h1>

                @if($schedule->description)
                    <p class="text-slate-600 text-sm whitespace-pre-line leading-relaxed max-w-3xl">
                        {{ $schedule->description }}
                    </p>
                @endif
            </div>

            {{-- Kuota Badge Box --}}
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 min-w-[200px] shrink-0 text-right sm:text-left">
                <span class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider">Kapasitas Terisi</span>
                <div class="flex items-baseline gap-1 mt-1">
                    <span class="text-2xl font-extrabold {{ $capacityDisplay['is_full'] ? 'text-rose-600' : 'text-slate-900' }}">{{ $capacityDisplay['filled'] }}</span>
                    <span class="text-xs text-slate-500 font-semibold">/ {{ $schedule->capacity ? $schedule->capacity . ' Peserta' : '∞ (Tanpa Batas)' }}</span>
                </div>
                @if($schedule->capacity !== null)
                    <div class="w-full h-1.5 bg-slate-200 rounded-full mt-2 overflow-hidden">
                        <div class="h-full rounded-full {{ $capacityDisplay['is_full'] ? 'bg-rose-500' : ($capacityDisplay['percentage'] >= 80 ? 'bg-amber-500' : 'bg-rose-600') }}"
                             style="width: {{ $capacityDisplay['percentage'] }}%"></div>
                    </div>
                    <span class="block text-[10px] mt-1 {{ $capacityDisplay['is_full'] ? 'font-bold text-rose-600' : 'text-slate-500' }}">{{ $capacityDisplay['is_full'] ? 'Penuh' : 'Sisa ' . $capacityDisplay['remaining'] . ' slot' }} · {{ $capacityDisplay['percentage'] }}% terisi</span>
                @else
                    <span class="block text-[10px] text-emerald-600 font-bold mt-1">{{ $capacityDisplay['filled'] }} peserta · Pendaftaran tanpa batas</span>
                @endif
            </div>
        </div>

        {{-- Meta Info Grid --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 pt-6 border-t border-slate-100 text-xs">
            {{-- Waktu & Tanggal --}}
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 font-bold">
                    📅
                </div>
                <div>
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Tanggal & Waktu</span>
                    <span class="font-extrabold text-slate-800 text-sm block">
                        {{ $schedule->date ? $schedule->date->locale('id')->isoFormat('dddd, D MMMM Y') : $schedule->dayLabel() }}
                    </span>
                    <span class="text-slate-500 block">
                        {{ substr($schedule->start_time, 0, 5) }} - {{ substr($schedule->end_time, 0, 5) }} {{ $scheduleTimezone }}
                    </span>
                </div>
            </div>

            {{-- Lokasi --}}
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Tempat Latihan</span>
                    <span class="font-extrabold text-slate-800 text-sm break-words block" title="{{ $schedule->location }}">
                        {{ $schedule->location }}
                    </span>
                    @if($schedule->maps_url)
                        <a href="{{ $schedule->maps_url }}" target="_blank" rel="noopener noreferrer" class="text-rose-600 font-semibold hover:underline inline-flex items-center gap-1 mt-0.5">
                            Buka di Google Maps &nearr;
                        </a>
                    @endif
                </div>
            </div>

            {{-- Penyelenggara --}}
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                    </svg>
                </div>
                <div>
                    <span class="block font-bold text-slate-400 uppercase tracking-wider text-[10px]">Komunitas Penyelenggara</span>
                    <span class="font-extrabold text-slate-800 text-sm block">{{ $community->name }}</span>
                    <span class="text-slate-500 block">{{ $community->city ?? 'Indonesia' }}</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Pengaturan dan tindakan jadwal --}}
    <section class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-sm space-y-4">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900">Tampilkan untuk pengguna</h2>
                <p class="text-xs text-slate-500 mt-1">{{ $schedule->is_active ? 'Jadwal sedang ditampilkan di agenda pengguna.' : 'Jadwal sedang disembunyikan dari agenda pengguna.' }}</p>
            </div>
            <form method="POST" action="{{ route('penyedia-komunitas.jadwal.toggle-active', $schedule) }}" onsubmit="return confirm('{{ $schedule->is_active ? 'Sembunyikan jadwal ini dari pengguna?' : 'Tampilkan jadwal ini kepada pengguna?' }}')">
                @csrf
                @method('PATCH')
                <button type="submit" class="w-full sm:w-auto inline-flex justify-center px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition">
                    {{ $schedule->is_active ? 'Sembunyikan dari pengguna' : 'Tampilkan untuk pengguna' }}
                </button>
            </form>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-sm space-y-4">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900">Check-in QR streak</h2>
                <p class="text-xs text-slate-500 mt-1">QR hanya tersedia untuk jadwal streak dari komunitas terverifikasi.</p>
            </div>
            @if($qrCheckinAvailable)
                <a href="{{ route('penyedia-komunitas.jadwal.checkin', $schedule) }}" class="inline-flex w-full sm:w-auto justify-center items-center gap-2 px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition">📷 Buka halaman check-in</a>
            @elseif($canUseQrCheckin)
                <p class="text-xs rounded-xl border border-slate-200 bg-slate-50 p-3 text-slate-600">Check-in tersedia pada hari jadwal selama sesi belum dibatalkan atau selesai.</p>
            @else
                <p class="text-xs rounded-xl border border-slate-200 bg-slate-50 p-3 text-slate-600">QR tidak tersedia untuk jadwal ini. Pastikan streak jadwal aktif dan komunitas sudah terverifikasi.</p>
            @endif
        </div>
    </section>

    @if(!$schedule->isCancelled() && $schedule->status !== 'completed')
        <details class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden" @if($errors->any()) open @endif>
            <summary class="cursor-pointer list-none flex items-center justify-between gap-3 p-5 sm:p-6 hover:bg-rose-50/40">
                <span>
                    <span class="block text-sm font-extrabold text-slate-900">Ubah jadwal</span>
                    <span class="block text-xs text-slate-500 mt-1">Edit detail jadwal dan pilih sesi yang akan diperbarui.</span>
                </span>
                <span class="shrink-0 text-rose-600 font-bold">Buka form</span>
            </summary>
            <div class="border-t border-slate-100 p-4 sm:p-6">
                @if($errors->any())
                    <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                        <p class="font-bold">Periksa kembali data jadwal:</p>
                        <ul class="mt-2 list-disc pl-5 space-y-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <form method="POST" action="{{ route('penyedia-komunitas.jadwal.update', $schedule) }}" class="space-y-6">
                    @csrf
                    @method('PUT')
                    @include('penyedia-komunitas.jadwal._form', [
                        'schedule' => $schedule,
                        'community' => $community,
                        'activeParticipantsCount' => $activeParticipantsCount,
                    ])
                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3 border-t border-slate-100 pt-5">
                        <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm transition">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </details>
    @else
        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 text-sm text-slate-600">Jadwal yang dibatalkan atau selesai ditampilkan dalam mode baca.</div>
    @endif

    <section class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-sm">
        <h2 class="text-sm font-extrabold text-slate-900 mb-3">Batalkan atau hapus jadwal</h2>
        <p class="text-xs text-slate-500 mb-4">Pembatalan memberi tahu peserta dan mengubah status pendaftaran sesuai alur yang sudah ada.</p>
        <div class="flex flex-col sm:flex-row sm:flex-wrap gap-2">
            @if(!$schedule->isCancelled() && $schedule->status !== 'completed')
                <form method="POST" action="{{ route('penyedia-komunitas.jadwal.cancel', $schedule) }}" onsubmit="return confirm('Batalkan hanya sesi ini? Peserta terdaftar pada sesi ini akan diberi tahu.')">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-bold">Batalkan hanya sesi ini</button>
                </form>
                @if($schedule->series_id)
                    <form method="POST" action="{{ route('penyedia-komunitas.jadwal.cancel-series', $schedule) }}" onsubmit="return confirm('Batalkan seluruh sesi mendatang dalam seri ini?')">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-bold">Batalkan seluruh seri mendatang</button>
                    </form>
                @endif
            @endif
            @if($activeParticipantsCount === 0)
                <form method="POST" action="{{ route('penyedia-komunitas.jadwal.destroy', $schedule) }}" onsubmit="return confirm('Hapus jadwal ini? Tindakan ini menghapus jadwal dari daftar penyedia.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-rose-200 bg-white hover:bg-rose-50 text-rose-700 text-xs font-bold">Hapus jadwal</button>
                </form>
            @else
                <p class="text-xs text-slate-500 self-center">Jadwal memiliki peserta aktif, sehingga belum dapat dihapus.</p>
            @endif
        </div>
    </section>

    {{-- Ringkasan Jumlah Peserta --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        {{-- Total --}}
        <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}"
           class="group flex flex-col gap-1 p-4 rounded-2xl border {{ $filterStatus === null ? 'bg-rose-600 border-rose-600 text-white shadow-md' : 'bg-white border-slate-200 hover:border-rose-300 hover:shadow-sm' }} transition">
            <span class="text-[11px] font-bold uppercase tracking-wider {{ $filterStatus === null ? 'text-rose-100' : 'text-slate-400' }}">Semua Peserta</span>
            <span class="text-2xl font-extrabold {{ $filterStatus === null ? 'text-white' : 'text-slate-900' }}">{{ $participantSummary['total'] }}</span>
        </a>

        {{-- Terdaftar --}}
        <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}?status_peserta=registered"
           class="group flex flex-col gap-1 p-4 rounded-2xl border {{ $filterStatus === 'registered' ? 'bg-emerald-600 border-emerald-600 text-white shadow-md' : 'bg-white border-slate-200 hover:border-emerald-300 hover:shadow-sm' }} transition">
            <span class="text-[11px] font-bold uppercase tracking-wider {{ $filterStatus === 'registered' ? 'text-emerald-100' : 'text-slate-400' }}">Terdaftar</span>
            <span class="text-2xl font-extrabold {{ $filterStatus === 'registered' ? 'text-white' : 'text-slate-900' }}">{{ $participantSummary['registered'] }}</span>
        </a>

        {{-- Hadir --}}
        <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}?status_peserta=attended"
            class="group flex flex-col gap-1 p-4 rounded-2xl border {{ $filterStatus === 'attended' ? 'bg-emerald-600 border-emerald-600 text-white shadow-md' : 'bg-white border-slate-200 hover:border-emerald-300 hover:shadow-sm' }} transition">
            <span class="text-[11px] font-bold uppercase tracking-wider {{ $filterStatus === 'attended' ? 'text-emerald-100' : 'text-slate-400' }}">Hadir</span>
            <span class="text-2xl font-extrabold {{ $filterStatus === 'attended' ? 'text-white' : 'text-slate-900' }}">{{ $participantSummary['attended'] }}</span>
        </a>

        {{-- Tidak Hadir & Dibatalkan (gabungan tile kecil) --}}
        <div class="flex flex-col gap-2">
            <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}?status_peserta=no_show"
               class="flex items-center justify-between px-3 py-2 rounded-xl border {{ $filterStatus === 'no_show' ? 'bg-amber-500 border-amber-500 text-white' : 'bg-white border-slate-200 hover:border-amber-300' }} transition">
                <span class="text-[11px] font-bold {{ $filterStatus === 'no_show' ? 'text-amber-100' : 'text-slate-500' }}">Tidak Hadir</span>
                <span class="font-extrabold text-sm {{ $filterStatus === 'no_show' ? 'text-white' : 'text-slate-800' }}">{{ $participantSummary['no_show'] }}</span>
            </a>
            <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}?status_peserta=cancelled"
               class="flex items-center justify-between px-3 py-2 rounded-xl border {{ $filterStatus === 'cancelled' ? 'bg-slate-700 border-slate-700 text-white' : 'bg-white border-slate-200 hover:border-slate-400' }} transition">
                <span class="text-[11px] font-bold {{ $filterStatus === 'cancelled' ? 'text-slate-200' : 'text-slate-500' }}">Dibatalkan</span>
                <span class="font-extrabold text-sm {{ $filterStatus === 'cancelled' ? 'text-white' : 'text-slate-800' }}">{{ $participantSummary['cancelled'] }}</span>
            </a>
        </div>
    </div>

    {{-- Daftar Peserta Table Card --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">
                    @if($filterStatus)
                        Peserta: {{ match($filterStatus) {
                            'registered' => 'Terdaftar',
                            'attended'   => 'Hadir',
                            'no_show'    => 'Tidak Hadir',
                            'cancelled'  => 'Dibatalkan',
                            'waiting_list'    => 'Menunggu Konfirmasi',
                            'waiting_payment' => 'Menunggu Pembayaran',
                            default => ucfirst($filterStatus),
                        } }}
                    @else
                        Daftar Peserta Terdaftar
                    @endif
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    @if($filterStatus)
                        Menampilkan hasil filter. <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}" class="text-rose-600 font-semibold hover:underline">Lihat semua</a>
                    @else
                        Pengguna yang telah mendaftar ke sesi latihan ini.
                    @endif
                </p>
            </div>
            <span class="px-3 py-1 rounded-full bg-rose-50 text-rose-700 text-xs font-bold self-start sm:self-auto">
                {{ $participants->total() }} Peserta
            </span>
        </div>

        @if($participants->isEmpty())
            <div class="p-12 text-center">
                <div class="w-16 h-16 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                    </svg>
                </div>
                @if($filterStatus)
                    <h4 class="text-sm font-bold text-slate-800">Tidak Ada Hasil Filter</h4>
                    <p class="text-xs text-slate-400 max-w-xs mx-auto mt-1">
                        Tidak ada peserta dengan status ini. Coba pilih filter lain atau
                        <a href="{{ route('penyedia-komunitas.jadwal.show', $schedule) }}" class="text-rose-600 font-semibold hover:underline">tampilkan semua</a>.
                    </p>
                @else
                    <h4 class="text-sm font-bold text-slate-800">Belum Ada Peserta</h4>
                    <p class="text-xs text-slate-400 max-w-xs mx-auto mt-1">
                        Peserta yang mendaftar ke sesi ini akan muncul secara otomatis di tabel ini.
                    </p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 uppercase tracking-wider font-bold border-b border-slate-100">
                            <th class="py-3 px-5">No</th>
                            <th class="py-3 px-5">Peserta</th>
                            <th class="py-3 px-5">Status Sesi</th>
                            <th class="py-3 px-5">Kehadiran & Check-in</th>
                            <th class="py-3 px-5">Riwayat Komunitas</th>
                            <th class="py-3 px-5">Mendaftar</th>
                            <th class="py-3 px-5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @foreach($participants as $index => $participant)
                            @php
                                $uStats     = $attendanceStats[$participant->user_id] ?? null;
                                $participantAction = $participantActions->get($participant->id, []);
                                $attended   = $uStats->attended_count ?? 0;
                                $totalEval  = $uStats->total_evaluated ?? 0;
                                $att        = $participant->attendance;
                                $checkInAt  = $att?->check_in_at
                                    ? $att->check_in_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i')
                                    : null;

                                // Avatar URL (tidak ada data sensitif, hanya untuk tampilan)
                                $avatarUrl = null;
                                if ($participant->user?->avatar) {
                                    $avatarUrl = \Illuminate\Support\Str::startsWith($participant->user->avatar, ['http://', 'https://'])
                                        ? $participant->user->avatar
                                        : \Illuminate\Support\Facades\Storage::url($participant->user->avatar);
                                }

                                $colorMap = [
                                    'registered'      => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'cancelled'       => 'bg-slate-100 text-slate-600 border-slate-200',
                                    'attended'        => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'no_show'         => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'waiting_list'    => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                    'waiting_payment' => 'bg-orange-50 text-orange-700 border-orange-200',
                                ];
                                $badgeClass = $colorMap[$participant->status] ?? 'bg-slate-100 text-slate-600 border-slate-200';
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-3.5 px-5 font-semibold text-slate-400">
                                    {{ $participants->firstItem() + $index }}
                                </td>
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center gap-3">
                                        {{-- Avatar atau inisial --}}
                                        @if($avatarUrl)
                                            <img src="{{ $avatarUrl }}"
                                                 alt=""
                                                 class="w-8 h-8 rounded-full object-cover shrink-0 bg-rose-100">
                                        @else
                                            <div class="w-8 h-8 rounded-full bg-rose-100 text-rose-700 font-bold flex items-center justify-center shrink-0 text-sm">
                                                {{ strtoupper(substr($participant->user->name ?? 'U', 0, 1)) }}
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <span class="block font-bold text-slate-900 truncate">
                                                {{ $participant->user->name ?? 'Pengguna #' . $participant->user_id }}
                                            </span>
                                            @if($participant->user?->username)
                                                <span class="block text-[10px] text-slate-500 truncate">{{ '@' . $participant->user->username }}</span>
                                            @endif
                                            {{-- TIDAK menampilkan email, BMI, tinggi, berat, atau data sensitif --}}
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-5">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $badgeClass }}">
                                        {{ $participant->statusLabel() }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-5">
                                    @if($att)
                                        <span class="inline-flex items-center gap-1 text-emerald-700 font-semibold">Hadir</span>
                                        <span class="block text-[10px] text-slate-500 mt-0.5">
                                            {{ $att->method === 'qr_scan' ? 'QR dipindai' : ($att->method === 'manual' ? 'Dicatat manual' : 'Check-in tercatat') }}
                                            @if($checkInAt) · {{ $checkInAt }} {{ $scheduleTimezone }} @endif
                                        </span>
                                    @else
                                        <span class="text-slate-500 font-medium">Belum check-in —</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5">
                                    @if($totalEval > 0)
                                        <span class="inline-flex items-center gap-1 font-semibold {{ ($attended / $totalEval) < 0.5 ? 'text-amber-700' : 'text-slate-700' }}">
                                            {{ $attended }}/{{ $totalEval }} hadir
                                        </span>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 text-slate-500">
                                    {{ $participant->registered_at ? $participant->registered_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') : '-' }} {{ $scheduleTimezone }}
                                </td>
                                <td class="py-3.5 px-5 text-right">
                                    @if($participantAction['is_community_blocked'] ?? false)
                                        <p class="mb-2 text-[10px] font-semibold text-rose-700 break-words">
                                            @if($participantAction['block_is_permanent'] ?? false)
                                                Diblokir tanpa batas waktu
                                            @else
                                                Diblokir sampai {{ $participantAction['blocked_until_formatted'] }} WIB
                                            @endif
                                        </p>
                                    @endif
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <x-penyedia-komunitas.participant-actions :participant="$participant" />

                                        @if($participantAction['can_mark_no_show'] ?? false)
                                            <form method="POST"
                                                  action="{{ route('penyedia-komunitas.jadwal.checkin.no-show', [$schedule, $participant]) }}"
                                                  onsubmit="return confirm('Tandai peserta ini tidak hadir?')">
                                                @csrf
                                                <button type="submit"
                                                        class="px-2.5 py-1 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 font-bold text-[11px] transition">
                                                    Tidak Hadir
                                                </button>
                                            </form>
                                        @endif

                                        {{-- Tombol Keluarkan Peserta --}}
                                        @if($participant->status === 'registered')
                                            <form method="POST" action="{{ route('penyedia-komunitas.jadwal.participants.remove', [$schedule, $participant]) }}" onsubmit="return confirm('Keluarkan peserta {{ addslashes($participant->user->name ?? 'ini') }} dari jadwal?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Keluarkan dari sesi ini"
                                                        class="px-2.5 py-1 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 font-bold text-[11px] transition">
                                                    Keluarkan
                                                </button>
                                            </form>
                                        @endif

                                        {{-- Tombol Blokir dari Komunitas --}}
                                        @if(in_array($participant->status, ['registered', 'waiting_list', 'waiting_payment']) && !($participantAction['is_community_blocked'] ?? false))
                                            <button type="button"
                                                    @click="confirmBlock('{{ route('penyedia-komunitas.jadwal.participants.block', [$schedule, $participant]) }}', '{{ addslashes($participant->user->name ?? 'Pengguna') }}')"
                                                    title="Blokir dari komunitas ini"
                                                    class="px-2.5 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 font-bold text-[11px] transition">
                                                Blokir 1 hari
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($participants->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $participants->links() }}
                </div>
            @endif
        @endif
    </div>

    <x-penyedia-komunitas.participant-report-profile-modals />

    {{-- Modal Konfirmasi Blokir --}}
    <div x-show="blockModalOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4"
             @click.away="blockModalOpen = false">
            <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center font-bold text-xl">
                🛡️
            </div>
            <div>
                <h3 class="text-base font-bold text-slate-900">Blokir Pengguna dari Komunitas?</h3>
                <p class="text-xs text-slate-500 mt-1">
                    Pengguna <strong x-text="blockUserName"></strong> tidak bisa mendaftar ke jadwal dan event komunitas ini selama 1 hari. Pendaftaran jadwal mendatangnya di komunitas ini juga akan dibatalkan.
                </p>
            </div>
            <form :action="blockActionUrl" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label for="block_reason" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Alasan Pemblokiran (Opsional)</label>
                    <input type="text"
                           id="block_reason"
                           name="reason"
                           placeholder="Contoh: Sering tidak hadir (no-show), melanggar aturan"
                           class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-rose-500">
                </div>
                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="blockModalOpen = false"
                            class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-md">
                        Ya, Blokir Pengguna
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
