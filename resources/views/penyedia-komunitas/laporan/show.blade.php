@extends('layouts.penyedia-komunitas')

@section('title', 'Detail Laporan #' . $report->id . ' — Penyedia Komunitas')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    {{-- Breadcrumb & Back --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                <a href="{{ route('penyedia-komunitas.dashboard') }}" class="hover:text-primary-600 transition-colors">Dashboard</a>
                <span>/</span>
                <a href="{{ route('penyedia-komunitas.laporan.index') }}" class="hover:text-primary-600 transition-colors">Laporan anggota</a>
                <span>/</span>
                <span class="text-rose-600 font-mono font-bold">#{{ $report->id }}</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                Detail Laporan Pelanggaran Anggota
            </h1>
        </div>

        <div>
            <a href="{{ route('penyedia-komunitas.laporan.index') }}"
               class="px-4 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold border border-slate-200 transition-all inline-flex items-center gap-2 shadow-2xs">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span>Kembali ke daftar</span>
            </a>
        </div>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center gap-2 shadow-2xs">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-emerald-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
            <span class="font-medium">{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center gap-2 shadow-2xs">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-rose-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            <span class="font-medium">{{ session('error') }}</span>
        </div>
    @endif

    {{-- Kartu Utama Informasi Laporan --}}
    <div class="rounded-3xl bg-white border border-slate-200 p-6 sm:p-7 shadow-xs space-y-6">

        {{-- Header Status & Waktu --}}
        <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-rose-50 text-rose-600 border border-rose-100 flex items-center justify-center font-bold">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">{{ $report->reason }}</h3>
                    <span class="text-xs text-slate-400 font-mono">
                        Dilaporkan pada {{ $report->created_at->translatedFormat('d F Y, H:i') }} WIB ({{ $report->created_at->diffForHumans() }})
                    </span>
                </div>
            </div>

            @php
                $statusLabel = match($report->status) {
                    'pending' => 'Belum dicek',
                    'under_review' => 'Sedang ditinjau',
                    'resolved' => 'Disetujui / Diajukan sanksi',
                    'dismissed' => 'Ditolak',
                    default => ucfirst(str_replace('_', ' ', $report->status))
                };
                $badgeClass = match($report->status) {
                    'pending' => 'bg-amber-50 text-amber-700 border-amber-200',
                    'under_review' => 'bg-blue-50 text-blue-700 border-blue-200',
                    'resolved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    'dismissed' => 'bg-slate-100 text-slate-600 border-slate-200',
                    default => 'bg-slate-100 text-slate-600 border-slate-200'
                };
            @endphp
            <span class="px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
                {{ $statusLabel }}
            </span>
        </div>

        {{-- Anggota Terlapor (tanpa identitas pelapor & tanpa email anggota) --}}
        <div class="p-4 rounded-2xl bg-rose-50/50 border border-rose-100 space-y-1">
            <span class="text-[10px] font-bold uppercase tracking-wider text-rose-500 block">Anggota Terlapor</span>
            <div class="font-bold text-slate-900 text-sm">{{ $report->reportable->name ?? 'User dihapus' }}</div>
        </div>

        {{-- Kronologi & Deskripsi --}}
        <div class="space-y-1.5">
            <label class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Kronologi / Uraian Laporan</label>
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 text-slate-800 text-xs sm:text-sm leading-relaxed whitespace-pre-line">
                {{ $report->description ?: 'Tidak ada uraian rinci yang disertakan.' }}
            </div>
        </div>

        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
            Peninjauan bukti, verifikasi pelapor, dan perubahan status laporan ditangani oleh tim Admin Platform Bugar.in.
        </div>

    </div>

</div>
@endsection
