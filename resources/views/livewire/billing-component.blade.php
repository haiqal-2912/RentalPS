<div class="container-fluid pt-4 px-4" wire:poll.15s>
    <div class="bg-light rounded p-4">
        <h6 class="mb-4">Kasir Billing &amp; Kalkulator Open-Time</h6>

        @if (session()->has('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        <div class="billing-kartu">
            <h5 class="mb-1">Detail Transaksi &mdash; Unit {{ $t->labelUnit() }}</h5>
            <p class="text-muted small mb-3">{{ $t->nomor() }} &middot; {{ $t->nama }} &middot; {{ $t->labelPaket() }}</p>

            <div class="billing-baris"><span>Waktu Mulai:</span><span>{{ $tagihan['mulai']->format('H:i') }}</span></div>
            <div class="billing-baris"><span>Waktu Selesai:</span><span>{{ $tagihan['selesai']->format('H:i') }}</span></div>
            <div class="billing-baris"><span>Durasi Total:</span><span>{{ $tagihan['durasi_label'] }}</span></div>

            <h6 class="mt-4 mb-2">Kalkulasi Tarif</h6>
            <div class="billing-baris"><span>Tarif Dasar (per jam):</span><span>@rupiah($tagihan['tarif'])</span></div>
            <div class="billing-baris">
                <span>Subtotal Sewa PS:</span>
                <span>
                    @rupiah($tagihan['sewa'])
                    @if ($t->paket === 'open_time')
                        <small class="text-muted">({{ $tagihan['catatan'] }} &rarr; {{ $tagihan['jam_dibayar'] }} jam)</small>
                    @else
                        <small class="text-muted">({{ $t->labelPaket() }}@if ($t->durasi_jam), {{ $t->durasi_jam }} jam @endif)</small>
                    @endif
                </span>
            </div>
            @if ($tagihan['overtime'] > 0)
                <div class="billing-baris">
                    <span>Kelebihan Waktu:</span>
                    <span>@rupiah($tagihan['overtime']) <small class="text-muted">({{ $tagihan['overtime_jam'] }} jam, {{ $tagihan['catatan'] }})</small></span>
                </div>
            @endif
            <div class="billing-baris">
                <span>Tambahan (F&amp;B):</span>
                <span>
                    @rupiah($tagihan['addon'])
                    @if ($tagihan['addon_items']->isNotEmpty())
                        <small class="text-muted">({{ $tagihan['addon_items']->map(fn($d) => $d->jumlah . 'x ' . ($d->menu->nama ?? '-'))->implode(', ') }})</small>
                    @endif
                </span>
            </div>
            <div class="billing-baris billing-total"><span>Total Akhir:</span><span>@rupiah($tagihan['total'])</span></div>

            <div class="mb-3 mt-3">
                <label for="metode" class="form-label">Metode Bayar:</label>
                <select id="metode" class="form-select" wire:model="metode">
                    <option value="Tunai">Tunai</option>
                    <option value="QRIS">QRIS</option>
                    <option value="Transfer">Transfer</option>
                    <option value="E-wallet">E-wallet</option>
                </select>
                @error('metode')
                    <div class="form text text-danger">{{ $message }}</div>
                @enderror
            </div>
            <button type="button" class="btn btn-primary w-100" wire:click="selesaikan"
                wire:confirm="Selesaikan sesi dan tutup tagihan ini?">Cetak Struk &amp; Selesai</button>
            <a href="{{ route('transaksi') }}" class="btn btn-outline-secondary w-100 mt-2">Kembali</a>
        </div>
    </div>
</div>
