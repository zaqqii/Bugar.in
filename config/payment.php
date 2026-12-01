<?php

return [
    'payment_window_hours' => 24,
    'max_proof_attempts' => 3,

    // Nilai rekening final diisi Rifat sebelum fitur pembayaran dipakai.
    'admin_accounts' => [
        'bca' => [
            'key' => 'bca',
            'bank' => 'BCA',
            'account' => 'ISI_NOMOR_VA_1',
            'name' => 'ISI_NAMA_REKENING_1',
            'qris_image' => null,
        ],
        'mandiri' => [
            'key' => 'mandiri',
            'bank' => 'Mandiri',
            'account' => 'ISI_NOMOR_VA_2',
            'name' => 'ISI_NAMA_REKENING_2',
            'qris_image' => null,
        ],
        'bni' => [
            'key' => 'bni',
            'bank' => 'BNI',
            'account' => 'ISI_NOMOR_VA_3',
            'name' => 'ISI_NAMA_REKENING_3',
            'qris_image' => null,
        ],
        'bri' => [
            'key' => 'bri',
            'bank' => 'BRI',
            'account' => 'ISI_NOMOR_VA_4',
            'name' => 'ISI_NAMA_REKENING_4',
            'qris_image' => null,
        ],
    ],
];
