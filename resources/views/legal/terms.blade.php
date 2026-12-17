@extends('layouts.app')

@section('title', 'Ketentuan Layanan — Bugar.in')
@section('description', 'Ketentuan Layanan dan Pakta Integritas Olahraga Bugar.in untuk Anggota dan Penyelenggara Komunitas.')

@section('content')
<section class="relative overflow-hidden bg-gradient-to-b from-blue-50/80 via-white to-slate-50 py-10 sm:py-16">
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">

        {{-- Header --}}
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
                Ketentuan Layanan &amp; Pakta Integritas
            </h1>
            <p class="mt-3 text-sm sm:text-base leading-relaxed text-slate-600">
                Dengan mendaftar, mengakses, atau menggunakan layanan Bugar.in sebagai Anggota (Member) maupun Penyelenggara Komunitas (Host), Anda menyatakan telah membaca, memahami, dan menyetujui seluruh ketentuan di bawah ini.
            </p>

            <div class="mt-5 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-3 pt-4 border-t border-slate-100">
                <a href="{{ route('legal.privacy') }}" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-2.5 text-xs font-bold text-blue-700 hover:bg-blue-100 transition">
                    Baca Kebijakan Privasi &rarr;
                </a>
                <a href="{{ route('landing') }}" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                    Kembali ke Beranda
                </a>
            </div>
        </div>

        {{-- Main Content --}}
        <div class="space-y-4 sm:space-y-5 break-words">
            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">1. Ruang Lingkup Platform</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Bugar.in adalah platform komunitas dan event olahraga yang mempertemukan pengguna (Anggota) dengan penyelenggara komunitas olahraga (Host) untuk mengikuti jadwal latihan rutin, fun match, turnamen, serta fitur gamifikasi seperti Poin Gerak, Level, Streak Mingguan, dan Kalkulator BMI.
                </p>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">2. Pendaftaran &amp; Keamanan Akun</h2>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li>Pengguna wajib memberikan informasi yang akurat, jujur, dan terkini (termasuk nama, alamat email aktif, dan nomor WhatsApp yang valid).</li>
                    <li>Setiap pengguna bertanggung jawab menjaga kerahasiaan kata sandi dan seluruh aktivitas yang terjadi di bawah akunnya.</li>
                    <li>Dilarang membuat akun palsu, menyamar sebagai pihak lain, atau menyalahgunakan fitur pendaftaran maupun pelaporan.</li>
                </ul>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">3. Aturan Keikutsertaan Jadwal, Event, &amp; Pembayaran</h2>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li><strong>Kapasitas &amp; Tenggat Pendaftaran:</strong> Pendaftaran jadwal atau event mengikuti kuota slot yang tersedia serta batas waktu pendaftaran yang ditetapkan penyelenggara.</li>
                    <li><strong>Event Berbayar:</strong> Peserta wajib mengunggah bukti transfer yang sah sebelum batas waktu pembayaran berakhir. Penyelenggara meninjau bukti pembayaran dalam batas waktu pemeriksaan yang berlaku (maksimal 24 jam sejak bukti diunggah).</li>
                    <li><strong>Pembatalan &amp; Kehadiran:</strong> Peserta diharapkan hadir tepat waktu sesuai jadwal. Ketidakhadiran berulang (<em>no-show</em>) tanpa pembatalan dapat memicu pembatasan sementara pendaftaran jadwal sesuai aturan platform, dan peserta <em>no-show</em> tidak memperoleh Poin Gerak maupun progres streak dari sesi terkait.</li>
                </ul>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">4. Pakta Integritas Penyelenggara Komunitas (Host)</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Setiap Penyelenggara Komunitas yang membuka portal host di Bugar.in wajib mematuhi Pakta Integritas berikut:
                </p>
                <ul class="mt-3 list-disc pl-5 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li>Komunitas beroperasi secara nyata dan menyajikan informasi jadwal, lokasi/venue, kuota, serta biaya pendaftaran secara transparan dan jujur.</li>
                    <li>Penyelenggara wajib melakukan verifikasi komunitas (melalui jalur 15 pengikut atau verifikasi berbayar yang disetujui Admin) sebelum menyelenggarakan event berbayar atau fitur check-in QR streak.</li>
                    <li>Host wajib menjaga keselamatan peserta, menjunjung sportivitas olahraga, serta melakukan absensi QR atau manual secara objektif tanpa manipulasi poin atau status kehadiran.</li>
                    <li>Penyelenggara tidak diperkenankan menyalahgunakan fitur blokir peserta atau data kontak yang tersedia di luar kepentingan koordinasi kegiatan olahraga.</li>
                </ul>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">5. Pelaporan, Moderasi, &amp; Penangguhan Akun</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Bugar.in menyediakan mekanisme pelaporan komunitas maupun peserta untuk menjaga ekosistem yang aman dan sportif. Administrator berhak meninjau laporan, menghapus konten yang melanggar, membatasi akses, hingga menangguhkan akun secara sementara atau permanen apabila ditemukan pelanggaran terhadap Ketentuan Layanan ini. Akun yang ditangguhkan akan langsung kehilangan akses pada permintaan berikutnya.
                </p>
            </article>

            <article class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-7 shadow-xs">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">6. Batasan Tanggung Jawab &amp; Perubahan Ketentuan</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Kegiatan olahraga memiliki risiko fisik alami. Bugar.in berperan sebagai platform penghubung antara Anggota dan Komunitas, sehingga peserta diharapkan memastikan kondisi kesehatannya masing-masing sebelum mengikuti sesi olahraga. Bugar.in dapat memperbarui Ketentuan Layanan ini dari waktu ke waktu dan akan menampilkan tanggal pembaruan terbaru pada halaman ini.
                </p>
            </article>
        </div>

    </div>
</section>
@endsection
