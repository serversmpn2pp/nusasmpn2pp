<dialog id="bulk-order-dialog" class="bulk-order-dialog" aria-labelledby="bulk-order-title" data-bulk-order-dialog>
    <form method="POST" action="{{ route('input-nilai.kolektif.urutan') }}" data-bulk-order-form>
        @csrf
        @method('PATCH')
        <input type="hidden" name="guru_mata_pelajaran_id" value="{{ $penugasan->id }}">
        <input type="hidden" name="semester" value="{{ $semester }}">
        <input type="hidden" name="sidik" value="{{ $sidikUrutan }}">
        @foreach ($komponenDipilih as $komponen)
            <input type="hidden" name="komponen_dipilih[]" value="{{ $komponen->id }}">
        @endforeach
        <header class="bulk-order-header">
            <div>
                <h2 id="bulk-order-title">Atur urutan komponen</h2>
                <p>{{ $penugasan->kelas?->nama }} &middot; {{ $penugasan->mataPelajaran?->nama }} &middot; {{ ucfirst($semester) }}</p>
            </div>
            <button type="button" class="button button-muted bulk-order-icon" data-bulk-order-close aria-label="Tutup atur urutan" title="Tutup" autofocus>
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </header>
        <div class="bulk-order-body">
            @foreach (\App\Support\UrutanKolomNilai::BISA_DIGESER as $kode => $judul)
                @if ($grup = $grupUrutan->get($kode))
                    <section class="bulk-order-group" aria-labelledby="bulk-order-{{ $kode }}">
                        <h3 id="bulk-order-{{ $kode }}">{{ $judul }}</h3>
                        <ol class="bulk-order-strip" data-bulk-order-list aria-labelledby="bulk-order-{{ $kode }}">
                            @foreach ($grup as $item)
                                <li class="bulk-order-item" data-bulk-order-item>
                                    <input type="hidden" name="urutan[]" value="{{ $item->id }}">
                                    <div class="bulk-order-item-heading">
                                        <span class="bulk-order-grip" draggable="true" data-bulk-order-grip title="Seret komponen" aria-hidden="true">
                                            <i data-lucide="grip-horizontal" aria-hidden="true"></i>
                                        </span>
                                        <strong data-bulk-order-name>{{ $item->nama }}</strong>
                                    </div>
                                    <small>{{ $item->tanggal_penilaian?->format('d/m/Y') ?? 'Tanpa tanggal' }}</small>
                                    <div class="bulk-order-arrows">
                                        <button type="button" class="button button-muted bulk-order-icon" data-bulk-order-move="kiri"
                                            aria-label="Geser {{ $item->nama }} ke kiri" title="Geser ke kiri" @disabled($loop->first)>
                                            <i data-lucide="arrow-left" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="button button-muted bulk-order-icon" data-bulk-order-move="kanan"
                                            aria-label="Geser {{ $item->nama }} ke kanan" title="Geser ke kanan" @disabled($loop->last)>
                                            <i data-lucide="arrow-right" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif
            @endforeach
            <div class="bulk-order-fixed" aria-label="Posisi tetap">
                <i data-lucide="lock" aria-hidden="true"></i>
                <span>STS</span><span>SAS/SAJ</span><span>Nilai Akhir Sementara</span>
            </div>
            <p role="status" class="sr-only" data-bulk-order-status></p>
        </div>
        <footer class="bulk-order-footer">
            <a href="{{ asset('panduan/urutan-komponen-nilai.txt') }}" class="button button-muted" download>
                <i data-lucide="book-open" aria-hidden="true"></i> Unduh panduan
            </a>
            <div class="actions">
                <button type="button" class="button button-muted" data-bulk-order-close>Batal</button>
                <button type="submit" class="button button-primary" data-bulk-order-save disabled>
                    <i data-lucide="save" aria-hidden="true"></i> Simpan urutan
                </button>
            </div>
        </footer>
    </form>
</dialog>
