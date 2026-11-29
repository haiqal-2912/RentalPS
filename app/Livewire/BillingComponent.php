<?php

namespace App\Livewire;

use App\Livewire\Concerns\ChecksRole;
use App\Models\Transaksi;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** Kasir Billing & Kalkulator Open-Time. */
class BillingComponent extends Component
{
    use ChecksRole;

    public $transaksiId;
    public $metode = 'Tunai';

    public function mount(Transaksi $transaksi)
    {
        $this->hanyaKasir();
        if ($transaksi->status === 'selesai') {
            return $this->redirect(route('transaksi.nota', $transaksi->id));
        }
        if ($transaksi->status !== 'main') {
            session()->flash('error', 'Billing hanya untuk sesi yang sedang main.');
            return $this->redirect(route('transaksi'));
        }
        $this->transaksiId = $transaksi->id;
    }

    public function render()
    {
        $this->hanyaKasir();
        $t = Transaksi::with('playstation')->findOrFail($this->transaksiId);
        $data['t'] = $t;
        $data['tagihan'] = $t->hitungTagihan(now());
        return view('livewire.billing-component', $data);
    }

    public function selesaikan()
    {
        $this->hanyaKasir();
        $this->validate([
            'metode' => 'required|in:Tunai,Transfer,E-wallet,QRIS',
        ], [
            'metode.required' => 'Metode Bayar Tidak Boleh Kosong!',
        ]);

        try {
            DB::transaction(function () {
                $t = Transaksi::with('playstation')->whereKey($this->transaksiId)->lockForUpdate()->firstOrFail();
                if ($t->status !== 'main') {
                    throw new \RuntimeException('Sesi sudah tidak berjalan.');
                }
                $sekarang = now();
                $tg = $t->hitungTagihan($sekarang); // dihitung ulang tepat saat dibayar

                $t->update([
                    'status' => 'selesai',
                    'waktu_selesai' => $sekarang->toDateTimeString(), // slot langsung kosong
                    'waktu_selesai_aktual' => $sekarang->toDateTimeString(),
                    'Total_harga' => $tg['sewa'] + $tg['overtime'],
                    'total_addon' => $tg['addon'],
                    'Metode_pembayaran' => $this->metode,
                ]);
                $t->pesananMenu()->update([
                    'metode_pembayaran' => $this->metode === 'QRIS' ? 'E-wallet' : $this->metode,
                    'status' => 'selesai',
                ]);
            });
        } catch (\RuntimeException $e) {
            session()->flash('error', $e->getMessage());
            return $this->redirect(route('transaksi'));
        }

        return $this->redirect(route('transaksi.nota', $this->transaksiId));
    }
}
