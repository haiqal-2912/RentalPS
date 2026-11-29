<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Transaksi extends Model
{
    use HasFactory;
    protected $table = "transaksi";
    protected $guarded = ['id'];
    protected $casts = [
        'waktu_mulai' => 'datetime',
        'waktu_selesai' => 'datetime',
        'waktu_mulai_aktual' => 'datetime',
        'waktu_selesai_aktual' => 'datetime',
    ];

    /** Status yang sedang "memegang" slot waktu sebuah unit. */
    public const STATUS_AKTIF = ['proses', 'dikonfirmasi', 'main'];

    public const PAKET = [
        'reguler' => 'Reguler (Per Jam)',
        'paket_3_jam' => 'Paket Hemat',
        'open_time' => 'Bebas Waktu (Open Time)',
    ];

    public function playstation()
    {
        return $this->belongsTo(Playstation::class);
    }
    public function users()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function pesananMenu()
    {
        return $this->hasMany(PesananMenu::class, 'transaksi_id');
    }

    /* ------------------------------------------------------------------ */
    /*  Slot / bentrok                                                    */
    /* ------------------------------------------------------------------ */

    public function scopeAktif($query)
    {
        return $query->whereIn('status', self::STATUS_AKTIF);
    }

    /**
     * Transaksi aktif (semua unit) yang waktunya beririsan dengan [mulai, selesai).
     * Sesi "main" yang melewati jam selesai tetap dianggap memakai unit sampai kasir menyelesaikannya.
     */
    public function scopeTumpang($query, Carbon $mulai, Carbon $selesai, $kecualiId = null)
    {
        $akhirEfektif = "CASE WHEN status = 'main'
            THEN GREATEST(waktu_selesai, CAST(? AS DATETIME))
            ELSE waktu_selesai END";

        return $query->aktif()
            ->where('waktu_mulai', '<', $selesai->toDateTimeString())
            ->whereRaw("($akhirEfektif) > ?", [now()->toDateTimeString(), $mulai->toDateTimeString()])
            ->when($kecualiId, fn($q) => $q->where('id', '!=', $kecualiId));
    }

    /** Sama seperti tumpang(), tetapi untuk satu unit. */
    public function scopeBentrok($query, $playstationId, Carbon $mulai, Carbon $selesai, $kecualiId = null)
    {
        return $query->where('playstation_id', $playstationId)->tumpang($mulai, $selesai, $kecualiId);
    }

    /* ------------------------------------------------------------------ */
    /*  Label & harga                                                     */
    /* ------------------------------------------------------------------ */

    public function nomor(): string
    {
        return 'PS-' . str_pad($this->id, 6, '0', STR_PAD_LEFT);
    }

    /** Contoh: "PS5-01" */
    public function labelUnit(): string
    {
        return $this->playstation ? $this->playstation->Type . '-' . $this->playstation->no_seri : '-';
    }

    public function labelPaket(): string
    {
        return self::PAKET[$this->paket] ?? ucfirst((string) $this->paket);
    }

    /** Ringkas untuk antrean: "3 Jam" / "Paket 3 Jam" / "Open Time" */
    public function ringkasPaket(): string
    {
        return match ($this->paket) {
            'paket_3_jam' => 'Paket ' . config('psone.paket_hemat_jam', 3) . ' Jam',
            'open_time' => 'Open Time',
            default => (int) $this->durasi_jam . ' Jam',
        };
    }

    /** Contoh: "14:00 - 16:00" (Open Time: "14:00 - selesai") */
    public function rentangJam(): string
    {
        if (!$this->waktu_mulai) {
            return '-';
        }
        if ($this->paket === 'open_time' && $this->status !== 'selesai') {
            return $this->waktu_mulai->format('H:i') . ' - selesai';
        }
        return $this->waktu_mulai->format('H:i') . ' - ' . ($this->waktu_selesai ? $this->waktu_selesai->format('H:i') : '?');
    }

    /** Harga sewa untuk paket tertentu. Open Time dihitung saat billing, jadi 0 di sini. */
    public static function hargaSewa(string $paket, int $durasi, int $tarifPerJam): int
    {
        if ($paket === 'paket_3_jam') {
            $dasar = (int) config('psone.paket_hemat_jam', 3) * $tarifPerJam;
            $diskon = (int) config('psone.paket_hemat_diskon', 15);
            return (int) round($dasar * (100 - $diskon) / 100, -3); // dibulatkan ke ribuan
        }
        if ($paket === 'reguler') {
            return $durasi * $tarifPerJam;
        }
        return 0;
    }

    /** 127 menit -> "2 Jam 7 Menit" */
    public static function formatDurasi(int $menit): string
    {
        return intdiv($menit, 60) . ' Jam ' . ($menit % 60) . ' Menit';
    }

    /** 127 menit -> "2j 7m" */
    public static function formatDurasiSingkat(int $menit): string
    {
        return intdiv($menit, 60) . 'j ' . ($menit % 60) . 'm';
    }

    /* ------------------------------------------------------------------ */
    /*  Add-ons & billing                                                 */
    /* ------------------------------------------------------------------ */

    /** Baris add-on (makanan/minuman) milik transaksi ini. */
    public function addonItems()
    {
        $ids = $this->pesananMenu()->pluck('id');
        return DetailPesananMenu::with('menu')->whereIn('pesanan_menu_id', $ids)->get();
    }

    /**
     * Kalkulator tagihan presisi menit.
     *  - Open Time : dibayar per jam, dibulatkan ke atas; kelebihan <= toleransi tidak ditagih.
     *  - Reguler/Paket : harga booking + biaya kelebihan waktu (di atas toleransi) per jam.
     */
    public function hitungTagihan(?Carbon $selesai = null): array
    {
        $selesai = $selesai ?: now();
        $mulai = $this->waktu_mulai_aktual ?: $this->waktu_mulai;
        $tarif = (int) optional($this->playstation)->harga_sewa;
        $toleransi = (int) config('psone.toleransi_menit', 10);

        $menit = max(0, intdiv($selesai->timestamp - $mulai->timestamp, 60));
        $sewa = 0;
        $jamDibayar = null;
        $overJam = 0;
        $overtime = 0;
        $catatan = '';

        if ($this->paket === 'open_time') {
            $jamDibayar = intdiv($menit, 60);
            $sisa = $menit % 60;
            if ($sisa > $toleransi) {
                $jamDibayar++;
            }
            $jamDibayar = max(1, $jamDibayar);
            $sewa = $jamDibayar * $tarif;
            $catatan = 'dibulatkan dari ' . self::formatDurasiSingkat($menit);
        } else {
            $sewa = (int) $this->Total_harga;
            $lebih = max(0, intdiv($selesai->timestamp - $this->waktu_selesai->timestamp, 60));
            if ($lebih > $toleransi) {
                $overJam = (int) ceil($lebih / 60);
                $overtime = $overJam * $tarif;
                $catatan = 'melebihi waktu booking ' . $lebih . ' menit';
            }
        }

        $items = $this->addonItems();
        $addon = (int) $items->sum('subtotal');

        return [
            'mulai' => $mulai,
            'selesai' => $selesai,
            'menit' => $menit,
            'durasi_label' => self::formatDurasi($menit),
            'tarif' => $tarif,
            'jam_dibayar' => $jamDibayar,
            'sewa' => $sewa,
            'overtime_jam' => $overJam,
            'overtime' => $overtime,
            'catatan' => $catatan,
            'addon_items' => $items,
            'addon' => $addon,
            'total' => $sewa + $overtime + $addon,
        ];
    }

    /**
     * Perpanjang sesi yang sedang main. Dicek ulang di dalam transaksi DB agar tidak bentrok.
     * @return array{0: bool, 1: string}
     */
    public function perpanjang(int $jam = 1): array
    {
        return DB::transaction(function () use ($jam) {
            $ps = Playstation::whereKey($this->playstation_id)->lockForUpdate()->first();
            $t = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$ps || !$t || $t->status !== 'main') {
                return [false, 'Sesi tidak sedang berjalan.'];
            }
            if ($t->paket === 'open_time') {
                return [false, 'Sesi Open Time tidak perlu diperpanjang.'];
            }

            $akhir = $t->waktu_selesai->copy();
            if ($akhir->lt(now())) {
                return [false, 'Waktu sesi sudah habis. Silakan hubungi kasir.'];
            }

            $baru = $akhir->copy()->addHours($jam);
            $tutup = $t->waktu_mulai->copy()->startOfDay()->addHours((int) config('psone.jam_tutup', 22));
            if ($baru->gt($tutup)) {
                return [false, 'Perpanjangan melewati jam tutup.'];
            }
            if (static::bentrok($t->playstation_id, $akhir, $baru, $t->id)->exists()) {
                return [false, 'Slot jam berikutnya sudah dibooking.'];
            }

            $t->update([
                'waktu_selesai' => $baru->toDateTimeString(),
                'durasi_jam' => (int) $t->durasi_jam + $jam,
                'Total_harga' => (int) $t->Total_harga + $jam * (int) $ps->harga_sewa,
                'permintaan_extend_jam' => 0,
            ]);
            return [true, 'Sesi diperpanjang ' . $jam . ' jam.'];
        });
    }

    /* ------------------------------------------------------------------ */
    /*  WhatsApp                                                          */
    /* ------------------------------------------------------------------ */

    /** Pesan booking terformat untuk dikirim ke WhatsApp kasir. */
    public function pesanWhatsapp(): string
    {
        $baris = [
            '*BOOKING MAIN - ' . strtoupper(config('psone.nama_usaha')) . '*',
            'No. Booking : ' . $this->nomor(),
            'Nama        : ' . $this->nama,
            'No. WA      : ' . $this->no_telp,
            'Unit        : ' . $this->labelUnit(),
            'Paket       : ' . $this->labelPaket(),
            'Tanggal     : ' . optional($this->waktu_mulai)->format('d/m/Y'),
            'Jam         : ' . $this->rentangJam() . ($this->durasi_jam ? ' (' . $this->durasi_jam . ' jam)' : ''),
        ];
        $baris[] = $this->paket === 'open_time'
            ? 'Sewa        : dihitung saat selesai (Rp ' . number_format((int) optional($this->playstation)->harga_sewa, 0, ',', '.') . '/jam)'
            : 'Sewa        : Rp ' . number_format((int) $this->Total_harga, 0, ',', '.');
        if ($this->total_addon > 0) {
            $baris[] = 'Add-ons     : Rp ' . number_format((int) $this->total_addon, 0, ',', '.');
        }
        $baris[] = '';
        $baris[] = 'Mohon dikonfirmasi ya, terima kasih.';
        return implode("\n", $baris);
    }

    /** Link WhatsApp ke kasir; null jika nomor kasir belum diatur di .env. */
    public function waKasirUrl(): ?string
    {
        $nomor = preg_replace('/\D/', '', (string) config('psone.wa_kasir'));
        return $nomor ? 'https://wa.me/' . $nomor . '?text=' . rawurlencode($this->pesanWhatsapp()) : null;
    }

    /** Link WhatsApp kasir -> pelanggan untuk memberi kabar booking sudah dikonfirmasi. */
    public function waPelangganUrl(): ?string
    {
        $nomor = preg_replace('/\D/', '', (string) $this->no_telp);
        if ($nomor === '') {
            return null;
        }
        if (str_starts_with($nomor, '0')) {
            $nomor = '62' . substr($nomor, 1);
        } elseif (str_starts_with($nomor, '8')) {
            $nomor = '62' . $nomor;
        }
        $pesan = 'Halo ' . $this->nama . ', booking ' . $this->nomor() . ' di ' . config('psone.nama_usaha')
            . ' pada ' . optional($this->waktu_mulai)->format('d/m/Y') . ' jam ' . $this->rentangJam()
            . ' sudah DIKONFIRMASI. Kami tunggu kedatangannya!';
        return 'https://wa.me/' . $nomor . '?text=' . rawurlencode($pesan);
    }
}
