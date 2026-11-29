<div class="container-fluid pt-4 px-4" wire:poll.20s>
    <div class="row g-4">
        <div class="col-sm-12 col-xl-12">
            <div class="bg-light rounded h-100 p-4">
                <h6 class="mb-4">Data Booking</h6>
                @if (auth()->user()->role === 'kasir' && $menunggu > 0)
                    <div class="alert alert-warning" role="alert">
                        <i class="fa fa-bell me-2"></i>Ada <b>{{ $menunggu }}</b> booking baru menunggu konfirmasi.
                    </div>
                @endif
                @if (session()->has('success'))
                    <div class="alert alert-success" role="alert">{{ session('success') }}</div>
                @endif
                @if (session()->has('error'))
                    <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
                @endif
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Nama</th>
                                <th scope="col">Unit / Paket</th>
                                <th scope="col">No WA</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Jam</th>
                                <th scope="col">Total</th>
                                <th scope="col">Status</th>
                                <th>Proses</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transaksi as $data)
                                <tr wire:key="transaksi-{{ $data->id }}">
                                    <th scope="row">{{ $transaksi->firstItem() + $loop->index }}</th>
                                    <td>{{ $data->nama }}</td>
                                    <td>{{ $data->labelUnit() }}<br><small class="text-muted">{{ $data->ringkasPaket() }}</small></td>
                                    <td>{{ $data->no_telp }}</td>
                                    <td>{{ $data->waktu_mulai?->format('d/m/Y') ?? $data->tanggal_Pemesanan }}</td>
                                    <td>{{ $data->rentangJam() }}</td>
                                    <td>
                                        @if ($data->paket === 'open_time' && $data->status !== 'selesai')
                                            Open Time
                                        @else
                                            @rupiah($data->Total_harga)
                                        @endif
                                        @if ($data->total_addon > 0)
                                            <br><small class="text-muted">+ add-ons @rupiah($data->total_addon)</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($data->status === 'proses')
                                            <span class="badge bg-warning text-dark">Menunggu Konfirmasi</span>
                                        @elseif ($data->status === 'dikonfirmasi')
                                            <span class="badge bg-info text-dark">Dikonfirmasi</span>
                                        @elseif ($data->status === 'main')
                                            <span class="badge bg-danger">Sedang Main</span>
                                            @if ($data->permintaan_extend_jam > 0)
                                                <br><span class="badge bg-info text-dark mt-1">Minta extend</span>
                                            @endif
                                        @elseif ($data->status === 'selesai')
                                            <span class="badge bg-success">Selesai</span>
                                        @else
                                            <span class="badge bg-secondary">Batal</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if (auth()->user()->role === 'kasir')
                                            @if ($data->status == 'proses')
                                                <button class="btn btn-sm btn-primary"
                                                    wire:click="konfirmasi({{ $data->id }})">Konfirmasi</button>
                                            @endif
                                            @if ($data->status == 'dikonfirmasi')
                                                @if ($data->waPelangganUrl())
                                                    <a class="btn btn-sm btn-outline-success" target="_blank"
                                                        rel="noopener" href="{{ $data->waPelangganUrl() }}">WA Pelanggan</a>
                                                @endif
                                                <button class="btn btn-sm btn-success"
                                                    wire:click="mulaiMain({{ $data->id }})">Mulai Main</button>
                                            @endif
                                            @if ($data->status == 'main')
                                                @if ($data->paket !== 'open_time')
                                                    <button class="btn btn-sm btn-outline-secondary"
                                                        wire:click="perpanjang({{ $data->id }})">+1 Jam</button>
                                                @endif
                                                <a class="btn btn-sm btn-primary"
                                                    href="{{ route('billing', $data->id) }}">Tagih &amp; Selesai</a>
                                            @endif
                                            @if (in_array($data->status, ['proses', 'dikonfirmasi']))
                                                <button class="btn btn-sm btn-outline-danger"
                                                    wire:click="batalkan({{ $data->id }})"
                                                    wire:confirm="Batalkan booking ini?">Batalkan</button>
                                            @endif
                                        @else
                                            @if ($data->status == 'proses')
                                                @if ($data->waKasirUrl())
                                                    <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
                                                        href="{{ $data->waKasirUrl() }}">Kirim via WA</a>
                                                @endif
                                                <button class="btn btn-sm btn-outline-danger"
                                                    wire:click="batalkan({{ $data->id }})"
                                                    wire:confirm="Batalkan booking ini?">Batalkan</button>
                                            @endif
                                            @if ($data->status == 'main' && $data->paket !== 'open_time')
                                                <a class="btn btn-sm btn-primary"
                                                    href="{{ route('unit.extend', $data->playstation_id) }}">Extend</a>
                                            @endif
                                        @endif
                                        <a class="btn btn-sm btn-outline-secondary" target="_blank"
                                            href="{{ route('transaksi.nota', $data->id) }}">Nota</a>
                                        @if (auth()->user()->role === 'kasir')
                                            <button class="btn btn-sm btn-danger"
                                                wire:click="destroy({{ $data->id }})"
                                                wire:confirm="Hapus data booking ini?">Delete</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9">Data Booking Belum Ada</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $transaksi->links() }}
            </div>
        </div>
    </div>
</div>
