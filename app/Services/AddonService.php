<?php

namespace App\Services;

use App\Models\DetailPesananMenu;
use App\Models\Menu;
use App\Models\PesananMenu;
use App\Models\Transaksi;
use Illuminate\Support\Facades\DB;

/**
 * Add-ons (makanan/minuman) yang dipesan bersama booking main.
 * Disimpan sebagai pesanan_menu yang terhubung ke transaksi (transaksi_id), sehingga
 * kasir tetap melihat & mengantarnya lewat halaman "Pesanan Menu".
 */
class AddonService
{
    /**
     * Buat pesanan add-on untuk sebuah transaksi. Harus dipanggil di dalam DB::transaction().
     *
     * @param array<int,int> $keranjang [menu_id => jumlah]
     * @return int total harga add-on
     * @throws \RuntimeException bila stok/ketersediaan tidak cukup
     */
    public static function buat(Transaksi $transaksi, array $keranjang): int
    {
        $keranjang = array_filter(array_map('intval', $keranjang), fn($j) => $j > 0);
        if (empty($keranjang)) {
            return 0;
        }

        $menu = Menu::whereIn('id', array_keys($keranjang))->lockForUpdate()->get()->keyBy('id');

        $total = 0;
        $baris = [];
        foreach ($keranjang as $id => $jumlah) {
            $m = $menu->get($id);
            if (!$m || !$m->status) {
                throw new \RuntimeException('Menu "' . ($m->nama ?? '#' . $id) . '" sudah tidak tersedia.');
            }
            if ($m->stok < $jumlah) {
                throw new \RuntimeException("Stok {$m->nama} tidak cukup (tersisa {$m->stok}).");
            }
            $subtotal = $m->harga * $jumlah;
            $total += $subtotal;
            $baris[] = [$m, $jumlah, $subtotal];
        }

        $pesanan = PesananMenu::create([
            'user_id' => $transaksi->user_id,
            'transaksi_id' => $transaksi->id,
            'tanggal_pesan' => now()->toDateString(),
            'metode_pembayaran' => 'Tunai', // diperbarui saat billing
            'status' => 'proses',
            'total_harga' => $total,
        ]);

        foreach ($baris as [$m, $jumlah, $subtotal]) {
            DetailPesananMenu::create([
                'pesanan_menu_id' => $pesanan->id,
                'menu_id' => $m->id,
                'jumlah' => $jumlah,
                'harga_satuan' => $m->harga,
                'subtotal' => $subtotal,
            ]);
            $m->decrement('stok', $jumlah);
        }

        return $total;
    }

    /**
     * Batalkan add-on milik transaksi: stok dikembalikan (jika belum selesai) lalu pesanan dihapus.
     */
    public static function hapusUntuk(Transaksi $transaksi): void
    {
        DB::transaction(function () use ($transaksi) {
            $pesananList = PesananMenu::with('detail')->where('transaksi_id', $transaksi->id)->lockForUpdate()->get();
            foreach ($pesananList as $pesanan) {
                if ($pesanan->status !== 'selesai') {
                    foreach ($pesanan->detail as $d) {
                        DB::table('menu')->where('id', $d->menu_id)->increment('stok', $d->jumlah);
                    }
                }
                $pesanan->delete();
            }
            $transaksi->update(['total_addon' => 0]);
        });
    }
}
