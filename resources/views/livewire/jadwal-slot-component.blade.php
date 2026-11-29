<div class="container-fluid pt-4 px-4" wire:poll.30s>
    <div class="banner-peringatan mb-4">
        <i class="fa fa-tv me-2"></i>Peringatan: Layar TV otomatis berubah biru saat sisa waktu bermain
        {{ config('psone.peringatan_menit', 5) }} menit.
    </div>

    {{-- ===================== LIVE SLOT BOARD ===================== --}}
    <div class="bg-light rounded p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h6 class="mb-0">Live Slot Board &mdash; Pilih Unit Anda</h6>
            <small class="text-muted">Ketuk kartu untuk melihat detail unit &middot; diperbarui otomatis</small>
        </div>

        <div class="row g-3">
            @forelse ($kartu as $k)
                @php $u = $k['unit']; $m = $k['main']; $b = $k['berikut']; @endphp
                <div class="col-6 col-md-4 col-xl-3" wire:key="slot-{{ $u->id }}">
                    <div class="slot-kartu unit-kartu slot-{{ $k['status'] }}" x-data="{ buka: false }" :class="{ 'slot-terbuka': buka }"
                        @click.outside="buka = false" data-peringatan="{{ $batasPeringatan }}">
                        <button type="button" class="slot-isi" @click="buka = !buka">
                            <span class="slot-nama">{{ $u->Type }}-{{ $u->no_seri }}</span>
                            @if ($k['status'] === 'main')
                                <span class="slot-status">Sedang Main</span>
                                @if ($m->paket === 'open_time')
                                    <span class="slot-waktu">Open Time</span>
                                @else
                                    <span class="slot-waktu"><span data-countdown="{{ $m->waktu_selesai->timestamp }}"
                                            data-mode="turun">{{ gmdate('G:i:s', max(0, $m->waktu_selesai->timestamp - now()->timestamp)) }}</span></span>
                                @endif
                            @elseif ($k['status'] === 'booking')
                                <span class="slot-status">Di-Booking</span>
                                <span class="slot-waktu">{{ $b->waktu_mulai->isToday() ? '' : $b->waktu_mulai->format('d/m ') }}{{ $b->waktu_mulai->format('H:i') }}</span>
                            @else
                                <span class="slot-status">Tersedia</span>
                                <span class="slot-waktu">&nbsp;</span>
                            @endif
                        </button>

                        <div class="slot-detail" x-show="buka" x-transition x-cloak>
                            <div class="fw-bold mb-1">Detail Unit:</div>
                            <div>{{ $u->fasilitas ?: 'Fasilitas belum diisi' }}</div>
                            <div>Tarif: @rupiah($u->harga_sewa)/jam</div>
                            <div>Daftar Game: {{ $u->daftar_game ?: '-' }}</div>
                            @if ($k['status'] === 'main' && $m->paket !== 'open_time')
                                <a href="{{ route('unit.extend', $u->id) }}" class="d-block mt-1">Cek status extend</a>
                            @endif
                            <a href="{{ route('transaksi', ['unit' => $u->id]) }}" class="btn btn-sm btn-primary w-100 mt-2">Booking Unit Ini</a>
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-muted mb-0">Belum ada unit Playstation.</p>
            @endforelse
        </div>

        <div class="mt-4">
            <a href="{{ route('transaksi') }}" class="btn btn-primary w-100 py-2">Booking Sekarang</a>
            @guest
                <div class="text-muted small mt-2 text-center">Anda perlu login untuk memesan.</div>
            @endguest
        </div>
    </div>

    {{-- ===================== JADWAL PER JAM ===================== --}}
    <div class="bg-light rounded p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h6 class="mb-0">Jadwal Per Jam</h6>
                <small class="text-muted">
                    {{ ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$hari->dayOfWeek] }},
                    {{ $hari->format('d/m/Y') }} &middot; Buka {{ sprintf('%02d:00', config('psone.jam_buka', 10)) }} -
                    {{ sprintf('%02d:00', config('psone.jam_tutup', 22)) }}
                </small>
            </div>
            <div class="btn-group btn-group-sm">
                <button class="btn btn-outline-secondary" wire:click="sebelumnya" @disabled($adalahHariIni)>&laquo; Kemarin</button>
                <button class="btn btn-outline-secondary" wire:click="hariIni">Hari Ini</button>
                <button class="btn btn-outline-secondary" wire:click="berikutnya">Besok &raquo;</button>
            </div>
        </div>

        <div class="mb-3 small">
            <span class="badge bg-success">Kosong</span>
            <span class="badge bg-warning text-dark">Dibooking</span>
            <span class="badge bg-danger">Sedang Main</span>
            <span class="badge bg-secondary">Sudah Lewat</span>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered text-center align-middle mb-0">
                <thead>
                    <tr>
                        <th class="text-start" style="min-width: 150px;">Unit</th>
                        @foreach ($jam as $j)
                            <th style="min-width: 72px;"><small>{{ sprintf('%02d:00', $j) }}</small></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($unit as $u)
                        <tr wire:key="unit-{{ $u->id }}">
                            <td class="text-start">
                                <b>{{ $u->Type }}-{{ $u->no_seri }}</b><br>
                                <small class="text-muted">@rupiah($u->harga_sewa)/jam</small>
                            </td>
                            @foreach ($jam as $j)
                                @php
                                    $s = $grid[$u->id][$j] ?? null;
                                    $lewat = $hari->copy()->setTime($j, 0)->addHour()->lte($sekarang);
                                @endphp
                                @if ($s === 'main')
                                    <td class="sel-main"><small>Main</small></td>
                                @elseif ($s === 'booking')
                                    <td class="sel-booking"><small>Booking</small></td>
                                @elseif ($lewat)
                                    <td class="sel-lewat"><small>-</small></td>
                                @else
                                    <td class="sel-kosong"><small>Kosong</small></td>
                                @endif
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($jam) + 1 }}">Belum ada unit Playstation.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
