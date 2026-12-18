@extends('layouts.admin')

@section('title', 'Detail Event: ' . $event->title . ' — Console Ops Bugar.in')

@section('content')
@php
    $statusBadge = match($event->status) {
        'published' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
        'ongoing' => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
        'completed' => 'bg-blue-500/15 text-blue-300 border-blue-500/30',
        'cancelled' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
        default => 'bg-slate-800 text-slate-300 border-slate-700',
    };
    $fillPercent = $event->capacity ? min(100, (int) round(($participantStats['active'] / max(1, $event->capacity)) * 100)) : null;
@endphp

<div class="space-y-6">

    {{-- Top Navigation --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.events.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-300 hover:text-white text-xs font-semibold border border-slate-800 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali</span>
        </a>

        <div class="flex flex-wrap items-center gap-2.5">
            <span class="px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider border {{ $statusBadge }}">
                Status: {{ str_replace('_', ' ', $event->status ?? 'draft') }}
            </span>

            <form method="POST"
                  action="{{ route('admin.events.destroy', $event) }}"
                  onsubmit="return confirm('Yakin ingin menghapus event/jadwal &quot;{{ addslashes($event->title) }}&quot;? Tindakan ini akan menghapus event dari daftar publik.');">
                @csrf
                @method('DELETE')
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-600/15 hover:bg-rose-600 text-rose-300 hover:text-white text-xs font-bold border border-rose-500/30 hover:border-rose-500 transition-colors cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                    </svg>
                    <span>Hapus Event</span>
                </button>
            </form>
        </div>
    </div>

    {{-- Hero Header Event --}}
    <div class="rounded-3xl bg-gradient-to-r from-slate-900 via-slate-900/95 to-orange-950/30 border border-slate-800 p-6 lg:p-7 shadow-xl space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-5">
            <div class="space-y-2 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-orange-500/15 text-orange-300 border border-orange-500/30">
                        {{ ucfirst($event->type ?? 'Event') }}
                    </span>
                    @if($event->sport_category)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/15 text-blue-300 border border-blue-500/30">
                            {{ ucfirst($event->sport_category) }}
                        </span>
                    @endif
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $event->registration_fee > 0 ? 'bg-amber-500/15 text-amber-300 border border-amber-500/30' : 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' }}">
                        {{ $event->registration_fee > 0 ? 'Rp ' . number_format($event->registration_fee, 0, ',', '.') : 'Gratis' }}
                    </span>
                </div>

                <h1 class="text-2xl lg:text-3xl font-extrabold text-white tracking-tight break-words">
                    {{ $event->title }}
                </h1>

                <p class="text-xs sm:text-sm text-slate-400">
                    Diselenggarakan oleh <strong class="text-slate-200">{{ $event->community?->name ?? 'Komunitas' }}</strong>
                    @if($event->community?->city)
                        &bull; {{ $event->community->city }}
                    @endif
                </p>
            </div>

            {{-- Quick Stats --}}
            <div class="grid grid-cols-3 gap-2.5 shrink-0">
                <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800 text-center">
                    <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Peserta</div>
                    <div class="text-lg font-extrabold text-white font-mono mt-0.5">
                        {{ $participantStats['active'] }}{{ $event->capacity ? '/' . $event->capacity : '' }}
                    </div>
                </div>
                <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800 text-center">
                    <div class="text-[10px] uppercase tracking-wider text-emerald-400 font-semibold">Hadir</div>
                    <div class="text-lg font-extrabold text-emerald-400 font-mono mt-0.5">{{ $participantStats['attended'] }}</div>
                </div>
                <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800 text-center">
                    <div class="text-[10px] uppercase tracking-wider text-amber-400 font-semibold">Menunggu</div>
                    <div class="text-lg font-extrabold text-amber-400 font-mono mt-0.5">{{ $participantStats['waiting_payment'] }}</div>
                </div>
            </div>
        </div>

        @if($fillPercent !== null)
            <div class="space-y-1.5">
                <div class="flex items-center justify-between text-[11px] text-slate-400">
                    <span>Okupansi Kuota Peserta</span>
                    <span class="font-mono text-slate-200 font-bold">{{ $fillPercent }}% ({{ $participantStats['active'] }} / {{ $event->capacity }})</span>
                </div>
                <div class="w-full h-2 rounded-full bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-r from-orange-500 to-amber-400" style="width: {{ $fillPercent }}%"></div>
                </div>
            </div>
        @endif
    </div>

    {{-- Informasi Pelaksanaan & Penyelenggara (Satu Wrapper Proporsional) --}}
    <div class="p-6 rounded-2xl bg-slate-900 border border-slate-800 shadow-xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-800">
            <h2 class="text-sm sm:text-base font-bold text-white">Informasi Pelaksanaan &amp; Penyelenggara</h2>
            <span class="px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 font-bold font-mono text-[11px]">
                +{{ number_format((int) ($event->points_reward ?? 0)) }} Poin Reward
            </span>
        </div>

        {{-- Grid 3 Kolom Sejajar: Waktu, Lokasi, Penyelenggara --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
            <div class="p-4 rounded-xl bg-slate-950/60 border border-slate-800/80 space-y-1">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Tanggal &amp; Waktu</div>
                <div class="text-slate-100 font-bold">
                    {{ $event->event_date ? $event->event_date->translatedFormat('l, d F Y') : '-' }}
                </div>
                <div class="text-slate-400 font-mono">
                    {{ $event->start_time ? substr($event->start_time, 0, 5) : '-' }}
                    @if($event->end_time)
                        – {{ substr($event->end_time, 0, 5) }}
                    @endif
                    {{ $event->timezoneLabel() }}
                </div>
            </div>

            <div class="p-4 rounded-xl bg-slate-950/60 border border-slate-800/80 space-y-1">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Lokasi</div>
                <div class="text-slate-100 font-bold break-words">{{ $event->location ?: '-' }}</div>
                @if($event->maps_url)
                    <a href="{{ $event->maps_url }}" target="_blank" rel="noopener" class="text-blue-400 hover:text-blue-300 text-[11px] font-semibold inline-block pt-0.5">
                        Buka Google Maps &nearr;
                    </a>
                @endif
            </div>

            <div class="p-4 rounded-xl bg-slate-950/60 border border-slate-800/80 space-y-1">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Penyelenggara</div>
                <div class="text-slate-100 font-bold">{{ $event->community?->name ?? '-' }}</div>
                <div class="text-slate-300 text-[11px]">
                    Host: {{ $event->community?->owner?->name ?? '-' }}
                </div>
                <div class="text-slate-400 font-mono text-[11px] truncate" title="{{ $event->community?->owner?->email ?? '-' }}">
                    {{ $event->community?->owner?->email ?? '-' }}
                </div>
                @if($event->organizer_contact)
                    <div class="text-slate-400 font-mono text-[11px]">
                        Kontak: {{ $event->organizer_contact }}
                    </div>
                @endif
            </div>
        </div>

        {{-- Deskripsi & Detail Tambahan --}}
        <div class="pt-4 border-t border-slate-800 space-y-4 text-xs">
            <div class="space-y-1.5">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Deskripsi Event</div>
                <p class="text-slate-300 leading-relaxed whitespace-pre-line">{{ $event->description ?: 'Tidak ada deskripsi tambahan.' }}</p>
            </div>

            @if($event->requirements || $event->prizes)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-slate-800/80">
                    @if($event->requirements)
                        <div class="space-y-1">
                            <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Persyaratan</div>
                            <p class="text-slate-300 leading-relaxed whitespace-pre-line">{{ $event->requirements }}</p>
                        </div>
                    @endif
                    @if($event->prizes)
                        <div class="space-y-1">
                            <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Hadiah / Apresiasi</div>
                            <p class="text-slate-300 leading-relaxed whitespace-pre-line">{{ $event->prizes }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Daftar Peserta Event (10 per halaman) --}}
    <div class="rounded-2xl bg-slate-900 border border-slate-800 overflow-hidden shadow-xl">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <h2 class="text-sm font-bold text-white">Daftar Peserta Terdaftar</h2>
            <span class="text-xs font-mono text-slate-400">Total: {{ $participantStats['total'] }}</span>
        </div>

        @if($participants->isEmpty())
            <div class="py-10 px-4 text-center text-xs text-slate-400">
                Belum ada peserta yang mendaftar pada event ini.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-300">
                    <thead>
                        <tr class="border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400 bg-slate-950/60 whitespace-nowrap">
                            <th class="py-3 px-4">Nama Peserta</th>
                            <th class="py-3 px-4">Email</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Terdaftar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @foreach($participants as $p)
                            <tr class="hover:bg-slate-800/40 transition-colors">
                                <td class="py-3 px-4 font-bold text-white">{{ $p->user?->name ?? 'Pengguna dihapus' }}</td>
                                <td class="py-3 px-4 font-mono text-slate-400">{{ $p->user?->email ?? '-' }}</td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-800 text-slate-200 border border-slate-700">
                                        {{ str_replace('_', ' ', $p->status ?? 'registered') }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-mono text-slate-400 whitespace-nowrap">
                                    {{ $p->created_at ? $p->created_at->translatedFormat('d M Y H:i') : '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($participants->hasPages())
                <div class="px-5 py-4 border-t border-slate-800">
                    {{ $participants->links('vendor.pagination.admin-dark') }}
                </div>
            @endif
        @endif
    </div>

</div>
@endsection
