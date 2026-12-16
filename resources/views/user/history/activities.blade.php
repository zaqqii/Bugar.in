@extends('layouts.user')

@section('title', 'Riwayat Aktivitas Terverifikasi - Bugar.in')

@section('content')
<div class="space-y-6 w-full max-w-4xl">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <a href="{{ route('user.dashboard', ['section' => 'streak']) }}"
           class="inline-flex items-center gap-2 text-xs font-bold text-blue-600 hover:text-blue-700 hover:underline">
            <span>&larr; Kembali ke Streak &amp; Poin Olahraga</span>
        </a>
    </div>

    <div class="glass-card rounded-2xl p-5 sm:p-6 border border-blue-100 shadow-xs flex flex-wrap items-center justify-between gap-4">
        <div>
            <span class="inline-flex rounded-full bg-cyan-100 px-3 py-1 text-[10px] font-bold uppercase tracking-wide text-cyan-800">Riwayat Lengkap</span>
            <h2 class="mt-2 text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">Riwayat Aktivitas Terverifikasi</h2>
            <p class="text-xs text-slate-500 mt-1">Seluruh sesi jadwal dan event dengan kehadiran terverifikasi pada akunmu.</p>
        </div>
        <span class="badge badge--blue">{{ number_format($activities->total(), 0, ',', '.') }} sesi</span>
    </div>

    <div class="glass-card rounded-2xl p-5 sm:p-6 border border-blue-100">
        @if($activities->isEmpty())
            <div class="rounded-xl bg-stone-50 p-8 text-center text-xs text-stone-500">
                Belum ada aktivitas dengan kehadiran terverifikasi.
            </div>
        @else
            <div class="space-y-3">
                @foreach($activities as $activity)
                    <div class="rounded-xl border border-blue-100 bg-white/80 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <strong class="text-sm text-stone-900">{{ $activity['title'] }}</strong>
                            <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-bold text-emerald-700">Terverifikasi</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-500">{{ $activity['community'] }}</p>
                        <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-stone-500">
                            <span>{{ $activity['date'] ? \Carbon\Carbon::parse($activity['date'])->translatedFormat('d F Y') : '-' }} · {{ $activity['time'] ?? '--:--' }} WIB</span>
                            <span>{{ $activity['method'] === 'qr_scan' ? 'QR' : ($activity['method'] === 'auto' ? 'Otomatis' : 'Manual') }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($activities->hasPages())
                <div class="mt-6 pt-4 border-t border-slate-100">
                    {{ $activities->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
