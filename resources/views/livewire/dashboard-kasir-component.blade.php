<div class="container-fluid pt-4 px-4" wire:poll.10s>
    @if (session()->has('success'))
        <div class="alert alert-success" role="alert">{{ session('success') }}</div>
    @endif
    @if (session()->has('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    <div class="row g-4">
        {{-- ============ ANTREAN BOOKING MASUK ============ --}}
        <div class="col-lg-5">
            <div class="bg-light rounded p-4 h-100">
                <h6 class="mb-1">Antrean Booking Masuk (Real-time)</h6>
                <p class="text-muted small mb-3">Booking dari web pelanggan masuk otomatis (diperbarui tiap 10 detik).</p>

                @foreach ($permintaanExtend as $e)
                    <div class="antrean-baris" wire:key="ext-{{ $e->id }}">
                        <div>
                            <span class="badge bg-info text-dark me-1">Extend</span>{{ $e->nama }} - {{ $e->labelUnit() }}
                            <small class="text-muted d-block">minta +{{ $e->permintaan_extend_jam }} jam</small>
                        </div>
                        <div class="text-nowrap">
                            <button class="btn btn-sm btn-primary" wire:click="terimaExtend({{ $e->id }})">Terima</button>
                            <button class="btn btn-sm btn-danger" wire:click="tolakExtend({{ $e->id }})">Tolak</button>
                        </div>
                    </div>
                @endforeach

                @forelse ($antrean as $i => $t)
                    <div class="antrean-baris" wire:key="antre-{{ $t->id }}">
                        <div>
                            <div>{{ $i + 1 }}. {{ $t->nama }} - {{ $t->labelUnit() }} -
                                {{ $t->waktu_mulai->isToday() ? '' : $t->waktu_mulai->format('d/m ') }}{{ $t->waktu_mulai->format('H:i') }}</div>
                            <small class="text-muted">({{ $t->ringkasPaket() }}@if ($t->total_addon > 0), + add-ons @endif)</small>
                        </div>
                        <div class="text-nowrap">
                            <button class="btn btn-sm btn-primary" wire:click="terima({{ $t->id }})">Terima</button>
                            <button class="btn btn-sm btn-danger" wire:click="tolak({{ $t->id }})"
                                wire:confirm="Tolak booking ini?">Tolak</button>
                        </div>
                    </div>
                @empty
                    @if ($permintaanExtend->isEmpty())
                        <p class="text-muted mb-0">Belum ada booking masuk.</p>
                    @endif
                @endforelse
            </div>
        </div>

        {{-- ============ MONITOR UNIT & PERINGATAN ============ --}}
        <div class="col-lg-7">
            <div class="bg-light rounded p-4 h-100">
                <h6 class="mb-1">Monitor Unit &amp; Peringatan</h6>
                <p class="text-muted small mb-3">Layar biru aktif saat sisa waktu &le; {{ config('psone.peringatan_menit', 5) }} menit.</p>
                <div class="row g-3">
                    @forelse ($kartu as $k)
                        @php
                            $u = $k['unit'];
                            $m = $k['main'];
                            $b = $k['booking'];
                            $turun = $m && $m->paket !== 'open_time';
                            $sisa = $turun ? $m->waktu_selesai->timestamp - $sekarang->timestamp : null;
                            $peringatan = $turun && $sisa > 0 && $sisa <= $batasPeringatan;
                            $habis = $turun && $sisa <= 0;
                        @endphp
                        <div class="col-sm-6" wire:key="monitor-{{ $u->id }}">
                            <div class="unit-kartu {{ $m ? 'unit-main' : '' }} {{ $peringatan ? 'unit-peringatan' : '' }} {{ $habis ? 'unit-habis' : '' }}"
                                data-peringatan="{{ $batasPeringatan }}">
                                <div class="unit-nama">{{ $u->Type }}-{{ $u->no_seri }}</div>
                                @if ($m)
                                    <div class="unit-status">
                                        {{ $peringatan ? 'Peringatan! Layar Biru' : ($habis ? 'Waktu Habis' : 'Sedang Main') }}
                                    </div>
                                    <div>
                                        @if ($turun)
                                            (Sisa <span data-countdown="{{ $m->waktu_selesai->timestamp }}" data-mode="turun">{{ $this->hms($sisa) }}</span>)
                                        @else
                                            Open Time (<span data-countdown="{{ ($m->waktu_mulai_aktual ?: $m->waktu_mulai)->timestamp }}" data-mode="naik">0:00:00</span>)
                                        @endif
                                    </div>
                                    <small class="text-muted d-block">{{ $m->nama }} &middot; {{ $m->ringkasPaket() }}</small>
                                    <a href="{{ route('billing', $m->id) }}" class="btn btn-sm btn-primary mt-2">Tagih &amp; Selesai</a>
                                @elseif ($b)
                                    <div class="unit-status unit-status-booking">Booking {{ $b->waktu_mulai->format('H:i') }}</div>
                                    <small class="text-muted d-block">{{ $b->nama }} &middot; {{ $b->ringkasPaket() }}</small>
                                    @if ($k['siapMulai'])
                                        <button class="btn btn-sm btn-success mt-2" wire:click="mulai({{ $b->id }})">Mulai Main</button>
                                    @endif
                                @else
                                    <div class="unit-status unit-status-standby">Standby</div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada unit Playstation.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
