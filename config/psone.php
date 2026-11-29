<?php

return [
    // Nama usaha (navbar, nota, pesan WhatsApp)
    'nama_usaha' => env('PSONE_NAMA', 'Ronda Game House'),

    // Nomor WhatsApp kasir, format internasional tanpa + (contoh: 6281234567890)
    'wa_kasir' => env('PSONE_WA_KASIR'),

    // Jam operasional (jam bulat, 0-24). Booking tidak boleh melewati jam tutup.
    'jam_buka' => (int) env('PSONE_JAM_BUKA', 10),
    'jam_tutup' => (int) env('PSONE_JAM_TUTUP', 22),

    // Durasi main maksimal untuk paket Reguler (jam)
    'maks_durasi_jam' => (int) env('PSONE_MAKS_DURASI', 8),

    // Paket Hemat: sekian jam dengan diskon sekian persen (dibulatkan ke ribuan)
    'paket_hemat_jam' => (int) env('PSONE_PAKET_JAM', 3),
    'paket_hemat_diskon' => (int) env('PSONE_PAKET_DISKON', 15),

    // Billing: kelebihan waktu sampai sekian menit tidak ditagih (toleransi pembulatan)
    'toleransi_menit' => (int) env('PSONE_TOLERANSI_MENIT', 10),

    // Peringatan "layar biru": dimulai saat sisa waktu tinggal sekian menit
    'peringatan_menit' => (int) env('PSONE_PERINGATAN_MENIT', 5),
];
