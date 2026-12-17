<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Ditangguhkan — Bugar.in</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="min-h-screen bg-[#F0F7FF] text-[#0F172A] flex items-center justify-center p-4 sm:p-6">
    <div class="w-full max-w-lg bg-white rounded-2xl border border-[#E2E8F0] shadow-sm p-5 sm:p-8">
        <div class="w-12 h-12 rounded-xl bg-red-50 border border-red-100 flex items-center justify-center mb-5">
            <svg class="w-6 h-6 text-[#EF4444]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-7.5 13A2 2 0 004.52 20h14.96a2 2 0 001.73-3l-7.5-13a2 2 0 00-3.42 0z" />
            </svg>
        </div>

        <h1 class="text-2xl font-extrabold text-[#0F172A] mb-2">Akun Ditangguhkan</h1>
        <p class="text-sm text-[#64748B] leading-relaxed mb-3">
            Akun Anda saat ini sedang ditangguhkan sehingga tidak dapat mengakses layanan Bugar.in.
        </p>
        <p class="text-sm text-[#64748B] leading-relaxed mb-6">
            Akun Anda ditangguhkan karena diduga tidak sesuai dengan Syarat dan Ketentuan Layanan Bugar.in.
        </p>

        @if (session('suspended_reason'))
            <div class="rounded-xl bg-red-50 border border-red-200 p-4 mb-6">
                <p class="text-xs font-bold uppercase tracking-wider text-[#EF4444] mb-1">Alasan Penangguhan</p>
                <p class="text-sm text-[#0F172A] leading-relaxed break-words">{{ session('suspended_reason') }}</p>
            </div>
        @else
            <div class="rounded-xl bg-[#F8FAFF] border border-[#E2E8F0] p-4 mb-6">
                <p class="text-sm text-[#64748B] leading-relaxed">
                    Untuk informasi lebih lanjut atau pengajuan pemulihan akun, silakan hubungi tim administrator Bugar.in.
                </p>
            </div>
        @endif

        <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-3">
            <a href="{{ route('landing') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#2563EB] text-white text-sm font-semibold hover:brightness-105 transition">
                Kembali ke Beranda
            </a>
            <a href="{{ route('auth.selection') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl border border-[#E2E8F0] text-[#0F172A] text-sm font-semibold hover:bg-[#F8FAFF] transition">
                Halaman Masuk
            </a>
        </div>

        <div class="mt-6 pt-5 border-t border-[#E2E8F0] text-xs text-[#64748B]">
            Ajukan pertanyaan ke admin:
            <a href="mailto:bugarin.notifikasi@gmail.com" class="font-semibold text-[#2563EB] hover:underline break-all">
                bugarin.notifikasi@gmail.com
            </a>
        </div>
    </div>
</body>
</html>
