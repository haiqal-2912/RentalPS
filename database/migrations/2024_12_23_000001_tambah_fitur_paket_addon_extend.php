<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Detail unit untuk kartu Live Slot Board
        Schema::table('playstation', function (Blueprint $table) {
            $table->string('fasilitas')->nullable();            // contoh: "Ruang AC, TV 50 Inch"
            $table->string('daftar_game', 500)->nullable();     // contoh: "FC26, eFootball, Tekken 8"
        });

        Schema::table('transaksi', function (Blueprint $table) {
            $table->enum('paket', ['reguler', 'paket_3_jam', 'open_time'])->default('reguler')->after('playstation_id');
            $table->unsignedInteger('total_addon')->default(0)->after('Total_harga');
            $table->dateTime('waktu_mulai_aktual')->nullable()->after('waktu_selesai');   // saat kasir menekan Mulai Main
            $table->dateTime('waktu_selesai_aktual')->nullable()->after('waktu_mulai_aktual'); // saat billing diselesaikan
            $table->unsignedTinyInteger('permintaan_extend_jam')->default(0);             // permintaan perpanjangan dari pelanggan
        });

        // Pembayaran ditentukan saat billing, dan ada QRIS
        DB::statement("ALTER TABLE transaksi MODIFY Metode_pembayaran ENUM('Tunai','Transfer','E-wallet','QRIS') NULL");

        // Add-ons (makanan/minuman) yang dipesan bersama booking
        Schema::table('pesanan_menu', function (Blueprint $table) {
            $table->foreignId('transaksi_id')->nullable()->after('user_id')->constrained('transaksi')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pesanan_menu', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transaksi_id');
        });

        DB::table('transaksi')->where('Metode_pembayaran', 'QRIS')->update(['Metode_pembayaran' => 'E-wallet']);
        DB::statement("ALTER TABLE transaksi MODIFY Metode_pembayaran ENUM('Tunai','Transfer','E-wallet') NULL");

        Schema::table('transaksi', function (Blueprint $table) {
            $table->dropColumn(['paket', 'total_addon', 'waktu_mulai_aktual', 'waktu_selesai_aktual', 'permintaan_extend_jam']);
        });

        Schema::table('playstation', function (Blueprint $table) {
            $table->dropColumn(['fasilitas', 'daftar_game']);
        });
    }
};
