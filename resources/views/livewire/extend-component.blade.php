<div class="container-fluid pt-4 px-4" wire:poll.15s>
    <div class="extend-wrap mx-auto">
        <div class="bg-light rounded p-4">
            <h6 class="mb-3">Cek Status Extend &mdash; Unit {{ $ps->Type }}-{{ $ps->no_seri }}</h6>

            @if (session()->has('success'))
                <div class="alert alert-success" role="alert">{{ session('success') }}</div>
            @endif
            @if (session()->has('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
            @endif

            {{-- Status unit saat ini --}}
            <div class="extend-kotak mb-3">
                Status Unit Saat Ini:
                @if ($main)
                    @if ($status === 'open_time')
                        Sedang Main (Open Time)
                    @else
                        Sedang Main (Sisa Waktu:
                        <span data-countdown="{{ $main->waktu_selesai->timestamp }}" data-mode="turun">{{ $this->hms($main->waktu_selesai->timestamp - now()->timestamp) }}</span>)
                    @endif
                @else
                    Standby
                @endif
            </div>

            {{-- Hasil pengecekan slot berikutnya --}}
            @if ($status === 'bisa')
                <div class="extend-hasil extend-ok mb-3">
                    <div class="fw-bold">&#10003; Slot Jam Berikutnya Kosong &mdash; Bisa Extend</div>
                    <small>Tersedia kosong pukul {{ $akhir->format('H:i') }} - {{ $akhir->copy()->addHour()->format('H:i') }}</small>
                </div>
            @elseif ($status === 'tidak_bisa')
                <div class="extend-hasil extend-no mb-3">
                    <div class="fw-bold">&#10005; Slot Jam Berikutnya Tidak Tersedia</div>
                    <small>
                        @if ($berikut)
                            Sudah dipesan untuk pukul {{ $berikut->waktu_mulai->format('H:i') }} -
                            {{ $berikut->paket === 'open_time' ? 'selesai' : $berikut->waktu_selesai->format('H:i') }}
                        @else
                            {{ $alasan }}
                        @endif
                    </small>
                </div>
            @elseif ($status === 'habis')
                <div class="extend-hasil extend-no mb-3">
                    <div class="fw-bold">&#10005; Waktu sesi sudah habis</div>
                    <small>Silakan hubungi kasir untuk melanjutkan.</small>
                </div>
            @elseif ($status === 'open_time')
                <div class="extend-hasil extend-info mb-3">
                    <div class="fw-bold">Sesi Bebas Waktu</div>
                    <small>Tidak perlu perpanjangan. Tagihan dihitung saat selesai.</small>
                </div>
            @else
                <div class="extend-hasil extend-info mb-3">
                    <div class="fw-bold">Unit sedang tidak dipakai</div>
                    <small>Tidak ada sesi aktif untuk diperpanjang.</small>
                </div>
            @endif

            <div class="extend-kotak extend-durasi mb-3">
                @if ($status === 'bisa')
                    Durasi: +1 Jam (@rupiah($ps->harga_sewa))
                @else
                    Durasi: Tidak Tersedia
                @endif
            </div>

            @if ($bolehAjukan && !$sudahMengajukan)
                <button type="button" class="btn btn-primary w-100" wire:click="ajukan">
                    {{ auth()->user()->role === 'kasir' ? 'Perpanjang 1 Jam' : 'Ajukan Perpanjangan Durasi' }}
                </button>
            @elseif ($sudahMengajukan)
                <button type="button" class="btn btn-outline-secondary w-100" disabled>Menunggu persetujuan kasir</button>
            @else
                <button type="button" class="btn btn-outline-secondary w-100" disabled>Perpanjangan Tidak Tersedia</button>
                @if ($status === 'bisa')
                    <div class="form-text mt-2">
                        @guest
                            <a href="{{ route('login') }}">Login</a> sebagai pemesan unit ini untuk mengajukan perpanjangan, atau hubungi kasir.
                        @else
                            Perpanjangan hanya bisa diajukan oleh pemesan unit ini. Silakan hubungi kasir.
                        @endguest
                    </div>
                @endif
            @endif

            <div class="text-center mt-3">
                <a href="{{ route('jadwal') }}">&lsaquo; Kembali</a>
            </div>
        </div>
    </div>
</div>
