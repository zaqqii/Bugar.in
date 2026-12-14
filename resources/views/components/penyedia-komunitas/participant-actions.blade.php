@props(['participant'])

@if($participant->user)
    <a href="{{ route('penyedia-komunitas.peserta.profil.show', array_filter([
        'user' => $participant->user_id,
        'return_to' => request()->getRequestUri(),
        'event' => $participant->participatable_type === \App\Models\Event::class ? $participant->participatable_id : null,
        'schedule' => $participant->participatable_type === \App\Models\Schedule::class ? $participant->participatable_id : null,
        'participant' => $participant->id,
    ])) }}"
            class="inline-flex h-8 items-center justify-center rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 whitespace-nowrap transition hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-200">
        Lihat profil
    </a>
@endif
