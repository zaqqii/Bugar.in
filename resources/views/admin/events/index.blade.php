@extends('layouts.admin')

@section('title', 'Event & Turnamen — Console Ops Bugar.in')

@section('content')
<div class="space-y-6">

    {{-- Hero Header --}}
    <div class="rounded-3xl bg-gradient-to-r from-slate-900 via-slate-900/95 to-orange-950/30 border border-slate-800 p-6 lg:p-7 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 shadow-xl">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-orange-500/10 border border-orange-500/20 text-xs font-bold text-orange-300 mb-3">
                <span class="w-2 h-2 rounded-full bg-orange-400 animate-pulse"></span>
                <span>Monitoring Event &amp; Kompetisi</span>
            </div>
            <h1 class="text-2xl lg:text-3xl font-extrabold tracking-tight text-white">
                Event &amp; Turnamen
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 mt-1 max-w-2xl">
                Pantau seluruh agenda event, turnamen, dan fun match yang diterbitkan oleh komunitas olahraga di Bugar.in.
            </p>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 shrink-0">
            <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Total</div>
                <div class="text-xl font-bold text-white mt-0.5 font-mono">{{ number_format($stats['total']) }}</div>
            </div>
            <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-emerald-400 font-semibold">Aktif</div>
                <div class="text-xl font-bold text-emerald-400 mt-0.5 font-mono">{{ number_format($stats['active']) }}</div>
            </div>
            <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-blue-400 font-semibold">Selesai</div>
                <div class="text-xl font-bold text-blue-400 mt-0.5 font-mono">{{ number_format($stats['completed']) }}</div>
            </div>
            <div class="px-4 py-3 rounded-xl bg-slate-950/70 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-amber-400 font-semibold">Berbayar</div>
                <div class="text-xl font-bold text-amber-400 mt-0.5 font-mono">{{ number_format($stats['paid']) }}</div>
            </div>
        </div>
    </div>

    {{-- Filter Bar --}}
    <div class="rounded-2xl bg-slate-900 border border-slate-800 p-3.5">
        <form method="GET" action="{{ route('admin.events.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label for="search" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                    Cari Event / Komunitas / Lokasi
                </label>
                <input type="text" id="search" name="search" value="{{ request('search') }}"
                       placeholder="Ketik judul event, lokasi, atau komunitas..."
                       class="w-full rounded-lg bg-slate-950 border border-slate-700/80 text-xs text-slate-100 placeholder-slate-500 px-3 py-1.5 focus:outline-none focus:border-blue-500">
            </div>

            <div class="md:col-span-3">
                <label for="status" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                    Status Event
                </label>
                <select id="status" name="status"
                        class="w-full rounded-lg bg-slate-950 border border-slate-700/80 text-xs text-slate-100 px-3 py-1.5 focus:outline-none focus:border-blue-500 cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="published" @selected(request('status') === 'published')>Published (Terbuka)</option>
                    <option value="ongoing" @selected(request('status') === 'ongoing')>Ongoing (Berlangsung)</option>
                    <option value="registration_closed" @selected(request('status') === 'registration_closed')>Pendaftaran Ditutup</option>
                    <option value="completed" @selected(request('status') === 'completed')>Completed (Selesai)</option>
                    <option value="draft" @selected(request('status') === 'draft')>Draft</option>
                    <option value="cancelled" @selected(request('status') === 'cancelled')>Dibatalkan</option>
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="type" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                    Tipe
                </label>
                <select id="type" name="type"
                        class="w-full rounded-lg bg-slate-950 border border-slate-700/80 text-xs text-slate-100 px-3 py-1.5 focus:outline-none focus:border-blue-500 cursor-pointer">
                    <option value="">Semua Tipe</option>
                    @foreach($types as $t)
                        <option value="{{ $t }}" @selected(request('type') === $t)>{{ ucfirst($t) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2 flex items-center gap-2">
                <button type="submit" class="flex-1 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-colors cursor-pointer">
                    Terapkan
                </button>
                @if(request()->hasAny(['search', 'status', 'type']))
                    <a href="{{ route('admin.events.index') }}" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold border border-slate-700 transition-colors">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="rounded-2xl bg-slate-900 border border-slate-800 overflow-hidden shadow-xl">
        @if($events->isEmpty())
            <div class="py-12 px-4 text-center text-xs text-slate-400">
                Belum ada event yang cocok dengan filter saat ini.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-300">
                    <thead>
                        <tr class="border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400 bg-slate-950/60 whitespace-nowrap">
                            <th class="py-3 px-4">Event &amp; Komunitas</th>
                            <th class="py-3 px-4">Tipe</th>
                            <th class="py-3 px-4">Tanggal &amp; Lokasi</th>
                            <th class="py-3 px-4">Biaya</th>
                            <th class="py-3 px-4">Peserta</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @foreach($events as $event)
                            @php
                                $statusBadge = match($event->status) {
                                    'published' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                                    'ongoing' => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
                                    'completed' => 'bg-blue-500/15 text-blue-300 border-blue-500/30',
                                    'cancelled' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                                    default => 'bg-slate-800 text-slate-300 border-slate-700',
                                };
                            @endphp
                            <tr class="hover:bg-slate-800/40 transition-colors">
                                <td class="py-3.5 px-4 max-w-[240px]">
                                    <div class="font-bold text-white truncate" title="{{ $event->title }}">{{ $event->title }}</div>
                                    <div class="text-[11px] text-slate-400 truncate mt-0.5">
                                        {{ $event->community?->name ?? 'Komunitas' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-orange-500/15 text-orange-300 border border-orange-500/30">
                                        {{ ucfirst($event->type ?? 'Event') }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 max-w-[200px]">
                                    <div class="font-mono text-slate-200">
                                        {{ $event->event_date ? $event->event_date->translatedFormat('d M Y') : '-' }}
                                    </div>
                                    <div class="text-[11px] text-slate-400 truncate mt-0.5" title="{{ $event->location }}">
                                        {{ $event->location ?: '-' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap font-bold {{ $event->registration_fee > 0 ? 'text-amber-400' : 'text-emerald-400' }}">
                                    {{ $event->registration_fee > 0 ? 'Rp ' . number_format($event->registration_fee, 0, ',', '.') : 'Gratis' }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap font-mono text-slate-200">
                                    {{ $event->participants_count }}{{ $event->capacity ? ' / ' . $event->capacity : '' }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border {{ $statusBadge }}">
                                        {{ str_replace('_', ' ', $event->status ?? 'draft') }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.events.show', $event) }}"
                                       class="px-3 py-1.5 rounded-xl bg-blue-600/15 hover:bg-blue-600 text-blue-300 hover:text-white border border-blue-500/30 font-semibold text-[11px] transition-colors inline-flex items-center gap-1">
                                        <span>Detail</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($events->hasPages())
                <div class="px-5 py-4 border-t border-slate-800">
                    {{ $events->links('vendor.pagination.admin-dark') }}
                </div>
            @endif
        @endif
    </div>

</div>
@endsection
