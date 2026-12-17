@extends('layouts.app')

@section('title', 'Kebijakan Privasi — Bugar.in')
@section('description', 'Kebijakan Privasi Bugar.in mengenai pengumpulan, penggunaan, penyimpanan, dan perlindungan data pribadi pengguna dan penyelenggara komunitas olahraga.')

@section('content')
<section class="relative overflow-hidden bg-gradient-to-b from-blue-50/80 via-white to-slate-50 py-10 sm:py-16">
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">

        {{-- Breadcrumb & Header --}}
        <div class="mb-8 rounded-3xl border border-blue-100 bg-white p-6 sm:p-8 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <span class="inline-flex items-center gap-2 rounded-full bg-blue-50 border border-blue-200/80 px-3 py-1 text-xs font-bold uppercase tracking-wider text-blue-700">
                    Dokumen Legal Bugar.in
                </span>
                <span class="text-xs font-semibold text-slate-500">
                    Pembaruan terakhir: 17 Desember 2026
                </span>
            </div>

            <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight text-slate-900">
                Kebijakan Privasi
            </h1>
            <p class="mt-3 text-sm sm:text-base leading-relaxed text-slate-600">
                Bugar.in berkomitmen melindungi privasi dan data pribadi seluruh Anggota (Member) serta Penyelenggara Komunitas (Host) yang menggunakan platform Bugar.in. Dokumen ini menjelaskan bagaimana kami mengumpulkan, menggunakan, menyimpan, dan menjaga keamanan informasi Anda.
            </p>

            <div class="mt-5 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-3 pt-4 border-t border-slate-100">
                <a href="{{ route('legal.terms') }}" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-2.5 text-xs font-bold text-blue-700 hover:bg-blue-100 transition">
                    Baca Ketentuan Layanan &rarr;
                </a>
                <a href="{{ route('landing') }}" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                    Kembali ke Beranda
                </a>
            </div>
        </div>

        {{-- Main Content --}}
        <div class="space-y-4 sm:space-y-5 break-words">
            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">1. Informasi yang Kami Kumpulkan</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Saat Anda mendaftar dan menggunakan layanan Bugar.in, kami dapat mengumpulkan informasi berikut:
                </p>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li><strong>Data Identitas &amp; Kontak:</strong> Nama lengkap, username, alamat email, nomor telepon/WhatsApp (9–13 digit), jenis kelamin, tanggal lahir, serta foto profil (termasuk yang diperoleh melalui Google OAuth apabila Anda memilih masuk dengan Google).</li>
                    <li><strong>Data Profil Komunitas (untuk Penyelenggara/Host):</strong> Nama komunitas, cabang olahraga, kota/wilayah basecamp, venue rutin, logo, cover komunitas, kontak resmi, serta rekening/QRIS tujuan pembayaran yang Anda atur.</li>
                    <li><strong>Data Aktivitas &amp; Kebugaran:</strong> Preferensi cabang olahraga, level kebugaran, riwayat kalkulator BMI, keikutsertaan jadwal rutin dan event, data presensi (check-in QR maupun absensi manual), perolehan Poin Gerak, serta progres streak mingguan.</li>
                    <li><strong>Data Transaksi &amp; Moderasi:</strong> Bukti transfer pembayaran event berbayar atau verifikasi komunitas, nama pengirim, waktu transfer, serta isi laporan dan bukti lampiran apabila terjadi pelaporan pelanggaran.</li>
                </ul>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">2. Tujuan Penggunaan Data</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Informasi yang dikumpulkan digunakan secara terbatas dan proporsional untuk:
                </p>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li>Membuat, memverifikasi, dan mengamankan akun Anggota maupun Penyelenggara Komunitas.</li>
                    <li>Memproses pendaftaran jadwal olahraga dan event, mengelola kapasitas slot, serta mengirimkan pengingat aktivitas mendekati waktu pelaksanaan.</li>
                    <li>Memverifikasi bukti pembayaran event berbayar atau pengajuan verifikasi komunitas oleh pihak yang berwenang.</li>
                    <li>Menghitung Poin Gerak, level pengguna, streak mingguan, serta menampilkan peringkat leaderboard yang relevan.</li>
                    <li>Menjaga ketertiban platform melalui moderasi laporan, pencegahan penyalahgunaan, serta penegakan sanksi atau penangguhan akun bila diperlukan.</li>
                </ul>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">3. Pembatasan Akses &amp; Privasi Antar Pengguna</h2>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li><strong>Perlindungan Kontak &amp; Identitas:</strong> Bugar.in tidak menjual, menyewakan, atau memperdagangkan data pribadi Anda kepada pihak ketiga. Alamat email akun tidak diubah secara sembarangan dan tidak dibagikan ke pihak yang tidak berkepentingan.</li>
                    <li><strong>Privasi Laporan:</strong> Identitas pelapor dan file bukti laporan hanya dapat diakses oleh Administrator platform dan pelapor terkait, serta tidak ditampilkan kepada penyedia komunitas yang dilaporkan.</li>
                    <li><strong>Bukti Pembayaran:</strong> File bukti transfer hanya dapat dilihat oleh peserta yang mengunggah, penyelenggara komunitas terkait (untuk event komunitasnya), dan Administrator (untuk verifikasi platform).</li>
                </ul>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">4. Penyimpanan, Keamanan, &amp; Layanan Pihak Ketiga</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Kami menerapkan langkah keamanan teknis untuk melindungi data Anda, termasuk enkripsi kata sandi (hashing), autentikasi sesi yang terlindungi, serta validasi akses berbasis peran (Member, Penyelenggara Komunitas, dan Admin). Apabila akun ditangguhkan, sesi aktif akun tersebut segera dihentikan.
                </p>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Untuk mendukung operasional, Bugar.in dapat bekerja sama dengan penyedia infrastruktur terpercaya seperti layanan autentikasi Google OAuth, layanan pengiriman email transaksional (seperti tautan atur ulang kata sandi), dan penyimpanan media berbasis cloud.
                </p>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">5. Cookie &amp; Sesi Browser</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Bugar.in menggunakan cookie sesi esensial dan token keamanan (CSRF) untuk menjaga status login Anda, melindungi formulir dari penyalahgunaan, serta menyimpan preferensi antarmuka selama Anda mengakses situs.
                </p>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">6. Hak Pengguna &amp; Perubahan Kebijakan</h2>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li>Anda berhak memperbarui data profil, nomor telepon, foto profil, dan preferensi olahraga melalui halaman Edit Profil akun Anda.</li>
                    <li>Email akun utama terikat pada kredensial masuk demi keamanan dan integritas riwayat aktivitas.</li>
                    <li>Kami dapat memperbarui Kebijakan Privasi ini sewaktu-waktu sesuai perkembangan fitur dan regulasi. Perubahan berlaku sejak tanggal pembaruan yang tercantum di bagian atas halaman ini.</li>
                </ul>
            </article>
        </div>

    </div>
</section>
@endsection
