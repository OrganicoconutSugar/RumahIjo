<?php

return [
    'qris_image' => '/payments/qris-rumahijo.jpeg',
    'qris_merchant' => '99FOODS',
    /*
     * Payload teks QRIS statis (hasil pindai QR, diawali 000201). Jika diisi, halaman
     * pembayaran menampilkan QR dengan nominal tagihan tertanam; jika kosong, gambar statis dipakai.
     */
    'qris_payload' => env('QRIS_STATIC_PAYLOAD'),
    'simulation_enabled' => env('PAYMENT_SIMULATION_ENABLED', true),

    /*
     * Jadwal pengingat otomatis berdasarkan selisih hari ke tanggal jatuh tempo:
     * - reminder_days_before: jumlah hari sebelum tenggat (0 = hari H jatuh tempo).
     * - overdue_reminder_days: jumlah hari setelah melewati tenggat.
     */
    'reminder_days_before' => [5, 3, 1, 0],
    'overdue_reminder_days' => [1, 3, 7],
];
