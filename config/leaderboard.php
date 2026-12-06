<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Leaderboard per Cabang Olahraga (RF-09)
    |--------------------------------------------------------------------------
    | Peringkat dihitung berdasarkan jumlah kehadiran terverifikasi
    | (attendances yang participant-nya berstatus 'attended').
    */

    // Periode bergulir dalam hari berdasarkan attendances.check_in_at.
    // Nilai null berarti menghitung seluruh waktu tanpa batas tanggal mulai.
    'period_days' => 30,

    // Jumlah maksimal pengguna yang ditampilkan pada papan peringkat per cabang.
    'top_limit' => 10,

    // Jumlah maksimal cabang olahraga yang ditampilkan, diurutkan dari total kehadiran terbanyak.
    'max_categories' => 6,

    // Bila true, hanya menghitung kehadiran pada komunitas dengan verification_status = 'verified'.
    'require_verified' => false,

    // Pemetaan label tampilan untuk kategori tertentu tanpa mengubah key di database.
    'category_labels' => [
        'martial' => 'Bela Diri',
        'other' => 'Olahraga Lainnya',
    ],
];
