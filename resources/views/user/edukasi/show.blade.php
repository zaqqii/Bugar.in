@extends('layouts.user')

@section('title', $content->title . ' — Edukasi')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
    <div>
        <a href="{{ route('user.dashboard', ['section' => 'edukasi']) }}"
           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-xs sm:text-sm font-semibold text-blue-600 hover:border-blue-300 hover:bg-blue-50/50 transition shadow-2xs">
            <span>&larr; Kembali ke Menu Edukasi</span>
        </a>
    </div>

    <article class="bg-white rounded-3xl border border-slate-200/90 overflow-hidden shadow-xs">
        {{-- Header & Judul --}}
        <header class="p-6 sm:p-8 border-b border-slate-200/80 bg-gradient-to-br from-white via-[#F0F7FF]/60 to-cyan-50/40 space-y-4">
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                <span class="px-3 py-1 rounded-full bg-blue-50 border border-blue-100 text-blue-700 font-bold uppercase tracking-wider text-[11px]">
                    {{ $content->type ?? 'Edukasi' }}
                </span>
                @if($content->published_at)
                    <span>&bull; Diterbitkan {{ $content->published_at->translatedFormat('d F Y') }}</span>
                @endif
            </div>

            <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 leading-tight tracking-tight">
                {{ $content->title }}
            </h1>

            @if($content->excerpt)
                <p class="p-4 rounded-xl bg-white/90 border-l-4 border-blue-600 text-sm text-slate-600 leading-relaxed shadow-2xs">
                    {{ $content->excerpt }}
                </p>
            @endif
        </header>

        {{-- Gambar Cover (jika ada) --}}
        @if($content->cover_image)
            <div class="px-6 sm:px-8 pt-6 pb-2 border-b border-slate-100 bg-slate-50/50">
                <div class="rounded-2xl overflow-hidden border border-slate-200 bg-white flex justify-center">
                    <img src="{{ \Illuminate\Support\Facades\Storage::url($content->cover_image) }}"
                         alt="{{ $content->title }}"
                         class="w-full max-h-[420px] object-contain">
                </div>
            </div>
        @endif

        {{-- Isi Artikel --}}
        <div class="p-6 sm:p-8 text-sm sm:text-base text-slate-700 leading-relaxed whitespace-pre-line">
            {{ $content->body }}
        </div>
    </article>
</div>
@endsection