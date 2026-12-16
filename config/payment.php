<?php

return [
    'payment_window_hours' => 24,
    'max_proof_attempts' => 3,

    // Default rekening tujuan verifikasi admin (2 Bank VA + 1 QRIS).
    // Dapat diperbarui dari halaman Pengaturan Pembayaran Admin.
    'admin_accounts' => [
        'bca' => [
            'key' => 'bca',
            'bank' => 'BCA',
            'account' => '88010293847561',
            'name' => 'Bugar.in Official',
            'qris_image' => null,
        ],
        'mandiri' => [
            'key' => 'mandiri',
            'bank' => 'Mandiri',
            'account' => '89020384756192',
            'name' => 'Bugar.in Official',
            'qris_image' => null,
        ],
        'qris' => [
            'key' => 'qris',
            'bank' => 'QRIS',
            'account' => '00090011223344',
            'name' => 'Bugar.in Official',
            'qris_image' => null,
        ],
    ],
];
