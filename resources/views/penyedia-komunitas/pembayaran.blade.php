@extends('layouts.penyedia-komunitas')

@section('title', 'Pemeriksaan Pembayaran - Penyedia Komunitas')

@section('content')
    <div class="mx-auto max-w-6xl space-y-6 pb-12">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <p class="text-xs font-bold uppercase tracking-wide text-primary-600">Transfer manual event</p>
            <h1 class="mt-2 text-2xl font-extrabold text-slate-900 sm:text-3xl">Pemeriksaan bukti pembayaran</h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">Periksa bukti transfer peserta sebelum menyetujui atau menolak pembayaran. Status yang diunggah peserta tetap menunggu pemeriksaan penerima.</p>
        </header>

        @if(session('success'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                <p class="font-bold">Periksa kembali tindakan pembayaran.</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <nav aria-label="Filter status pembayaran" class="flex flex-wrap gap-2">
            @foreach([
                'proof_uploaded' => 'Menunggu pemeriksaan',
                'awaiting_proof' => 'Menunggu bukti',
                'rejected' => 'Ditolak',
                'all' => 'Semua pembayaran aktif',
            ] as $filter => $label)
                <a href="{{ route('penyedia-komunitas.pembayaran.index', ['status' => $filter]) }}"
                   @if($selectedStatus === $filter) aria-current="page" @endif
                   class="rounded-full border px-4 py-2 text-xs font-bold transition {{ $selectedStatus === $filter ? 'border-primary-600 bg-primary-600 text-white shadow-sm shadow-primary-500/20' : 'border-slate-200 bg-white text-slate-600 hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700' }}">
                    {{ $label }}
                </a>
            @endforeach
        </nav>

        @if($payments->isEmpty())
            <section class="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-50 text-primary-600" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                    </svg>
                </div>
                <h2 class="mt-4 text-base font-bold text-slate-800">Belum ada pembayaran pada filter ini</h2>
                <p class="mt-1 text-sm text-slate-500">Bukti yang dikirim peserta akan muncul di sini untuk diperiksa.</p>
            </section>
        @else
            <div class="space-y-4">
                @foreach($payments as $payment)
                    @php
                        $participant = $payment->participant;
                        $event = $participant?->participatable;
                        $proofStatus = match ($payment->status) {
                            \App\Models\Payment::STATUS_AWAITING_PROOF => ['Menunggu bukti', 'border-amber-200 bg-amber-50 text-amber-800'],
                            \App\Models\Payment::STATUS_PROOF_UPLOADED => ['Bukti diunggah', 'border-blue-200 bg-blue-50 text-blue-800'],
                            \App\Models\Payment::STATUS_REJECTED => ['Ditolak', 'border-red-200 bg-red-50 text-red-800'],
                            \App\Models\Payment::STATUS_APPROVED => ['Lunas', 'border-emerald-200 bg-emerald-50 text-emerald-800'],
                            \App\Models\Payment::STATUS_EXPIRED => ['Kedaluwarsa', 'border-slate-200 bg-slate-100 text-slate-700'],
                            default => ['Status pembayaran', 'border-slate-200 bg-slate-100 text-slate-700'],
                        };
                        $qrisUrl = $payment->destination_qris
                            ? (\Illuminate\Support\Str::startsWith($payment->destination_qris, ['http://', 'https://'])
                                ? $payment->destination_qris
                                : url('/media/' . ltrim($payment->destination_qris, '/')))
                            : null;
                    @endphp

                    <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-start sm:justify-between sm:p-5">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="break-words text-base font-extrabold text-slate-900">{{ $event?->title ?? 'Event' }}</h2>
                                    <span class="rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $proofStatus[1] }}">{{ $proofStatus[0] }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">{{ $payment->community?->name ?? 'Komunitas' }}</p>
                                <p class="mt-2 text-sm font-semibold text-slate-800">{{ $participant?->user?->name ?? 'Peserta' }}</p>
                            </div>
                            <div class="shrink-0 rounded-xl border border-primary-100 bg-primary-50 px-4 py-3 sm:text-right">
                                <p class="text-[11px] font-semibold text-primary-700">Nominal yang diharapkan</p>
                                <p class="mt-1 text-lg font-extrabold text-slate-900">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</p>
                            </div>
                        </div>

                        <div class="grid min-w-0 gap-5 p-4 sm:p-5 md:grid-cols-2">
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Bukti transfer</h3>
                                @if($payment->proof_path)
                                    <a href="{{ route('payments.proof', $payment) }}" target="_blank" rel="noopener" class="mt-2 block w-fit max-w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                                        <img src="{{ route('payments.proof', $payment) }}" alt="Bukti transfer dari {{ $participant?->user?->name ?? 'peserta' }}" class="max-h-80 max-w-full object-contain">
                                    </a>
                                @else
                                    <div class="mt-2 flex min-h-36 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-center text-sm text-slate-500">Peserta belum mengunggah bukti.</div>
                                @endif
                                <p class="mt-2 break-words text-xs text-slate-500">Nama pengirim: <strong class="text-slate-700">{{ $payment->sender_name ?: 'Belum diisi' }}</strong></p>
                                <p class="mt-1 text-xs text-slate-500">Waktu transfer: <strong class="text-slate-700">{{ $payment->transferred_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') ?? '—' }} WIB</strong></p>
                            </div>

                            <div class="min-w-0 rounded-xl border border-slate-200 p-4">
                                <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Tujuan pada transaksi</h3>
                                <p class="mt-3 text-xs text-slate-500">Metode</p>
                                <p class="mt-1 font-bold text-slate-900">{{ $payment->method === \App\Models\Payment::METHOD_QRIS ? 'QRIS' : 'Transfer bank manual' }}</p>
                                @if($payment->method === \App\Models\Payment::METHOD_VIRTUAL_ACCOUNT)
                                    <p class="mt-3 text-xs text-slate-500">Bank</p>
                                    <p class="mt-1 break-words font-semibold text-slate-800">{{ $payment->destination_bank ?: '—' }}</p>
                                    <p class="mt-3 text-xs text-slate-500">Nomor rekening / tujuan</p>
                                    <p class="mt-1 break-all font-semibold text-slate-800">{{ $payment->destination_account ?: '—' }}</p>
                                    <p class="mt-3 text-xs text-slate-500">Nama pemilik rekening</p>
                                    <p class="mt-1 break-words font-semibold text-slate-800">{{ $payment->destination_name ?: '—' }}</p>
                                @elseif($qrisUrl)
                                    <p class="mt-3 text-xs text-slate-500">QRIS tujuan</p>
                                    <img src="{{ $qrisUrl }}" alt="QRIS tujuan pembayaran event" class="mt-2 max-h-40 max-w-full rounded-lg border border-slate-200 object-contain">
                                @endif
                                @if($payment->expires_at)
                                    <p class="mt-3 text-xs text-slate-500">Batas bayar: <strong class="text-slate-700">{{ $payment->expires_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB</strong></p>
                                @endif
                            </div>
                        </div>

                        @if($payment->status === \App\Models\Payment::STATUS_REJECTED && $payment->rejection_reason)
                            <div class="mx-4 mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800 sm:mx-5">Alasan penolakan sebelumnya: {{ $payment->rejection_reason }}</div>
                        @endif

                        @if($payment->status === \App\Models\Payment::STATUS_PROOF_UPLOADED && $participant?->status === 'waiting_payment')
                            <div class="flex flex-col gap-3 border-t border-slate-100 bg-slate-50/70 p-4 sm:flex-row sm:items-end sm:justify-between sm:p-5">
                                <form method="POST" action="{{ route('penyedia-komunitas.pembayaran.approve', $payment) }}" onsubmit="return confirm('Setujui pembayaran ini dan konfirmasi pendaftaran peserta?')">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-700 sm:w-auto">Setujui pembayaran</button>
                                </form>
                                <form method="POST" action="{{ route('penyedia-komunitas.pembayaran.reject', $payment) }}" onsubmit="return confirm('Tolak bukti transfer ini? Peserta dapat melihat alasan penolakan.')" class="w-full max-w-xl space-y-2">
                                    @csrf
                                    <label for="reason-{{ $payment->id }}" class="block text-xs font-bold text-slate-700">Alasan penolakan (minimal 10 karakter)</label>
                                    <div class="flex flex-col gap-2 sm:flex-row">
                                        <input id="reason-{{ $payment->id }}" name="reason" type="text" minlength="10" maxlength="1000" required value="{{ old('reason') }}" placeholder="Contoh: Nominal pada bukti belum sesuai" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-primary-400 focus:outline-none focus:ring-2 focus:ring-primary-100">
                                        <button type="submit" class="min-h-11 shrink-0 rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-100">Tolak bukti</button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            @if($payments->hasPages())
                <div class="rounded-2xl border border-slate-200 bg-white p-4">{{ $payments->links() }}</div>
            @endif
        @endif
    </div>
@endsection
