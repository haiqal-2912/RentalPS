<?php

namespace App\Livewire;

use App\Models\Playstation;
use App\Models\Transaksi;
use Livewire\Component;

/** Cek Status Extend per unit (dibuka dari QR/link di unit). Status bisa dilihat tanpa login. */
class ExtendComponent extends Component
{
    public $playstationId;

    public function mount(Playstation $playstation)
    {
        $this->playstationId = $playstation->id;
    }

    public function hms($detik): string
    {
        $detik = max(0, (int) $detik);
        return intdiv($detik, 3600) . ':' . str_pad(intdiv($detik % 3600, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad($detik % 60, 2, '0', STR_PAD_LEFT);
    }

    public function render()
    {
        $ps = Playstation::findOrFail($this->playstationId);
        $main = Transaksi::where('playstation_id', $ps->id)->where('status', 'main')->first();

        $status = 'standby';     // standby | open_time | habis | tidak_bisa | bisa
        $akhir = null;
        $berikut = null;         // transaksi yang menghalangi
        $alasan = null;
        $bolehAjukan = false;
        $sudahMengajukan = false;

        if ($main) {
            if ($main->paket === 'open_time') {
                $status = 'open_time';
            } else {
                $akhir = $main->waktu_selesai->copy();
                $nextEnd = $akhir->copy()->addHour();
                $tutup = $main->waktu_mulai->copy()->startOfDay()->addHours((int) config('psone.jam_tutup', 22));

                if ($akhir->lt(now())) {
                    $status = 'habis';
                } elseif ($nextEnd->gt($tutup)) {
                    $status = 'tidak_bisa';
                    $alasan = 'Perpanjangan melewati jam tutup (' . sprintf('%02d:00', (int) config('psone.jam_tutup', 22)) . ').';
                } else {
                    $berikut = Transaksi::bentrok($ps->id, $akhir, $nextEnd, $main->id)->orderBy('waktu_mulai')->first();
                    $status = $berikut ? 'tidak_bisa' : 'bisa';
                }
                $sudahMengajukan = (int) $main->permintaan_extend_jam > 0;

                $user = auth()->user();
                $bolehAjukan = $status === 'bisa' && $user && (
                    $user->role === 'kasir' || (int) $main->user_id === (int) $user->id
                );
            }
        }

        return view('livewire.extend-component', [
            'ps' => $ps,
            'main' => $main,
            'status' => $status,
            'akhir' => $akhir,
            'berikut' => $berikut,
            'alasan' => $alasan,
            'bolehAjukan' => $bolehAjukan,
            'sudahMengajukan' => $sudahMengajukan,
        ]);
    }

    public function ajukan()
    {
        $user = auth()->user();
        if (!$user) {
            return $this->redirect(route('login'));
        }

        $main = Transaksi::where('playstation_id', $this->playstationId)->where('status', 'main')->first();
        if (!$main) {
            session()->flash('error', 'Tidak ada sesi yang sedang berjalan di unit ini.');
            return;
        }

        if ($user->role === 'kasir') {
            // Kasir langsung memperpanjang (dicek ulang terhadap booking lain)
            [$ok, $pesan] = $main->perpanjang(1);
            session()->flash($ok ? 'success' : 'error', $pesan);
            return;
        }

        // Pelanggan hanya boleh mengajukan untuk sesinya sendiri; kasir yang menyetujui
        if ((int) $main->user_id !== (int) $user->id) {
            session()->flash('error', 'Perpanjangan hanya bisa diajukan oleh pemesan unit ini. Silakan hubungi kasir.');
            return;
        }
        if ((int) $main->permintaan_extend_jam > 0) {
            return;
        }
        $main->update(['permintaan_extend_jam' => 1]);
        session()->flash('success', 'Permintaan perpanjangan terkirim. Menunggu persetujuan kasir.');
    }
}
