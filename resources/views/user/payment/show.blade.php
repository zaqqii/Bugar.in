@extends('layouts.user')

@section('title', 'Pembayaran Event - Bugar.in')

@section('content')
    @php
        $statusPresentation = match ($payment->status) {
            \App\Models\Payment::STATUS_AWAITING_PROOF => ['Menunggu bukti transfer', 'border-amber-200 bg-amber-50 text-amber-800'],
            \App\Models\Payment::STATUS_PROOF_UPLOADED => ['Bukti diunggah · menunggu pemeriksaan penerima', 'border-blue-200 bg-blue-50 text-blue-800'],
            \App\Models\Payment::STATUS_APPROVED => ['Lunas', 'border-emerald-200 bg-emerald-50 text-emerald-800'],
            \App\Models\Payment::STATUS_REJECTED => ['Bukti ditolak', 'border-red-200 bg-red-50 text-red-800'],
            \App\Models\Payment::STATUS_EXPIRED => ['Kedaluwarsa', 'border-slate-200 bg-slate-100 text-slate-700'],
            default => ['Status pembayaran', 'border-slate-200 bg-slate-100 text-slate-700'],
        };
        $remainingAttempts = max(0, $maxAttempts - (int) $payment->proof_attempts);
    @endphp

    <div class="mx-auto w-full max-w-4xl space-y-5 sm:space-y-6">
        <a href="{{ route('user.dashboard', ['section' => 'events']) }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-700 hover:text-blue-800">
            <span aria-hidden="true">&larr;</span> Kembali ke dashboard
        </a>

        @if(session('success'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->has('payment'))
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                {{ $errors->first('payment') }}
            </div>
        @endif

        <section class="rounded-2xl border border-blue-100 bg-white p-5 shadow-sm sm:p-7">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-wide text-blue-600">Transfer manual · pendaftaran event</p>
                    <h1 class="mt-2 break-words text-2xl font-extrabold text-slate-900">{{ $event->title }}</h1>
                    <p class="mt-1 text-sm text-slate-600">{{ $event->community?->name ?? 'Komunitas penyelenggara' }}</p>
                </div>
                <span class="inline-flex w-fit max-w-full rounded-full border px-3 py-2 text-xs font-bold {{ $statusPresentation[1] }}">
                    {{ $statusPresentation[0] }}
                </span>
            </div>

            <div class="mt-6 rounded-2xl bg-blue-50 p-4 sm:p-5">
                <p class="text-sm font-medium text-slate-600">Jumlah yang perlu ditransfer</p>
                <p class="mt-1 text-3xl font-extrabold tracking-tight text-blue-700">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</p>
                @if($payment->status === \App\Models\Payment::STATUS_PROOF_UPLOADED && $reviewDeadlineAt)
                    <p class="mt-2 text-xs text-slate-600">Batas pemeriksaan bukti (SLA 24 jam): <strong>{{ $reviewDeadlineAt->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y, H:i') }} WIB</strong></p>
                @elseif($payment->expires_at)
                    <p class="mt-2 text-xs text-slate-600">Batas pembayaran: <strong>{{ $payment->expires_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y, H:i') }} WIB</strong></p>
                @else
                    <p class="mt-2 text-xs text-slate-600">Ikuti batas pembayaran yang ditampilkan pada event.</p>
                @endif
            </div>

            <div class="mt-5">
                <h2 class="text-base font-bold text-slate-900">Tujuan pembayaran</h2>
                @if($payment->method === \App\Models\Payment::METHOD_QRIS && $qrisUrl)
                    <div class="mt-3 flex flex-col items-center rounded-2xl border border-slate-200 bg-white p-4">
                        <img src="{{ $qrisUrl }}" alt="Kode QRIS tujuan pembayaran event" class="max-h-72 max-w-full rounded-xl object-contain">
                        <p class="mt-3 text-center text-xs text-slate-500">Pindai QRIS ini melalui aplikasi pembayaran Anda.</p>
                    </div>
                @elseif($payment->method === \App\Models\Payment::METHOD_VIRTUAL_ACCOUNT)
                    <div class="mt-3 space-y-3 rounded-2xl border border-slate-200 p-4 sm:p-5">
                        <div>
                            <p class="text-xs text-slate-500">Bank</p>
                            <p class="mt-1 break-words font-bold text-slate-900">{{ $payment->destination_bank ?: 'Transfer bank' }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Nomor rekening / tujuan</p>
                            <div class="mt-1 flex min-w-0 flex-wrap items-center gap-2">
                                <p id="payment-account" class="break-all font-bold text-slate-900">{{ $payment->destination_account }}</p>
                                <button type="button" data-account="{{ $payment->destination_account }}" onclick="navigator.clipboard.writeText(this.dataset.account).then(() => { this.textContent = 'Tersalin'; setTimeout(() => this.textContent = 'Salin', 1600); })" class="shrink-0 rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-50">Salin</button>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Nama pemilik rekening</p>
                            <p class="mt-1 break-words font-bold text-slate-900">{{ $payment->destination_name ?: '—' }}</p>
                        </div>
                    </div>
                @else
                    <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">Informasi tujuan pembayaran belum tersedia. Hubungi penyelenggara sebelum melakukan transfer.</p>
                @endif
                <p class="mt-3 text-xs leading-relaxed text-slate-500">Pembayaran dilakukan dengan transfer manual. Setelah mengirim bukti, status akan menunggu pemeriksaan penerima.</p>
            </div>

            @if($payment->status === \App\Models\Payment::STATUS_REJECTED && $payment->rejection_reason)
                <div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4">
                    <h2 class="text-sm font-bold text-red-800">Alasan bukti ditolak</h2>
                    <p class="mt-1 whitespace-pre-line break-words text-sm text-red-700">{{ $payment->rejection_reason }}</p>
                </div>
            @endif

            @if($payment->proof_path)
                <div class="mt-5">
                    <a href="{{ route('payments.proof', $payment) }}" target="_blank" rel="noopener" class="inline-flex rounded-xl border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">Lihat bukti yang diunggah</a>
                </div>
            @endif
        </section>

        @if($canUpload)
            <section class="rounded-2xl border border-cyan-100 bg-white p-5 shadow-sm sm:p-7">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="text-lg font-extrabold text-slate-900">Kirim bukti transfer</h2>
                        <p class="mt-1 text-sm text-slate-600">Unggah gambar yang jelas setelah transfer selesai.</p>
                    </div>
                    <p class="text-xs font-semibold text-cyan-800">Sisa kesempatan: {{ $remainingAttempts }} dari {{ $maxAttempts }}</p>
                </div>

                <form method="POST" action="{{ route('user.payments.store', $participant) }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                    @csrf
                    <div>
                        <label for="proof" class="mb-1.5 block text-sm font-semibold text-slate-700">Gambar bukti transfer</label>
                        <input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp" required class="block w-full min-w-0 rounded-xl border border-slate-200 bg-white p-2.5 text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-bold file:text-blue-700">
                        <p class="mt-1 text-xs text-slate-500">JPG, PNG, atau WEBP · maksimal 2 MB.</p>
                        @error('proof')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="sender_name" class="mb-1.5 block text-sm font-semibold text-slate-700">Nama pengirim pada bukti</label>
                        <input id="sender_name" name="sender_name" type="text" maxlength="255" value="{{ old('sender_name', $payment->sender_name) }}" required class="w-full min-w-0 rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        @error('sender_name')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="transferred_at" class="mb-1.5 block text-sm font-semibold text-slate-700">Waktu transfer</label>
                        <input id="transferred_at" name="transferred_at" type="datetime-local" value="{{ old('transferred_at', $payment->transferred_at?->format('Y-m-d\\TH:i')) }}" required class="w-full min-w-0 rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        @error('transferred_at')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="inline-flex w-full items-center justify-center rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-blue-700 sm:w-auto">Kirim bukti untuk diperiksa</button>
                </form>
            </section>
        @elseif($statusNotice)
            <div class="rounded-2xl border {{ $payment->status === \App\Models\Payment::STATUS_PROOF_UPLOADED && !$reviewSlaExpired ? 'border-blue-200 bg-blue-50 text-blue-800' : 'border-slate-200 bg-slate-100 text-slate-700' }} p-4 text-sm leading-relaxed">{{ $statusNotice }}</div>
        @elseif($payment->status === \App\Models\Payment::STATUS_PROOF_UPLOADED)
            <div class="rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm leading-relaxed text-blue-800">Bukti sudah diterima dan sedang menunggu pemeriksaan penerima. Anda tidak perlu mengunggah ulang selama pemeriksaan berlangsung.</div>
        @elseif($payment->status === \App\Models\Payment::STATUS_EXPIRED)
            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4 text-sm leading-relaxed text-slate-700">Waktu pembayaran habis, slot sudah dilepas.</div>
        @endif

        <p class="px-1 text-xs leading-relaxed text-slate-500">Pembatalan pendaftaran tidak otomatis mengembalikan dana. Jika Anda sudah transfer, hubungi penyelenggara untuk tindak lanjut.</p>
    </div>
@endsection
