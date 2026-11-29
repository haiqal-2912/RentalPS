<?php

namespace App\Livewire;

use App\Models\Menu;
use App\Models\Playstation;
use App\Models\Transaksi;
use App\Services\AddonService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class TransaksiComponent extends Component
{
    use WithPagination, WithoutUrlPagination;
    public $addPage, $lihatPage = false;
    public $langkah = 1;                       // 1 = pilih waktu, 2 = paket, add-ons & identitas
    public $playstation_id;
    public $tanggal_Pemesanan;
    public $jam_mulai = '', $durasi_jam = '';
    public $paket = 'reguler';                 // reguler | paket_3_jam | open_time
    public $nama, $no_telp;
    public $keranjang = [];                    // add-ons: [menu_id => jumlah]
    public $infoSlot;                          // null | 'tersedia' | 'bentrok' | 'melewati'
    public $dataTransaksi = array();
    public $bookingTerakhir;                   // id transaksi yang baru dibuat

    public function mount()
    {
        // Link dari Live Slot Board: /transaksi?unit=ID langsung membuka form unit tersebut
        $id = (int) request()->query('unit');
        if ($id && Playstation::whereKey($id)->exists()) {
            $this->siapkanForm($id);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Helper                                                            */
    /* ------------------------------------------------------------------ */

    protected function jamBuka(): int  { return (int) config('psone.jam_buka', 10); }
    protected function jamTutup(): int { return (int) config('psone.jam_tutup', 22); }
    protected function jamHemat(): int { return (int) config('psone.paket_hemat_jam', 3); }

    /** Jam mulai yang bisa dipilih pada tanggal tertentu (jam yang sudah lewat tidak ikut). */
    protected function daftarJam($tanggal): array
    {
        $buka = $this->jamBuka();
        $tutup = $this->jamTutup();
        if ($tutup <= $buka) {
            return [];
        }
        $jam = range($buka, $tutup - 1);
        if ($tanggal === now()->toDateString()) {
            $jam = array_values(array_filter($jam, fn($j) => $j >= now()->hour));
        }
        return $jam;
    }

    protected function durasiEfektif(): int
    {
        return match ($this->paket) {
            'paket_3_jam' => $this->jamHemat(),
            'open_time' => 0,
            default => (int) $this->durasi_jam,
        };
    }

    /** @return array{0: Carbon, 1: Carbon}|null  [mulai, selesai]. Open Time: selesai = jam tutup. */
    protected function rentangWaktu(): ?array
    {
        if (!$this->tanggal_Pemesanan || $this->jam_mulai === '' || $this->jam_mulai === null) {
            return null;
        }
        try {
            $mulai = Carbon::createFromFormat('Y-m-d', $this->tanggal_Pemesanan)->setTime((int) $this->jam_mulai, 0, 0);
        } catch (\Throwable) {
            return null;
        }
        if ($this->paket === 'open_time') {
            return [$mulai, $mulai->copy()->startOfDay()->addHours($this->jamTutup())];
        }
        $durasi = $this->durasiEfektif();
        if ($durasi < 1) {
            return null;
        }
        return [$mulai, $mulai->copy()->addHours($durasi)];
    }

    protected function siapkanForm($id): void
    {
        $ps = Playstation::findOrFail($id);
        $this->reset(['nama', 'no_telp', 'jam_mulai', 'durasi_jam', 'infoSlot', 'keranjang']);
        $this->resetValidation();
        $this->bookingTerakhir = null;
        $this->langkah = 1;
        $this->paket = 'reguler';
        $this->playstation_id = $ps->id;
        // Kalau jam operasional hari ini sudah habis, langsung arahkan ke besok
        $this->tanggal_Pemesanan = $this->daftarJam(now()->toDateString())
            ? now()->toDateString()
            : now()->addDay()->toDateString();
        // Pelanggan: isi otomatis dari akun. Kasir (pelanggan walk-in): isi manual.
        if (auth()->user()->role === 'pelanggan') {
            $this->nama = auth()->user()->name;
            $this->no_telp = auth()->user()->no_telp;
        }
        $this->addPage = true;
    }

    /* ------------------------------------------------------------------ */
    /*  Render                                                            */
    /* ------------------------------------------------------------------ */

    public function render()
    {
        $data['playstation'] = Playstation::paginate(5);

        // Penanda unit yang sedang dipakai SAAT INI (unit tetap bisa dibooking untuk jam lain)
        $sekarang = now();
        $data['terisiSekarang'] = $data['playstation']->getCollection()->pluck('id')
            ->filter(fn($id) => Transaksi::bentrok($id, $sekarang, $sekarang->copy()->addMinute())->exists())
            ->all();

        // Pastikan hanya booking milik user yang sedang login yang ditampilkan
        $data['booking'] = $this->bookingTerakhir
            ? Transaksi::with('playstation')->where('id', $this->bookingTerakhir)->where('user_id', auth()->id())->first()
            : null;

        // Data form
        $tutup = $this->jamTutup();
        $maks = (int) config('psone.maks_durasi_jam', 8);
        if ($this->jam_mulai !== '' && $this->jam_mulai !== null) {
            $maks = min($maks, $tutup - (int) $this->jam_mulai);
        }
        $unit = $this->playstation_id ? Playstation::find($this->playstation_id) : null;
        $tarif = (int) optional($unit)->harga_sewa;

        $data['jamOpsi'] = $this->daftarJam($this->tanggal_Pemesanan);
        $data['durasiOpsi'] = $maks >= 1 ? range(1, $maks) : [];
        $data['unitDipilih'] = $unit;
        $data['tarif'] = $tarif;
        $data['hematBisa'] = $this->jam_mulai !== '' && $this->jam_mulai !== null
            && ((int) $this->jam_mulai + $this->jamHemat() <= $tutup);
        $data['hargaHemat'] = Transaksi::hargaSewa('paket_3_jam', $this->jamHemat(), $tarif);
        $data['subSewa'] = Transaksi::hargaSewa($this->paket, $this->durasiEfektif(), $tarif);

        if ($this->addPage && $this->langkah === 2) {
            $data['menuAddon'] = Menu::tersedia()->orderBy('kategori')->orderBy('nama')->get();
            $data['itemKeranjang'] = Menu::whereIn('id', array_keys($this->keranjang))->get()->map(function ($m) {
                $m->jumlah_pesan = (int) ($this->keranjang[$m->id] ?? 0);
                $m->subtotal = $m->harga * $m->jumlah_pesan;
                return $m;
            });
        } else {
            $data['menuAddon'] = collect();
            $data['itemKeranjang'] = collect();
        }
        $data['subAddon'] = (int) $data['itemKeranjang']->sum('subtotal');

        return view('livewire.transaksi-component', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  Form                                                              */
    /* ------------------------------------------------------------------ */

    public function create($id)
    {
        $this->siapkanForm($id);
        $this->dispatch('scroll-ke', id: 'form-booking');
    }

    public function batal()
    {
        $this->reset(['addPage', 'langkah', 'keranjang', 'infoSlot']);
        $this->resetValidation();
    }

    /** Dipanggil Livewire setiap tanggal/jam/durasi diubah. */
    public function updated($name)
    {
        if (!in_array($name, ['tanggal_Pemesanan', 'jam_mulai', 'durasi_jam'])) {
            return;
        }
        // Jam yang sudah lewat tidak boleh dipilih untuk hari ini
        if ($name === 'tanggal_Pemesanan' && $this->tanggal_Pemesanan === now()->toDateString()
            && $this->jam_mulai !== '' && (int) $this->jam_mulai < now()->hour) {
            $this->jam_mulai = '';
        }
        // Durasi tidak boleh melewati jam tutup
        if ($this->jam_mulai !== '' && $this->durasi_jam !== '' && (int) $this->jam_mulai + (int) $this->durasi_jam > $this->jamTutup()) {
            $this->durasi_jam = '';
        }
        $this->hitung();
    }

    public function pilihPaket($paket)
    {
        if (!array_key_exists($paket, Transaksi::PAKET)) {
            return;
        }
        $this->paket = $paket;
        if ($paket !== 'reguler') {
            $this->durasi_jam = '';
        }
        $this->hitung();
    }

    /** Cek ketersediaan slot untuk paket & jam yang dipilih (hanya penanda di form). */
    public function hitung()
    {
        $this->infoSlot = null;
        $rentang = $this->rentangWaktu();
        if (!$rentang || !$this->playstation_id) {
            return;
        }
        [$mulai, $selesai] = $rentang;
        if ($selesai->gt($mulai->copy()->startOfDay()->addHours($this->jamTutup()))) {
            $this->infoSlot = 'melewati';
            return;
        }
        $this->infoSlot = Transaksi::bentrok($this->playstation_id, $mulai, $selesai)->exists() ? 'bentrok' : 'tersedia';
    }

    public function lanjut()
    {
        $buka = $this->jamBuka();
        $tutup = $this->jamTutup();
        $this->validate([
            'tanggal_Pemesanan' => 'required|date_format:Y-m-d|after_or_equal:today',
            'jam_mulai' => 'required|integer|between:' . $buka . ',' . ($tutup - 1),
        ], [
            'tanggal_Pemesanan.required' => 'Tanggal Tidak Boleh Kosong!',
            'tanggal_Pemesanan.after_or_equal' => 'Tanggal tidak boleh sebelum hari ini!',
            'jam_mulai.required' => 'Jam Mulai Tidak Boleh Kosong!',
            'jam_mulai.between' => 'Jam mulai harus di antara jam operasional!',
        ]);

        $mulai = Carbon::createFromFormat('Y-m-d', $this->tanggal_Pemesanan)->setTime((int) $this->jam_mulai, 0, 0);
        if ($mulai->lt(now()->startOfHour())) {
            $this->addError('jam_mulai', 'Jam mulai sudah lewat!');
            return;
        }
        if (Transaksi::bentrok($this->playstation_id, $mulai, $mulai->copy()->addHour())->exists()) {
            $this->addError('jam_mulai', 'Jam tersebut sudah dibooking. Cek Jadwal Unit untuk jam yang masih kosong.');
            return;
        }
        if ($this->paket === 'reguler' && $this->durasi_jam === '') {
            $this->durasi_jam = 1;
        }
        $this->hitung();
        $this->langkah = 2;
        $this->dispatch('scroll-ke', id: 'form-booking');
    }

    public function kembali()
    {
        $this->langkah = 1;
    }

    /* ------------------------------------------------------------------ */
    /*  Add-ons                                                           */
    /* ------------------------------------------------------------------ */

    public function tambahAddon($id)
    {
        $menu = Menu::tersedia()->find($id);
        if (!$menu) {
            unset($this->keranjang[$id]);
            session()->flash('error', 'Menu sudah tidak tersedia.');
            return;
        }
        $sekarang = (int) ($this->keranjang[$id] ?? 0);
        if ($sekarang + 1 > $menu->stok) {
            session()->flash('error', "Stok {$menu->nama} hanya tersisa {$menu->stok}.");
            return;
        }
        $this->keranjang[$id] = $sekarang + 1;
    }

    public function kurangAddon($id)
    {
        if (!isset($this->keranjang[$id])) {
            return;
        }
        $this->keranjang[$id]--;
        if ($this->keranjang[$id] <= 0) {
            unset($this->keranjang[$id]);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Simpan booking                                                    */
    /* ------------------------------------------------------------------ */

    public function store()
    {
        $buka = $this->jamBuka();
        $tutup = $this->jamTutup();
        $maks = (int) config('psone.maks_durasi_jam', 8);

        $this->validate([
            'nama' => 'required|max:100',
            'no_telp' => 'required|max:20',
            'paket' => 'required|in:reguler,paket_3_jam,open_time',
            'tanggal_Pemesanan' => 'required|date_format:Y-m-d|after_or_equal:today',
            'jam_mulai' => 'required|integer|between:' . $buka . ',' . ($tutup - 1),
            'durasi_jam' => $this->paket === 'reguler' ? 'required|integer|min:1|max:' . $maks : 'nullable',
        ], [
            'nama.required' => 'Nama Lengkap Tidak Boleh Kosong!',
            'no_telp.required' => 'Nomor WhatsApp Tidak Boleh Kosong!',
            'tanggal_Pemesanan.required' => 'Tanggal Tidak Boleh Kosong!',
            'tanggal_Pemesanan.after_or_equal' => 'Tanggal tidak boleh sebelum hari ini!',
            'jam_mulai.required' => 'Jam Mulai Tidak Boleh Kosong!',
            'jam_mulai.between' => 'Jam mulai harus di antara jam operasional!',
            'durasi_jam.required' => 'Durasi Main Tidak Boleh Kosong!',
            'durasi_jam.min' => 'Durasi main minimal 1 jam!',
            'durasi_jam.max' => 'Durasi main maksimal ' . $maks . ' jam!',
        ]);

        [$mulai, $selesai] = $this->rentangWaktu();

        if ($mulai->lt(now()->startOfHour())) {
            $this->addError('jam_mulai', 'Jam mulai sudah lewat!');
            return;
        }
        if ($selesai->gt($mulai->copy()->startOfDay()->addHours($tutup))) {
            $this->addError('durasi_jam', 'Waktu main melewati jam tutup (' . sprintf('%02d:00', $tutup) . ')!');
            return;
        }

        $ps = Playstation::findOrFail($this->playstation_id);
        $durasi = $this->durasiEfektif();
        $sewa = Transaksi::hargaSewa($this->paket, $durasi, (int) $ps->harga_sewa); // harga dari DB, bukan dari browser

        try {
            $transaksi = DB::transaction(function () use ($ps, $mulai, $selesai, $durasi, $sewa) {
                // Kunci baris unit supaya dua pemesan tidak bisa mengambil jam yang sama
                Playstation::whereKey($ps->id)->lockForUpdate()->first();

                if (Transaksi::bentrok($ps->id, $mulai, $selesai)->exists()) {
                    throw new \RuntimeException('Jam tersebut sudah dibooking. Cek Jadwal Unit untuk jam yang masih kosong.');
                }

                $t = Transaksi::create([
                    'user_id' => auth()->user()->id,
                    'playstation_id' => $ps->id,
                    'paket' => $this->paket,
                    'nama' => $this->nama,
                    'no_telp' => $this->no_telp,
                    'tanggal_Pemesanan' => $mulai->toDateString(),
                    'waktu_mulai' => $mulai->toDateTimeString(),
                    'waktu_selesai' => $selesai->toDateTimeString(),
                    'durasi_jam' => $this->paket === 'open_time' ? null : $durasi,
                    'Total_harga' => $sewa,
                    'total_addon' => 0,
                    'Metode_pembayaran' => null, // dipilih saat billing
                    'status' => 'proses',
                ]);

                $addon = AddonService::buat($t, $this->keranjang);
                if ($addon > 0) {
                    $t->update(['total_addon' => $addon]);
                }
                return $t;
            });
        } catch (\RuntimeException $e) {
            session()->flash('error', $e->getMessage());
            return;
        }

        $transaksi->load('playstation');
        $urlWa = auth()->user()->role === 'pelanggan' ? $transaksi->waKasirUrl() : null;

        $this->dispatch('lihat-transaksi');
        $this->reset();
        $this->bookingTerakhir = $transaksi->id;
        session()->flash('success', 'Booking berhasil dibuat dan menunggu konfirmasi kasir.');
        if ($urlWa) {
            $this->dispatch('buka-wa', url: $urlWa); // coba buka WhatsApp otomatis; tombol manual tetap tersedia
        }
    }
    public function lihat()
    {
        $this->dataTransaksi['transaksi'] = Transaksi::paginate(10);
        $this->lihatPage = true;
    }
}
