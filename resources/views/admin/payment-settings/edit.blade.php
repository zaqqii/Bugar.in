@extends('layouts.admin')

@section('title', 'Pengaturan Pembayaran Verifikasi — Console Ops')

@section('content')
<div class="min-h-screen bg-[#0B1120] text-slate-100 p-6 lg:p-8 space-y-6 font-sans">

    {{-- Header --}}
    <div class="rounded-2xl bg-gradient-to-r from-[#111827] via-[#131C31] to-[#0F172A] border border-slate-800/90 p-6 lg:p-7 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 shadow-xl">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-slate-800/80 border border-slate-700/70 text-xs font-medium text-emerald-400 mb-3">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                Pembayaran Verifikasi Komunitas
            </div>
            <h1 class="text-2xl lg:text-3xl font-bold tracking-tight text-white">
                Pengaturan Rekening &amp; QRIS Admin
            </h1>
            <p class="text-sm text-slate-400 mt-1 max-w-2xl">
                Atur tepat <strong class="text-slate-200">2 Bank (Virtual Account / Rekening)</strong> dan <strong class="text-slate-200">1 QRIS</strong> tujuan pembayaran verifikasi berbayar (Rp 99.000) dari Penyedia Komunitas.
            </p>
        </div>

        <a href="{{ route('admin.verifications.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold text-slate-200 transition shrink-0">
            <span>Tinjau Antrean Verifikasi</span>
            <span aria-hidden="true">&rarr;</span>
        </a>
    </div>

    {{-- Alerts --}}
    @if(session('success'))
        <div class="flex items-center gap-3 px-4 py-3.5 rounded-xl bg-emerald-950/60 border border-emerald-500/30 text-emerald-300 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="px-4 py-3.5 rounded-xl bg-rose-950/60 border border-rose-500/30 text-rose-300 text-sm space-y-1">
            <div class="font-bold">Periksa kembali input berikut:</div>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.payment-settings.update') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- 2 BANK VIRTUAL ACCOUNT --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Bank 1 --}}
            <div class="rounded-2xl bg-[#111827] border border-slate-800 p-6 space-y-4 shadow-lg">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-blue-400">Bank 1</span>
                        <h2 class="text-base font-bold text-white">Virtual Account / Rekening Utama</h2>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-blue-500/15 border border-blue-500/30 text-[11px] font-bold text-blue-300">Aktif</span>
                </div>

                <div class="space-y-3">
                    <div>
                        <label for="bank_1_name" class="block text-xs font-semibold text-slate-300 mb-1">Nama Bank</label>
                        <input id="bank_1_name" name="bank_1_name" type="text" required maxlength="50"
                               value="{{ old('bank_1_name', $bank1['bank'] ?? 'BCA') }}"
                               placeholder="Contoh: BCA"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm text-white focus:border-blue-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="bank_1_account" class="block text-xs font-semibold text-slate-300 mb-1">Nomor Virtual Account / Rekening (Angka)</label>
                        <input id="bank_1_account" name="bank_1_account" type="text" inputmode="numeric" pattern="[0-9]+" required
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="{{ old('bank_1_account', $bank1['account'] ?? '88010293847561') }}"
                               placeholder="Contoh: 88010293847561"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm font-mono text-white focus:border-blue-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="bank_1_holder" class="block text-xs font-semibold text-slate-300 mb-1">Nama Pemilik Rekening</label>
                        <input id="bank_1_holder" name="bank_1_holder" type="text" required maxlength="100"
                               value="{{ old('bank_1_holder', $bank1['name'] ?? 'Bugar.in Official') }}"
                               placeholder="Contoh: Bugar.in Official"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm text-white focus:border-blue-500 focus:outline-none">
                    </div>
                </div>
            </div>

            {{-- Bank 2 --}}
            <div class="rounded-2xl bg-[#111827] border border-slate-800 p-6 space-y-4 shadow-lg">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-cyan-400">Bank 2</span>
                        <h2 class="text-base font-bold text-white">Virtual Account / Rekening Kedua</h2>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-cyan-500/15 border border-cyan-500/30 text-[11px] font-bold text-cyan-300">Aktif</span>
                </div>

                <div class="space-y-3">
                    <div>
                        <label for="bank_2_name" class="block text-xs font-semibold text-slate-300 mb-1">Nama Bank</label>
                        <input id="bank_2_name" name="bank_2_name" type="text" required maxlength="50"
                               value="{{ old('bank_2_name', $bank2['bank'] ?? 'Mandiri') }}"
                               placeholder="Contoh: Mandiri"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm text-white focus:border-cyan-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="bank_2_account" class="block text-xs font-semibold text-slate-300 mb-1">Nomor Virtual Account / Rekening (Angka)</label>
                        <input id="bank_2_account" name="bank_2_account" type="text" inputmode="numeric" pattern="[0-9]+" required
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="{{ old('bank_2_account', $bank2['account'] ?? '89020384756192') }}"
                               placeholder="Contoh: 89020384756192"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm font-mono text-white focus:border-cyan-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="bank_2_holder" class="block text-xs font-semibold text-slate-300 mb-1">Nama Pemilik Rekening</label>
                        <input id="bank_2_holder" name="bank_2_holder" type="text" required maxlength="100"
                               value="{{ old('bank_2_holder', $bank2['name'] ?? 'Bugar.in Official') }}"
                               placeholder="Contoh: Bugar.in Official"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm text-white focus:border-cyan-500 focus:outline-none">
                    </div>
                </div>
            </div>
        </div>

        {{-- 1 QRIS --}}
        <div class="rounded-2xl bg-[#111827] border border-slate-800 p-6 shadow-lg space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 pb-3">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">QRIS (1 Kode)</span>
                    <h2 class="text-base font-bold text-white">Gambar QRIS Pembayaran Verifikasi</h2>
                </div>
                @if(!empty($qris['qris_image']))
                    <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-[11px] font-bold text-emerald-300">Gambar QRIS Terpasang</span>
                @else
                    <span class="px-2.5 py-1 rounded-full bg-amber-500/15 border border-amber-500/30 text-[11px] font-bold text-amber-300">Unggah Gambar QRIS agar Opsi QRIS Aktif</span>
                @endif
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 space-y-4">
                    <div>
                        <label for="qris_holder" class="block text-xs font-semibold text-slate-300 mb-1">Nama Merchant QRIS</label>
                        <input id="qris_holder" name="qris_holder" type="text" required maxlength="100"
                               value="{{ old('qris_holder', $qris['name'] ?? 'Bugar.in Official') }}"
                               placeholder="Contoh: Bugar.in Official"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="qris_merchant_id" class="block text-xs font-semibold text-slate-300 mb-1">NMID / ID Merchant QRIS (Angka)</label>
                        <input id="qris_merchant_id" name="qris_merchant_id" type="text" inputmode="numeric" pattern="[0-9]*"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="{{ old('qris_merchant_id', $qris['account'] ?? '00090011223344') }}"
                               placeholder="Contoh: 00090011223344"
                               class="w-full rounded-xl bg-slate-900 border border-slate-700 px-3.5 py-2.5 text-sm font-mono text-white focus:border-emerald-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="qris_image" class="block text-xs font-semibold text-slate-300 mb-1">Unggah Gambar QRIS (JPG, PNG, WEBP; maks. 2 MB)</label>
                        <input id="qris_image" name="qris_image" type="file" accept="image/jpeg,image/png,image/webp"
                               class="block w-full rounded-xl bg-slate-900 border border-slate-700 p-2.5 text-xs text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-600 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-white hover:file:bg-emerald-700">
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="rounded-2xl bg-slate-950/70 border border-slate-800 p-4 text-center space-y-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Pratinjau QRIS Saat Ini</span>
                        @if(!empty($qris['qris_image']))
                            <img src="{{ asset($qris['qris_image']) }}" alt="QRIS Admin Bugar.in" class="mx-auto max-h-52 w-auto rounded-xl border border-slate-700 bg-white p-2">
                        @else
                            <div class="py-10 text-xs text-slate-500">Belum ada gambar QRIS yang diunggah.</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <button type="submit"
                    class="px-6 py-3 rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 hover:from-blue-700 hover:to-cyan-600 text-white text-sm font-bold shadow-lg shadow-blue-500/20 transition cursor-pointer">
                Simpan Pengaturan Pembayaran
            </button>
        </div>
    </form>

</div>
@endsection
