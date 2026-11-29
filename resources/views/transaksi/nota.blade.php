<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Nota {{ $t->nomor() }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { font-family: Arial, sans-serif; background: #f3f3f3; margin: 0; padding: 20px; color: #222; }
        .nota { max-width: 560px; margin: 0 auto; background: #fff; padding: 28px; border-radius: 8px; }
        h2 { margin: 0; text-align: center; }
        .sub { text-align: center; color: #666; margin-bottom: 18px; font-size: 14px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        td, th { padding: 6px 0; vertical-align: top; }
        .garis td, .garis th { border-top: 1px dashed #aaa; }
        .kanan { text-align: right; }
        .total td { font-weight: bold; font-size: 16px; border-top: 2px solid #222; }
        .aksi { text-align: center; margin-top: 20px; }
        button, a.btn { padding: 8px 16px; border: 0; border-radius: 4px; background: #0097a7; color: #fff; cursor: pointer; text-decoration: none; font-size: 14px; }
        .estimasi { background: #fff7e0; border: 1px solid #f0d9a0; padding: 6px 10px; border-radius: 4px; font-size: 13px; margin-bottom: 12px; text-align: center; }
        @media print { body { background: #fff; padding: 0; } .aksi { display: none; } }
    </style>
</head>

<body>
    @php
        $selesai = $t->status === 'selesai';
        if ($selesai) {
            // Data final yang tersimpan saat billing
            $mulaiA = $t->waktu_mulai_aktual ?: $t->waktu_mulai;
            $selesaiA = $t->waktu_selesai_aktual ?: $t->waktu_selesai;
            $menit = max(0, intdiv($selesaiA->timestamp - $mulaiA->timestamp, 60));
            $sewa = (int) $t->Total_harga;
            $addonItems = $t->addonItems();
            $addon = (int) $t->total_addon;
        } else {
            // Belum selesai: tampilkan estimasi sampai saat ini
            $tg = $t->hitungTagihan();
            $mulaiA = $tg['mulai'];
            $selesaiA = $tg['selesai'];
            $menit = $tg['menit'];
            $sewa = $tg['sewa'] + $tg['overtime'];
            $addonItems = $tg['addon_items'];
            $addon = $tg['addon'];
        }
        $total = $sewa + $addon;
    @endphp
    <div class="nota">
        <h2>{{ strtoupper(config('psone.nama_usaha')) }}</h2>
        <div class="sub">E-Receipt Main Playstation</div>

        @unless ($selesai)
            <div class="estimasi">Estimasi tagihan sampai saat ini. Nota final terbit setelah sesi diselesaikan kasir.</div>
        @endunless

        <table>
            <tr><td>No. Nota</td><td class="kanan">{{ $t->nomor() }}</td></tr>
            <tr><td>Dibuat</td><td class="kanan">{{ $t->created_at->format('d/m/Y H:i') }}</td></tr>
            <tr><td>Pemesan</td><td class="kanan">{{ $t->nama }}</td></tr>
            <tr><td>No. WhatsApp</td><td class="kanan">{{ $t->no_telp }}</td></tr>
            <tr><td>Status</td><td class="kanan">{{ ucfirst($t->status) }}</td></tr>
        </table>

        <table class="garis" style="margin-top: 12px;">
            <tr>
                <th style="text-align:left">Rincian Sewa</th>
                <th class="kanan">Subtotal</th>
            </tr>
            <tr>
                <td>
                    {{ $t->labelUnit() }} &middot; {{ $t->labelPaket() }}<br>
                    <small>{{ $mulaiA->format('d/m/Y') }}, {{ $mulaiA->format('H:i') }} - {{ $selesaiA->format('H:i') }}
                        &middot; {{ \App\Models\Transaksi::formatDurasi($menit) }}</small>
                </td>
                <td class="kanan">@rupiah($sewa)</td>
            </tr>
        </table>

        <table class="garis" style="margin-top: 6px;">
            <tr>
                <th style="text-align:left">Tambahan (F&amp;B)</th>
                <th class="kanan">Subtotal</th>
            </tr>
            @forelse ($addonItems as $d)
                <tr>
                    <td>{{ $d->menu->nama ?? '-' }} <small>({{ $d->jumlah }} &times; @rupiah($d->harga_satuan))</small></td>
                    <td class="kanan">@rupiah($d->subtotal)</td>
                </tr>
            @empty
                <tr><td colspan="2"><small>Tidak ada tambahan.</small></td></tr>
            @endforelse
        </table>

        <table class="garis" style="margin-top: 6px;">
            <tr class="total">
                <td>TOTAL</td>
                <td class="kanan">@rupiah($total)</td>
            </tr>
            @if ($t->Metode_pembayaran)
                <tr><td>Metode Pembayaran</td><td class="kanan">{{ $t->Metode_pembayaran }}</td></tr>
            @endif
        </table>

        <p class="sub" style="margin-top: 20px;">Terima kasih telah bermain di {{ config('psone.nama_usaha') }}.</p>

        <div class="aksi">
            <button onclick="window.print()">Cetak / Simpan PDF</button>
            <a class="btn" style="background:#666" href="{{ route('transaksi') }}">Kembali</a>
        </div>
    </div>
</body>

</html>
