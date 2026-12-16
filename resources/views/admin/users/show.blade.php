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

<div class="space-y-6"
     x-data="{
        openSuspendModal: {{ $errors->has('reason') ? 'true' : 'false' }},
        historyTab: null,
        pointsPage: 1,
        streakPage: 1,
        participationPage: 1,
        perPage: 5,
        pointsHistory: @js($pointsHistoryItems ?? []),
        streakQrHistory: @js($streakQrHistoryItems ?? []),
        participations: @js($participationItems ?? []),
        openHistory(tab) {
            this.historyTab = (this.historyTab === tab) ? null : tab;
            if (this.historyTab) {
                this.$nextTick(() => {
                    this.$refs.historyPanel?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }
        },
        paginated(items, page) {
            const total = Math.max(1, Math.ceil(items.length / this.perPage));
            const safe = Math.min(Math.max(1, page), total);
            const start = (safe - 1) * this.perPage;
            return items.slice(start, start + this.perPage);
        },
        totalPages(items) {
            return Math.max(1, Math.ceil(items.length / this.perPage));
        }
     }">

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
    @php
        $isProvider = $user->role === 'community_owner';
        $primaryCommunity = $user->ownedCommunities->first();
        $totalOwnedFollowers = $user->ownedCommunities->sum(fn ($c) => (int) ($c->actual_followers_count ?? $c->followers_count ?? 0));
        $totalOwnedMembers = $user->ownedCommunities->sum(fn ($c) => (int) ($c->active_members_count ?? $c->members_count ?? 0));
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @if($isProvider)
            <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Pendapatan</div>
                <div class="text-xl sm:text-2xl font-extrabold text-emerald-300 font-mono mt-1.5">
                    Rp {{ number_format((float) ($totalOwnerRevenue ?? 0), 0, ',', '.') }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Pembayaran event disetujui</div>
            </div>

            <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Pengikut</div>
                <div class="text-2xl font-extrabold text-cyan-300 font-mono mt-1.5">
                    {{ number_format($totalOwnedFollowers) }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Pengikut komunitas</div>
            </div>

            <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Anggota Bergabung</div>
                <div class="text-2xl font-extrabold text-blue-300 font-mono mt-1.5">
                    {{ number_format($totalOwnedMembers) }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Anggota aktif komunitas</div>
            </div>

            <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Komunitas Dikelola</div>
                <div class="text-2xl font-extrabold text-indigo-300 font-mono mt-1.5">
                    {{ number_format($user->owned_communities_count) }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Sebagai pemilik/penyedia</div>
            </div>
        @else
            @php
                $lvl = (int) ($levelProgress['level'] ?? 1);
                $lvlName = (string) ($levelProgress['name'] ?? 'Pemula');
                $lvlPct = (int) ($levelProgress['progress_percentage'] ?? 0);
                $lvlToNext = (int) ($levelProgress['points_to_next'] ?? 0);
                $lvlIsMax = (bool) ($levelProgress['is_max'] ?? false);
                $curStreak = (int) ($streakSummary['current_weeks'] ?? 0);
                $maxStreak = (int) ($streakSummary['longest_weeks'] ?? 0);
            @endphp
            {{-- Klik untuk buka riwayat Poin Gerak --}}
            <button type="button"
                    @click="openHistory('points')"
                    :class="historyTab === 'points' ? 'border-amber-400/70 ring-1 ring-amber-400/40' : 'border-slate-800 hover:border-amber-500/50'"
                    class="p-4 rounded-2xl bg-slate-900 border text-left transition-all cursor-pointer group">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Poin Gerak</span>
                    <span class="text-[10px] font-semibold text-amber-300/80 group-hover:text-amber-300">Lihat Riwayat &rarr;</span>
                </div>
                <div class="text-2xl font-extrabold text-amber-300 font-mono mt-1.5">
                    {{ number_format((int) ($user->total_points ?? 0), 0, ',', '.') }} PTS
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">{{ number_format($user->points_histories_count) }} catatan poin</div>
            </button>

            {{-- Klik untuk buka detail Level (sama ke tab poin) --}}
            <button type="button"
                    @click="openHistory('points')"
                    :class="historyTab === 'points' ? 'border-blue-400/70 ring-1 ring-blue-400/40' : 'border-slate-800 hover:border-blue-500/50'"
                    class="p-4 rounded-2xl bg-slate-900 border text-left transition-all cursor-pointer">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Level Pengguna</span>
                    <span class="text-[10px] font-bold text-blue-300">Lv. {{ $lvl }}</span>
                </div>
                <div class="text-lg sm:text-xl font-extrabold text-white mt-1.5 truncate">
                    Level {{ $lvl }} &middot; {{ $lvlName }}
                </div>
                <div class="mt-2 h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-r from-blue-500 to-cyan-400" style="width: {{ max(0, min(100, $lvlPct)) }}%"></div>
                </div>
                <div class="text-[10px] text-slate-400 mt-1">
                    {{ $lvlIsMax ? 'Level maksimum tercapai' : number_format($lvlToNext, 0, ',', '.') . ' PTS ke level berikutnya' }}
                </div>
            </button>

            {{-- Klik untuk buka riwayat Streak QR --}}
            <button type="button"
                    @click="openHistory('streak')"
                    :class="historyTab === 'streak' ? 'border-emerald-400/70 ring-1 ring-emerald-400/40' : 'border-slate-800 hover:border-emerald-500/50'"
                    class="p-4 rounded-2xl bg-slate-900 border text-left transition-all cursor-pointer group">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Weekly Streak</span>
                    <span class="text-[10px] font-semibold text-emerald-300/80 group-hover:text-emerald-300">Lihat QR &rarr;</span>
                </div>
                <div class="text-2xl font-extrabold text-emerald-300 font-mono mt-1.5">
                    {{ number_format($curStreak) }} Minggu
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Rekor terbaik: {{ number_format($maxStreak) }} minggu</div>
            </button>

            <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Komunitas &amp; Partisipasi</div>
                <div class="text-2xl font-extrabold text-cyan-300 font-mono mt-1.5">
                    {{ number_format($user->participants_count) }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">{{ number_format($user->joined_communities_count) }} komunitas diikuti</div>
            </div>
        @endif
    </div>

    {{-- Profil & Riwayat Singkat --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Informasi Profil --}}
        <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300 pb-2.5 border-b border-slate-800">
                {{ $isProvider ? 'Informasi Profil Penyedia' : 'Informasi Profil' }}
            </h2>

            @if($isProvider)
                @php
                    $verifStatus = $primaryCommunity?->verification_status ?? 'pending';
                    $verifLabel = match($verifStatus) {
                        'verified' => 'Terverifikasi',
                        'rejected' => 'Ditolak',
                        default => 'Belum Terverifikasi',
                    };
                    $verifBadgeClass = match($verifStatus) {
                        'verified' => 'text-emerald-300',
                        'rejected' => 'text-rose-300',
                        default => 'text-amber-300',
                    };
                @endphp
                <dl class="space-y-2.5 text-xs">
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Cabang Olahraga</dt>
                        <dd class="text-cyan-300 font-semibold capitalize text-right">
                            {{ $primaryCommunity?->sport_category ?: '-' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Mendaftar Pada</dt>
                        <dd class="text-slate-200 font-mono text-right">
                            {{ $user->created_at ? $user->created_at->timezone($appTimezone)->translatedFormat('d M Y, H:i') . ' WIB' : '-' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Status Verifikasi</dt>
                        <dd class="font-bold text-right {{ $verifBadgeClass }}">{{ $verifLabel }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Terverifikasi Sejak</dt>
                        <dd class="text-slate-200 font-mono text-right">
                            {{ $primaryCommunity?->verified_at ? $primaryCommunity->verified_at->timezone($appTimezone)->translatedFormat('d M Y, H:i') . ' WIB' : '-' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Jumlah Pengikut</dt>
                        <dd class="text-slate-200 font-mono font-semibold text-right">
                            {{ number_format($totalOwnedFollowers) }} pengikut
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Jumlah Anggota</dt>
                        <dd class="text-slate-200 font-mono font-semibold text-right">
                            {{ number_format($totalOwnedMembers) }} bergabung
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 py-1.5">
                        <dt class="text-slate-400 shrink-0">Pendapatan Event</dt>
                        <dd class="text-emerald-300 font-mono font-bold text-right">
                            Rp {{ number_format((float) ($totalOwnerRevenue ?? 0), 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>
            @else
                <dl class="space-y-2.5 text-xs">
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-800/60">
                        <dt class="text-slate-400 shrink-0">Jenis Kelamin</dt>
                        <dd class="text-slate-200 font-semibold text-right">
                            {{ $user->gender === 'male' ? 'Laki-laki' : ($user->gender === 'female' ? 'Perempuan' : ($user->gender === 'other' ? 'Lainnya' : '-')) }}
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
                            {{ $user->sparring_open === null ? '-' : ($user->sparring_open ? 'Terbuka' : 'Tertutup') }}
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
            @endif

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

                    <div class="space-y-3">
                        @forelse($user->ownedCommunities as $comm)
                            @php
                                $commBannerUrl = null;
                                if (!empty($comm->cover_image)) {
                                    $commBannerUrl = \Illuminate\Support\Str::startsWith($comm->cover_image, ['http://', 'https://'])
                                        ? $comm->cover_image
                                        : (file_exists(public_path('media/' . ltrim($comm->cover_image, '/')))
                                            ? asset('media/' . ltrim($comm->cover_image, '/'))
                                            : \Illuminate\Support\Facades\Storage::url($comm->cover_image));
                                }
                                $commFollowers = (int) ($comm->actual_followers_count ?? $comm->followers_count ?? 0);
                                $commMembers = (int) ($comm->active_members_count ?? $comm->members_count ?? 0);
                                $commRevenue = (float) ($communityRevenues[$comm->id] ?? 0);
                            @endphp
                            <div class="rounded-xl bg-slate-950/70 border border-slate-800 overflow-hidden">
                                @if($commBannerUrl)
                                    <div class="h-36 w-full bg-slate-900 border-b border-slate-800 overflow-hidden">
                                        <img src="{{ $commBannerUrl }}"
                                             alt="Banner {{ $comm->name }}"
                                             class="w-full h-full object-cover"
                                             onerror="this.parentElement.style.display='none'">
                                    </div>
                                @else
                                    <div class="px-4 py-3 bg-slate-900/60 border-b border-slate-800 text-[11px] text-slate-500 italic">
                                        Belum ada foto banner komunitas yang diunggah.
                                    </div>
                                @endif

                                <div class="p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                    <div class="min-w-0 space-y-1.5">
                                        <a href="{{ route('admin.communities.show', $comm) }}"
                                           class="text-xs font-bold text-white hover:text-cyan-400 transition-colors break-words">
                                            {{ $comm->name }}
                                        </a>
                                        <div class="text-[11px] text-slate-400 flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span>Cabang: <strong class="text-slate-200">{{ ucfirst($comm->sport_category ?? '-') }}</strong></span>
                                            <span>Kota: <strong class="text-slate-200">{{ $comm->city ?: '-' }}</strong></span>
                                            <span>Terdaftar: <strong class="text-slate-200">{{ $comm->created_at ? $comm->created_at->timezone($appTimezone)->translatedFormat('d M Y') : '-' }}</strong></span>
                                        </div>
                                        <div class="text-[11px] text-slate-400 flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span>Pengikut: <strong class="text-cyan-300 font-mono">{{ number_format($commFollowers) }}</strong></span>
                                            <span>Anggota Bergabung: <strong class="text-blue-300 font-mono">{{ number_format($commMembers) }}</strong></span>
                                            <span>Pendapatan Event: <strong class="text-emerald-300 font-mono">Rp {{ number_format($commRevenue, 0, ',', '.') }}</strong></span>
                                        </div>
                                        @if($comm->verification_status === 'verified' && $comm->verified_at)
                                            <div class="text-[11px] text-emerald-300/90">
                                                Terverifikasi pada {{ $comm->verified_at->timezone($appTimezone)->translatedFormat('d M Y, H:i') }} WIB
                                            </div>
                                        @endif
                                        @if(! $comm->is_active && $comm->suspended_reason)
                                            <div class="text-[11px] text-rose-300 mt-1 break-words">
                                                Alasan tangguh: {{ $comm->suspended_reason }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $comm->verification_status === 'verified' ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' : ($comm->verification_status === 'rejected' ? 'bg-rose-500/15 text-rose-300 border border-rose-500/30' : 'bg-amber-500/15 text-amber-300 border border-amber-500/30') }}">
                                            {{ $comm->verification_status === 'verified' ? 'Terverifikasi' : ($comm->verification_status === 'rejected' ? 'Ditolak' : 'Belum Terverifikasi') }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $comm->is_active ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30' : 'bg-rose-500/15 text-rose-400 border border-rose-500/30' }}">
                                            {{ $comm->is_active ? 'Aktif' : 'Ditangguhkan' }}
                                        </span>
                                        <a href="{{ route('admin.communities.show', $comm) }}"
                                           class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-[11px] font-semibold transition-colors">
                                            Detail &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 italic">Penyedia ini belum mengelola komunitas apa pun.</p>
                        @endforelse
                    </div>
                </div>
            @endif

            {{-- Panel Riwayat Poin Gerak & Streak QR (Interaktif + Alpine Pagination) --}}
            @if(! $isProvider)
                <div x-ref="historyPanel"
                     x-show="historyTab !== null"
                     x-cloak
                     x-transition
                     class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-800">
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    @click="historyTab = 'points'"
                                    :class="historyTab === 'points' ? 'bg-amber-500/20 text-amber-300 border-amber-500/40' : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-white'"
                                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition cursor-pointer">
                                Riwayat Poin Gerak (<span x-text="pointsHistory.length"></span>)
                            </button>
                            <button type="button"
                                    @click="historyTab = 'streak'"
                                    :class="historyTab === 'streak' ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40' : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-white'"
                                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition cursor-pointer">
                                Riwayat Streak &amp; Scan QR (<span x-text="streakQrHistory.length"></span>)
                            </button>
                        </div>
                        <button type="button" @click="historyTab = null" class="text-xs text-slate-400 hover:text-white cursor-pointer">
                            Tutup &times;
                        </button>
                    </div>

                    {{-- Tab 1: Riwayat Poin Gerak --}}
                    <div x-show="historyTab === 'points'" class="space-y-2.5">
                        <template x-if="pointsHistory.length === 0">
                            <p class="text-xs text-slate-500 italic">Belum ada riwayat perolehan Poin Gerak.</p>
                        </template>
                        <template x-for="item in paginated(pointsHistory, pointsPage)" :key="'pts-' + item.id">
                            <div class="p-3.5 rounded-xl bg-slate-950/70 border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-white break-words" x-text="item.description"></div>
                                    <div class="text-[11px] text-slate-400 mt-0.5 flex flex-wrap items-center gap-x-2">
                                        <span class="uppercase font-semibold text-cyan-300" x-text="item.source"></span>
                                        <span>&bull;</span>
                                        <span x-text="item.date_label"></span>
                                        <template x-if="item.activity_title">
                                            <span>&bull; <span class="text-slate-300" x-text="item.activity_title"></span></span>
                                        </template>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-300 font-mono text-xs font-bold"
                                          x-text="(item.points >= 0 ? '+' : '') + item.points + ' PTS'"></span>
                                </div>
                            </div>
                        </template>

                        <div x-show="totalPages(pointsHistory) > 1" class="pt-2 flex items-center justify-between text-xs text-slate-400">
                            <span>Halaman <strong class="text-white" x-text="pointsPage"></strong> / <span x-text="totalPages(pointsHistory)"></span></span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="if (pointsPage > 1) pointsPage--" :disabled="pointsPage <= 1"
                                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 font-semibold cursor-pointer">Sebelumnya</button>
                                <button type="button" @click="if (pointsPage < totalPages(pointsHistory)) pointsPage++" :disabled="pointsPage >= totalPages(pointsHistory)"
                                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 font-semibold cursor-pointer">Berikutnya</button>
                            </div>
                        </div>
                    </div>

                    {{-- Tab 2: Riwayat Streak & QR Check-in --}}
                    <div x-show="historyTab === 'streak'" class="space-y-2.5">
                        <template x-if="streakQrHistory.length === 0">
                            <p class="text-xs text-slate-500 italic">Belum ada riwayat absensi QR / kehadiran terverifikasi.</p>
                        </template>
                        <template x-for="item in paginated(streakQrHistory, streakPage)" :key="'stk-' + item.id">
                            <div class="p-3.5 rounded-xl bg-slate-950/70 border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-white break-words" x-text="item.title"></div>
                                    <div class="text-[11px] text-slate-400 mt-0.5 flex flex-wrap items-center gap-x-2">
                                        <span x-text="item.kind"></span>
                                        <span>&bull;</span>
                                        <span class="text-cyan-300" x-text="item.community"></span>
                                        <span>&bull;</span>
                                        <span x-text="item.date_label"></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30"
                                          x-text="item.method"></span>
                                    <template x-if="item.streak_enabled">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-500/15 text-blue-300 border border-blue-500/30">Streak</span>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <div x-show="totalPages(streakQrHistory) > 1" class="pt-2 flex items-center justify-between text-xs text-slate-400">
                            <span>Halaman <strong class="text-white" x-text="streakPage"></strong> / <span x-text="totalPages(streakQrHistory)"></span></span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="if (streakPage > 1) streakPage--" :disabled="streakPage <= 1"
                                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 font-semibold cursor-pointer">Sebelumnya</button>
                                <button type="button" @click="if (streakPage < totalPages(streakQrHistory)) streakPage++" :disabled="streakPage >= totalPages(streakQrHistory)"
                                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 font-semibold cursor-pointer">Berikutnya</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Keanggotaan Komunitas (Hanya untuk Pengguna Biasa, atau bila Penyedia memang memiliki keanggotaan) --}}
            @if(! $isProvider || $user->joinedCommunities->isNotEmpty())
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
            @endif

            {{-- Riwayat Aktivitas Terbaru (Alpine Pagination 5 per halaman) --}}
            <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800 space-y-3">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-800">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300">
                        Riwayat Partisipasi
                    </h2>
                    <span class="text-[11px] font-mono text-slate-400" x-text="participations.length + ' catatan'"></span>
                </div>

                <div class="space-y-2.5">
                    <template x-if="participations.length === 0">
                        <p class="text-xs text-slate-500 italic">Belum ada riwayat partisipasi jadwal atau event.</p>
                    </template>
                    <template x-for="p in paginated(participations, participationPage)" :key="'part-' + p.id">
                        <div class="p-3.5 rounded-xl bg-slate-950/70 border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-white break-words" x-text="p.title"></div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    <span x-text="p.kind"></span> &bull; Daftar <span x-text="p.date_label"></span>
                                </div>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-200 border border-slate-700 w-fit shrink-0"
                                  x-text="p.status"></span>
                        </div>
                    </template>
                </div>

                <div x-show="totalPages(participations) > 1" class="pt-2 border-t border-slate-800 flex items-center justify-between text-xs text-slate-400">
                    <span>Halaman <strong class="text-white" x-text="participationPage"></strong> / <span x-text="totalPages(participations)"></span></span>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="if (participationPage > 1) participationPage--" :disabled="participationPage <= 1"
                                class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 font-semibold cursor-pointer">Sebelumnya</button>
                        <button type="button" @click="if (participationPage < totalPages(participations)) participationPage++" :disabled="participationPage >= totalPages(participations)"
                                class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 font-semibold cursor-pointer">Berikutnya</button>
                    </div>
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
