@extends('layouts.user')

@section('title', 'Riwayat Gerak Poin - Bugar.in')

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
            <h2 class="mt-2 text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">Riwayat Gerak Poin</h2>
            <p class="text-xs text-slate-500 mt-1">Catatan lengkap seluruh perolehan dan mutasi Gerak Poin pada akunmu.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-blue-50 border border-blue-100 px-3 py-1.5 text-xs font-bold text-blue-700">
                Saldo {{ number_format($pointsStats['balance'], 0, ',', '.') }} PTS
            </span>
            <span class="rounded-full bg-cyan-50 px-3 py-1.5 text-xs font-bold text-cyan-700">
                +{{ number_format($pointsStats['earned_this_month'], 0, ',', '.') }} bulan ini
            </span>
        </div>
    </div>

    <div class="glass-card rounded-2xl p-5 sm:p-6 border border-blue-100">
        @if($pointsHistories->isEmpty())
            <div class="rounded-xl bg-stone-50 p-8 text-center text-xs text-stone-500">
                Belum ada transaksi poin. Poin akan muncul setelah transaksi dicatat pada akunmu.
            </div>
        @else
            <div class="space-y-3">
                @foreach($pointsHistories as $point)
                    @php
                        $tz = config('app.timezone', 'Asia/Jakarta');
                    @endphp
                    <div class="flex items-start justify-between gap-4 rounded-xl border border-blue-100 bg-white/80 p-4">
                        <div class="min-w-0">
                            <strong class="block text-sm text-stone-900">{{ $point->description ?: ucfirst(str_replace('_', ' ', $point->source)) }}</strong>
                            <span class="mt-1 block text-[11px] text-stone-500">{{ $point->created_at?->timezone($tz)->translatedFormat('d F Y · H:i') }} WIB</span>
                            <span class="mt-1 block text-[10px] text-stone-400">Saldo setelah transaksi: {{ number_format($point->balance_after, 0, ',', '.') }} poin</span>
                        </div>
                        <span class="shrink-0 rounded-full {{ $point->points >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }} px-2.5 py-1 text-xs font-extrabold">
                            {{ $point->points > 0 ? '+' : '' }}{{ number_format($point->points, 0, ',', '.') }} pts
                        </span>
                    </div>
                @endforeach
            </div>

            @if($pointsHistories->hasPages())
                <div class="mt-6 pt-4 border-t border-slate-100">
                    {{ $pointsHistories->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
