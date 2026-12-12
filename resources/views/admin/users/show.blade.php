@extends('layouts.admin')

@section('title', 'Detail Pengguna: ' . $user->name . ' — Console Ops Bugar.in')

@section('content')
@php
    $appTimezone = config('app.timezone', 'Asia/Jakarta');
    $userInitials = collect(explode(' ', $user->name ?? 'User'))
        ->filter()
        ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
        ->take(2)
        ->implode('');
    $suspendedAtLabel = $user->suspended_at
        ? $user->suspended_at->timezone($appTimezone)->translatedFormat('d M Y, H:i') . ' WIB'
        : null;
@endphp

<div class="space-y-6" x-data="{ openSuspendModal: {{ $errors->has('reason') ? 'true' : 'false' }} }">

    {{-- Breadcrumb & Tombol Kembali --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-400 min-w-0">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-white transition-colors">Console Ops</a>
            <span class="text-slate-600">/</span>
            <a href="{{ route('admin.users.index') }}" class="hover:text-white transition-colors">Data Pengguna</a>
            <span class="text-slate-600">/</span>
            <span class="text-cyan-400 truncate max-w-[200px] sm:max-w-xs">{{ $user->name }}</span>
        </div>

        <a href="{{ route('admin.users.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-200 text-xs font-semibold border border-slate-800 transition-colors">
            &larr; Kembali ke Daftar Pengguna
        </a>
    </div>

    {{-- Error Validasi --}}
    @if($errors->any())
        <div role="alert" class="p-4 rounded-2xl bg-rose-950/60 border border-rose-500/30 text-rose-200 text-xs space-y-1">
            <div class="font-bold text-rose-300">Validasi gagal:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li class="break-words">{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Header Profil Pengguna & Aksi Penangguhan --}}
    <div class="p-5 sm:p-6 rounded-2xl bg-slate-900 border border-slate-800 shadow-sm space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-5">
            <div class="flex items-start gap-4 min-w-0">
                <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl overflow-hidden bg-gradient-to-br from-blue-600 via-indigo-600 to-cyan-500 flex items-center justify-center text-white font-extrabold text-lg shrink-0 shadow-sm">
                    @if($user->avatar_url)
                        <img src="{{ $user->avatar_url }}"
                             alt="{{ $user->name }}"
                             class="w-full h-full object-cover"
                             onerror="this.style.display='none'">
                    @else
                        {{ $userInitials ?: 'U' }}
                    @endif
                </div>

                <div class="min-w-0 flex-1 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        @if($user->role === 'admin')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-500/20 text-amber-300 border border-amber-500/30">
                                Administrator
                            </span>
                        @elseif($user->role === 'community_owner')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                                Penyedia Komunitas
                            </span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-500/15 text-blue-300 border border-blue-500/30">
                                Pengguna
                            </span>
                        @endif

                        @if($user->is_active)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                <span>Aktif</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-500/15 text-rose-400 border border-rose-500/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                                <span>Ditangguhkan</span>
                            </span>
                        @endif
                    </div>

                    <h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-tight break-words">
                        {{ $user->name }}
                    </h1>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-400">
                        <span class="font-mono text-cyan-400 break-all">
                            {{ '@' . ($user->username ?? \Illuminate\Support\Str::before($user->email, '@')) }}
                        </span>
                        <span class="break-all">{{ $user->email }}</span>
                        <span>Telepon: <strong class="text-slate-200 font-mono">{{ $user->phone ?: '-' }}</strong></span>
                        <span>Bergabung: <strong class="text-slate-200">{{ $user->created_at ? $user->created_at->timezone($appTimezone)->translatedFormat('d M Y, H:i') . ' WIB' : '-' }}</strong></span>
                    </div>
                </div>
            </div>

            {{-- Tombol Aksi Penangguhan / Aktivasi (Tidak Tampil untuk Role Admin) --}}
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                @if($canManageSuspension)
                    @if($user->is_active)
                        <button type="button"
                                @click="openSuspendModal = true"
                                class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold shadow-lg shadow-rose-600/20 transition-colors cursor-pointer inline-flex items-center justify-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                            </svg>
                            <span>Tangguhkan Akun</span>
                        </button>
                    @else
                        <form method="POST"
                              action="{{ route('admin.users.activate', $user) }}"
                              onsubmit="return confirm('Aktifkan kembali akun {{ addslashes($user->name) }} agar pengguna dapat masuk kembali?');">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-lg shadow-emerald-600/20 transition-colors cursor-pointer inline-flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>Aktifkan Kembali</span>
                            </button>
                        </form>
                    @endif
                @else
                    <span class="px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-slate-400 text-xs font-semibold">
                        Akun administrator dilindungi
                    </span>
                @endif
            </div>
        </div>

        {{-- Banner Status Ditangguhkan --}}
        @if(! $user->is_active)
            <div class="p-4 rounded-xl bg-rose-950/50 border border-rose-500/30 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-extrabold uppercase tracking-wider text-rose-300">
                        Akun Ditangguhkan
                    </span>
                    @if($suspendedAtLabel)
                        <span class="text-[11px] font-mono text-rose-200/80">
                            Ditangguhkan pada {{ $suspendedAtLabel }}
                        </span>
                    @endif
                </div>
                <div class="text-xs text-rose-100 leading-relaxed break-words">
                    <span class="font-semibold text-rose-300">Alasan penangguhan:</span>
                    {{ $user->suspended_reason ?: 'Tidak ada alasan penangguhan yang tercatat.' }}
                </div>
                <p class="text-[11px] text-rose-200/75">
                    Sesi aktif akun ini telah dicabut dan pengguna tidak dapat mengakses area login sampai diaktifkan kembali oleh administrator.
                </p>
            </div>
        @endif
    </div>

    {{-- Ringkasan Metrik Pengguna --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Poin</div>
            <div class="text-2xl font-extrabold text-amber-300 font-mono mt-1.5">
                {{ number_format((int) ($user->total_points ?? 0)) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ number_format($user->points_histories_count) }} catatan poin</div>
        </div>

        <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Komunitas Diikuti</div>
            <div class="text-2xl font-extrabold text-cyan-300 font-mono mt-1.5">
                {{ number_format($user->joined_communities_count) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">Keanggotaan komunitas</div>
        </div>

        <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Komunitas Dikelola</div>
            <div class="text-2xl font-extrabold text-indigo-300 font-mono mt-1.5">
                {{ number_format($user->owned_communities_count) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">Sebagai pemilik/penyedia</div>
        </div>

        <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Partisipasi</div>
            <div class="text-2xl font-extrabold text-emerald-300 font-mono mt-1.5">
                {{ number_format($user->participants_count) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">Jadwal &amp; event diikuti</div>
        </div>
    </div>

    {{-- Profil & Riwayat Singkat --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Informasi Profil --}}
        <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300 pb-2.5 border-b border-slate-800">
                Informasi Profil
            </h2>

            <dl class="space-y-2.5 text-xs">
                <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                    <dt class="text-slate-400 shrink-0">Jenis Kelamin</dt>
                    <dd class="text-slate-200 font-semibold text-right">
                        {{ $user->gender === 'male' ? 'Laki-laki' : ($user->gender === 'female' ? 'Perempuan' : '-') }}
                    </dd>
                </div>
                <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                    <dt class="text-slate-400 shrink-0">Tanggal Lahir</dt>
                    <dd class="text-slate-200 font-mono text-right">
                        {{ $user->date_of_birth ? \Carbon\Carbon::parse($user->date_of_birth)->translatedFormat('d M Y') : '-' }}
                    </dd>
                </div>
                <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                    <dt class="text-slate-400 shrink-0">Level Kebugaran</dt>
                    <dd class="text-slate-200 font-semibold capitalize text-right">{{ $user->fitness_level ?: '-' }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                    <dt class="text-slate-400 shrink-0">Target Mingguan</dt>
                    <dd class="text-slate-200 font-semibold text-right">
                        {{ $user->weekly_target ? $user->weekly_target . ' sesi/minggu' : '-' }}
                    </dd>
                </div>
                <div class="flex items-start justify-between gap-3 py-1.5">
                    <dt class="text-slate-400 shrink-0">Status Sparring</dt>
                    <dd class="font-semibold text-right {{ $user->sparring_open ? 'text-indigo-300' : 'text-slate-400' }}">
                        {{ $user->sparring_open ? 'Terbuka' : 'Tertutup' }}
                    </dd>
                </div>
            </dl>

            <div class="pt-2 border-t border-slate-800 space-y-1.5">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Cabang Olahraga Minat</div>
                <div class="flex flex-wrap gap-1.5">
                    @forelse((is_array($user->sports) ? $user->sports : []) as $sport)
                        <span class="px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-800 text-cyan-300 text-xs font-semibold capitalize">
                            {{ $sport }}
                        </span>
                    @empty
                        <span class="text-xs text-slate-500 italic">Belum memilih cabang olahraga.</span>
                    @endforelse
                </div>
            </div>

            <div class="pt-2 border-t border-slate-800 space-y-1.5">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Bio</div>
                <p class="text-xs text-slate-300 leading-relaxed break-words">
                    {{ $user->bio ?: 'Belum ada bio profil.' }}
                </p>
            </div>
        </div>

        {{-- Riwayat Komunitas & Aktivitas --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Komunitas yang Dikelola --}}
            @if($user->role === 'community_owner' || $user->ownedCommunities->isNotEmpty())
                <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-3">
                    <div class="flex items-center justify-between pb-2.5 border-b border-slate-800">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300">
                            Komunitas yang Dikelola
                        </h2>
                        <span class="text-[11px] font-mono text-indigo-300">{{ $user->ownedCommunities->count() }} komunitas</span>
                    </div>

                    <div class="space-y-2.5">
                        @forelse($user->ownedCommunities as $comm)
                            <div class="p-3.5 rounded-xl bg-slate-950/70 border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('admin.communities.show', $comm) }}"
                                       class="text-xs font-bold text-white hover:text-cyan-400 transition-colors break-words">
                                        {{ $comm->name }}
                                    </a>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        {{ ucfirst($comm->sport_category ?? 'Umum') }} &bull; {{ $comm->city ?: 'Indonesia' }} &bull; {{ $comm->members_count ?? 0 }} anggota
                                    </div>
                                    @if(! $comm->is_active && $comm->suspended_reason)
                                        <div class="text-[11px] text-rose-300 mt-1 break-words">
                                            Alasan tangguh: {{ $comm->suspended_reason }}
                                        </div>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $comm->is_active ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30' : 'bg-rose-500/15 text-rose-400 border border-rose-500/30' }}">
                                        {{ $comm->is_active ? 'Aktif' : 'Ditangguhkan' }}
                                    </span>
                                    <a href="{{ route('admin.communities.show', $comm) }}"
                                       class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-[11px] font-semibold transition-colors">
                                        Detail &rarr;
                                    </a>
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 italic">Penyedia ini belum mengelola komunitas apa pun.</p>
                        @endforelse
                    </div>
                </div>
            @endif

            {{-- Keanggotaan Komunitas --}}
            <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-3">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-800">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300">
                        Keanggotaan Komunitas
                    </h2>
                    <span class="text-[11px] font-mono text-cyan-300">{{ $user->joinedCommunities->count() }} komunitas</span>
                </div>

                <div class="space-y-2.5">
                    @forelse($user->joinedCommunities as $comm)
                        <div class="p-3.5 rounded-xl bg-slate-950/70 border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('admin.communities.show', $comm) }}"
                                   class="text-xs font-bold text-white hover:text-cyan-400 transition-colors break-words">
                                    {{ $comm->name }}
                                </a>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    {{ ucfirst($comm->sport_category ?? 'Umum') }} &bull; {{ $comm->city ?: 'Indonesia' }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 text-[11px]">
                                <span class="px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 font-semibold uppercase text-[10px]">
                                    {{ $comm->pivot->status ?? 'active' }}
                                </span>
                                @if(! empty($comm->pivot->joined_at))
                                    <span class="text-slate-400 font-mono">
                                        {{ \Carbon\Carbon::parse($comm->pivot->joined_at)->translatedFormat('d M Y') }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">Pengguna ini belum bergabung dengan komunitas mana pun.</p>
                    @endforelse
                </div>
            </div>

            {{-- Riwayat Aktivitas Terbaru --}}
            <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-3">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-800">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300">
                        Riwayat Partisipasi Terbaru
                    </h2>
                    <span class="text-[11px] font-mono text-slate-400">5 terbaru</span>
                </div>

                <div class="space-y-2.5">
                    @forelse($user->participants as $participant)
                        <div class="p-3.5 rounded-xl bg-slate-950/70 border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-white break-words">
                                    {{ $participant->participatable->title ?? ('Aktivitas #' . $participant->participatable_id) }}
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    {{ class_basename($participant->participatable_type) === 'Event' ? 'Event' : 'Jadwal' }}
                                    &bull;
                                    Daftar {{ $participant->registered_at ? $participant->registered_at->timezone($appTimezone)->translatedFormat('d M Y, H:i') : '-' }}
                                </div>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-200 border border-slate-700 w-fit shrink-0">
                                {{ $participant->statusLabel() }}
                            </span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">Belum ada riwayat partisipasi jadwal atau event.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Penangguhan Akun (Hanya dirender bila bukan akun admin/diri sendiri dan masih aktif) --}}
    @if($canManageSuspension && $user->is_active)
        <div x-show="openSuspendModal"
             x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs"
             role="dialog"
             aria-modal="true"
             aria-labelledby="suspend-user-modal-title"
             style="display: none;">
            <div @click.away="openSuspendModal = false"
                 class="w-full max-w-lg rounded-2xl bg-slate-900 border border-slate-700 p-5 sm:p-6 shadow-2xl space-y-4">
                <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-800">
                    <div>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-500/15 text-rose-400 border border-rose-500/30 mb-1.5">
                            Konfirmasi Penangguhan
                        </span>
                        <h3 id="suspend-user-modal-title" class="text-base font-bold text-white">
                            Tangguhkan Akun {{ $user->name }}
                        </h3>
                    </div>
                    <button type="button" @click="openSuspendModal = false" class="text-slate-400 hover:text-white text-lg cursor-pointer">&times;</button>
                </div>

                <div class="p-3.5 rounded-xl bg-amber-950/40 border border-amber-500/30 text-xs text-amber-200 leading-relaxed">
                    Sesi login aktif akun ini akan segera dihapus dan pengguna langsung kehilangan akses pada permintaan berikutnya sambil melihat alasan penangguhan.
                </div>

                <form method="POST"
                      action="{{ route('admin.users.suspend', $user) }}"
                      onsubmit="return confirm('Yakin ingin menangguhkan akun {{ addslashes($user->name) }}?');"
                      class="space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="suspend_user_reason" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-1.5">
                            Alasan Penangguhan <span class="text-rose-400">* (minimal 10 karakter)</span>
                        </label>
                        <textarea id="suspend_user_reason"
                                  name="reason"
                                  rows="4"
                                  required
                                  minlength="10"
                                  maxlength="1000"
                                  placeholder="Jelaskan alasan penangguhan akun secara jelas dan spesifik..."
                                  class="w-full rounded-xl bg-slate-950 border border-slate-700 text-xs sm:text-sm text-slate-100 placeholder-slate-500 p-3 focus:outline-none focus:border-rose-500 focus:ring-1 focus:ring-rose-500">{{ old('reason') }}</textarea>
                        @error('reason')
                            <p class="text-xs text-rose-400 mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2.5 pt-1">
                        <button type="button"
                                @click="openSuspendModal = false"
                                class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold border border-slate-700 transition-colors cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                                class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold shadow-lg shadow-rose-600/20 transition-colors cursor-pointer">
                            Konfirmasi &amp; Tangguhkan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

</div>
@endsection
