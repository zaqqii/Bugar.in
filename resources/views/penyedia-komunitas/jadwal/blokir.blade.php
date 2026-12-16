@extends('layouts.penyedia-komunitas')

@section('title', 'Daftar Anggota Terblokir - Penyedia Komunitas')

@section('content')
<div class="max-w-4xl mx-auto pb-16 space-y-6" x-data="{
    confirmModalOpen: false,
    confirmActionUrl: '',
    confirmUserName: '',
    isSubmitting: false,
    openUnblockConfirm(url, name) {
        this.confirmActionUrl = url;
        this.confirmUserName = name;
        this.isSubmitting = false;
        this.confirmModalOpen = true;
    }
}">

    {{-- Breadcrumb & Back --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('penyedia-komunitas.dashboard') }}"
           class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-primary-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali ke Dashboard
        </a>
    </div>

    {{-- Header --}}
    <div class="flex items-start justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-primary-50 text-primary-700 text-xs font-bold tracking-wide uppercase mb-2">
                <span class="w-2 h-2 rounded-full bg-primary-600"></span>
                KEAMANAN KOMUNITAS &bull; {{ strtoupper($community->name) }}
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                Daftar Anggota Terblokir
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Pengguna di daftar ini tidak dapat bergabung dengan seluruh jadwal sesi yang diselenggarakan oleh {{ $community->name }}.
            </p>
        </div>
    </div>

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

    {{-- Table Card --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-slate-900">Anggota Diblokir</h2>
            <span class="px-3 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">
                Total: {{ $blocks->total() }} Pengguna
            </span>
        </div>

        @if($blocks->isEmpty())
            <div class="p-12 text-center">
                <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h4 class="text-sm font-bold text-slate-800">Tidak Ada Anggota yang Diblokir</h4>
                <p class="text-xs text-slate-400 max-w-xs mx-auto mt-1">
                    Semua pengguna memiliki hak normal untuk bergabung ke jadwal sesi komunitas Anda.
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 uppercase tracking-wider font-bold border-b border-slate-100">
                            <th class="py-3 px-5">Pengguna</th>
                            <th class="py-3 px-5">Alasan Pemblokiran</th>
                            <th class="py-3 px-5">Diblokir Oleh</th>
                            <th class="py-3 px-5">Tanggal Diblokir</th>
                            <th class="py-3 px-5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @foreach($blocks as $block)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center gap-3">
                                        @if(!empty($block->user?->avatar))
                                            <img src="{{ \Illuminate\Support\Str::startsWith($block->user->avatar, ['http://', 'https://']) ? $block->user->avatar : \Illuminate\Support\Facades\Storage::url($block->user->avatar) }}"
                                                 alt="{{ $block->user->name ?? 'Pengguna' }}"
                                                 class="w-8 h-8 rounded-full object-cover shrink-0">
                                        @else
                                            <div class="w-8 h-8 rounded-full bg-primary-100 text-primary-700 font-bold flex items-center justify-center shrink-0">
                                                {{ strtoupper(substr($block->user->name ?? 'U', 0, 1)) }}
                                            </div>
                                        @endif
                                        <div>
                                            <span class="block font-bold text-slate-900">
                                                {{ $block->user->name ?? 'Pengguna #' . $block->user_id }}
                                            </span>
                                            @if(!empty($block->user?->username))
                                                <span class="block text-[11px] text-slate-400">
                                                    {{ '@' . $block->user->username }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-5 text-slate-600">
                                    {{ $block->reason ?? 'Tidak ada alasan dicantumkan' }}
                                </td>
                                <td class="py-3.5 px-5 text-slate-500">
                                    {{ $block->blocker->name ?? 'Pengelola' }}
                                </td>
                                <td class="py-3.5 px-5 text-slate-500">
                                    {{ $block->created_at ? $block->created_at->translatedFormat('d M Y, H:i') : '-' }} WIB
                                </td>
                                <td class="py-3.5 px-5 text-right">
                                    <button type="button"
                                            @click="openUnblockConfirm('{{ route('penyedia-komunitas.jadwal.unblock', $block) }}', '{{ addslashes($block->user->name ?? 'Pengguna #' . $block->user_id) }}')"
                                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition shadow-2xs">
                                        Buka Blokir
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($blocks->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $blocks->links() }}
                </div>
            @endif
        @endif
    </div>

    {{-- Modal Konfirmasi Buka Blokir (Alpine) --}}
    <div x-show="confirmModalOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-xl border border-slate-200 space-y-4"
             @click.away="if (!isSubmitting) confirmModalOpen = false">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 10.5V6.75a4.5 4.5 0 119 0v3.75M3.75 21.75h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H3.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-extrabold text-slate-900">Buka Blokir Pengguna?</h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        Pengguna <strong x-text="confirmUserName"></strong> akan diizinkan kembali mendaftar ke jadwal dan event komunitas ini.
                    </p>
                </div>
            </div>

            <form :action="confirmActionUrl" method="POST" @submit="isSubmitting = true">
                @csrf
                @method('DELETE')
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button"
                            @click="confirmModalOpen = false"
                            :disabled="isSubmitting"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 min-h-[44px] transition">
                        Batal
                    </button>
                    <button type="submit"
                            :disabled="isSubmitting"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-bold shadow-md min-h-[44px] inline-flex items-center justify-center gap-2 transition disabled:opacity-50">
                        <span x-show="isSubmitting" class="animate-spin inline-block w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full"></span>
                        <span>Ya, Buka Blokir</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

