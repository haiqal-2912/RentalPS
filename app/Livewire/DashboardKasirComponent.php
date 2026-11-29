<?php

namespace App\Livewire;

use App\Livewire\Concerns\ChecksRole;
use App\Models\Playstation;
use App\Models\Transaksi;
use App\Services\AddonService;
use Livewire\Component;

/** Dashboard operasional kasir: antrean booking masuk + monitor unit & peringatan. */
class DashboardKasirComponent extends Component
{
    use ChecksRole;

    public function mount()
    {
        $this->hanyaKasir();
    }

    /** 3725 detik -> "1:02:05" */
    public function hms($detik): string
    {
        $detik = max(0, (int) $detik);
        return intdiv($detik, 3600) . ':' . str_pad(intdiv($detik % 3600, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad($detik % 60, 2, '0', STR_PAD_LEFT);
    }

    public function render()
    {
        $this->hanyaKasir();
        $sekarang = now();

        $data['antrean'] = Transaksi::with('playstation')->where('status', 'proses')->orderBy('waktu_mulai')->get();
        $data['permintaanExtend'] = Transaksi::with('playstation')
            ->where('status', 'main')->where('permintaan_extend_jam', '>', 0)->get();

        $aktif = Transaksi::with('playstation')->aktif()->orderBy('waktu_mulai')->get()->groupBy('playstation_id');
        $data['kartu'] = Playstation::orderBy('Type')->orderBy('no_seri')->get()->map(function ($u) use ($aktif, $sekarang) {
            $list = $aktif->get($u->id, collect());
            $booking = $list->where('status', 'dikonfirmasi')->first();
            return [
                'unit' => $u,
                'main' => $list->firstWhere('status', 'main'),
                'booking' => $booking,
                // booking terkonfirmasi yang jamnya sudah dekat/tiba: tombol Mulai Main muncul
                'siapMulai' => $booking && $booking->waktu_mulai->lte($sekarang->copy()->addMinutes(30)),
            ];
        });
        $data['sekarang'] = $sekarang;
        $data['batasPeringatan'] = (int) config('psone.peringatan_menit', 5) * 60;

        return view('livewire.dashboard-kasir-component', $data);
    }

    public function terima($id)
    {
        $this->hanyaKasir();
        $t = Transaksi::findOrFail($id);
        if ($t->status !== 'proses') {
            return;
        }
        $t->update(['status' => 'dikonfirmasi']);
        session()->flash('success', 'Booking ' . $t->nomor() . ' diterima');
    }

    public function tolak($id)
    {
        $this->hanyaKasir();
        $t = Transaksi::findOrFail($id);
        if ($t->status !== 'proses') {
            return;
        }
        $t->update(['status' => 'batal']);
        AddonService::hapusUntuk($t);
        session()->flash('success', 'Booking ' . $t->nomor() . ' ditolak, slot dikosongkan');
    }

    public function mulai($id)
    {
        $this->hanyaKasir();
        $t = Transaksi::findOrFail($id);
        if ($t->status !== 'dikonfirmasi') {
            return;
        }
        if (Transaksi::where('playstation_id', $t->playstation_id)->where('status', 'main')->exists()) {
            session()->flash('error', 'Unit masih dipakai. Selesaikan sesi sebelumnya dulu.');
            return;
        }
        $t->update(['status' => 'main', 'waktu_mulai_aktual' => now()->toDateTimeString()]);
        session()->flash('success', 'Sesi ' . $t->nomor() . ' dimulai');
    }

    public function terimaExtend($id)
    {
        $this->hanyaKasir();
        $t = Transaksi::findOrFail($id);
        [$ok, $pesan] = $t->perpanjang(max(1, (int) $t->permintaan_extend_jam));
        session()->flash($ok ? 'success' : 'error', $pesan);
    }

    public function tolakExtend($id)
    {
        $this->hanyaKasir();
        Transaksi::findOrFail($id)->update(['permintaan_extend_jam' => 0]);
        session()->flash('success', 'Permintaan perpanjangan ditolak');
    }
}
