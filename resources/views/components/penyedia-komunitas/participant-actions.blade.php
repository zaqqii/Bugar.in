@props(['participant'])

@if($participant->user)
    <div class="flex flex-wrap items-center justify-end gap-1.5">
        <a href="{{ route('penyedia-komunitas.peserta.profil.show', ['user' => $participant->user_id]) }}"
                class="inline-flex min-h-9 items-center justify-center rounded-xl border border-rose-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-rose-700 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-300">
            Lihat profil
        </a>
        <button type="button"
                data-user-id="{{ $participant->user_id }}"
                data-user-name="{{ $participant->user->name }}"
                data-report-url="{{ route('penyedia-komunitas.laporan.peserta.store', ['user' => $participant->user_id]) }}"
                @click="if (confirm('Laporan akan ditinjau admin. Identitas pelapor tidak ditampilkan kepada peserta yang dilaporkan. Lanjutkan?')) $dispatch('provider-participant-report', { id: $el.dataset.userId, name: $el.dataset.userName, url: $el.dataset.reportUrl })"
                class="inline-flex min-h-9 items-center justify-center rounded-xl bg-rose-600 px-2.5 py-1.5 text-[11px] font-bold text-white transition hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-300">
            Laporkan
        </button>
    </div>
@endif
