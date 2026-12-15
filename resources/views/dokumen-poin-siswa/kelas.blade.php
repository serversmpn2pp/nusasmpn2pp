@extends('layouts.app')
@section('admin-module', 'kesiswaan-bk')
@section('title', 'Cetak Rekap Poin per Kelas - NUSA')

@section('content')
    <style>
        .rp-filter-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .rp-filter-actions { margin-top: 16px; justify-content: flex-end; }
        .rp-preview { margin-top: 24px; display: grid; grid-template-columns: minmax(0, 1fr) minmax(240px, 305px); gap: 22px; align-items: start; }
        .rp-preview-head { padding: 0 0 12px; }
        .rp-title { font-size: 17px; line-height: 1.35; margin: 0 0 5px; overflow-wrap: anywhere; }
        .rp-meta { margin: 0; color: var(--muted); font-size: 13px; }
        .rp-summary { margin: 0 0 12px; display: flex; flex-wrap: wrap; gap: 8px 14px; font-size: 13px; }
        .rp-summary span { display: inline-flex; align-items: center; gap: 5px; }
        .rp-summary strong { color: var(--primary-dark); }
        .rp-roster { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 14px; }
        .rp-roster th, .rp-roster td { padding: 11px 13px; text-align: left; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
        .rp-roster th { background: var(--primary-soft); color: var(--primary-dark); font-size: 13px; }
        .rp-roster tbody tr:last-child td { border-bottom: 0; }
        .rp-roster .rp-number { width: 68px; white-space: normal; }
        .rp-roster .rp-poin { width: 104px; white-space: normal; text-align: right; }
        .rp-roster .person-meta { display: block; margin-top: 2px; }
        .rp-signatures { padding: 16px; border: 1px solid var(--line); border-radius: 8px; background: #fff; }
        .rp-signatory { margin: 0; padding: 11px 0; border-bottom: 1px solid var(--line); }
        .rp-signatory strong, .rp-signatory small { display: block; overflow-wrap: anywhere; }
        .rp-signatory small { color: var(--muted); }
        .rp-signatory label { margin-bottom: 4px; }
        .rp-pdf { width: 100%; justify-content: center; margin-top: 15px; }
        .rp-state { padding: 20px 0; border-bottom: 1px solid var(--line); color: var(--muted); }
        .rp-icon { width: 16px; height: 16px; flex: 0 0 16px; }
        @media (max-width: 900px) { .rp-preview { grid-template-columns: minmax(0, 1fr); } .rp-signatures { grid-row: 1; } .rp-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 520px) { .rp-filter-grid { grid-template-columns: minmax(0, 1fr); } .rp-roster th, .rp-roster td { padding: 9px 8px; } .rp-roster .rp-number { width: 53px; } .rp-roster .rp-poin { width: 72px; } }
    </style>

    <div class="page-header">
        <div>
            <p class="eyebrow">Kesiswaan &amp; BK</p>
            <h1 class="page-title">Cetak Rekap Poin per Kelas</h1>
            <p class="page-subtitle">Lampiran rapor untuk orang tua / wali siswa</p>
        </div>
        <div class="actions">
            <a href="{{ route('rekap-poin-siswa.index', array_filter(['tahun_pelajaran_id' => $tahunPelajaran->id, 'kelas_id' => $kelasDipilih?->id])) }}" class="button button-muted">
                <i data-lucide="arrow-left" class="rp-icon" aria-hidden="true"></i> Monitoring Poin Siswa
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <form id="rp-filter" method="GET" action="{{ route('dokumen-poin-siswa.kelas') }}" class="feature-filter panel panel-pad">
        <div class="rp-filter-grid">
            <div class="field">
                <label for="rp-tahun">Tahun pelajaran</label>
                <select id="rp-tahun" name="tahun_pelajaran_id" class="select">
                    @foreach ($daftarTahunPelajaran as $tahun)
                        <option value="{{ $tahun->id }}" @selected($tahun->id === $tahunPelajaran->id)>{{ $tahun->nama }}{{ $tahun->aktif ? ' (aktif)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="rp-kelas">Kelas</label>
                <select id="rp-kelas" name="kelas_id" class="select">
                    <option value="">{{ $daftarKelas->isEmpty() ? 'Tidak ada kelas dalam cakupan' : 'Pilih kelas' }}</option>
                    @foreach ($daftarKelas as $kelas)
                        <option value="{{ $kelas->id }}" @selected($kelas->id === $kelasDipilih?->id)>{{ $kelas->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="rp-tanggal-pembagian">Tanggal pembagian rapor</label>
                <input class="input" id="rp-tanggal-pembagian" name="tanggal_pembagian" type="date" value="{{ $tanggalPembagian->toDateString() }}" required>
            </div>
            <div class="field">
                <label for="rp-periode">Periode pencatatan poin</label>
                <select id="rp-periode" name="periode" class="select">
                    <option value="semester" @selected($periode === 'semester')>Semester</option>
                    <option value="rentang" @selected($periode === 'rentang')>Rentang tanggal</option>
                </select>
            </div>
            <div class="field" data-rp-periode="semester" @if ($periode !== 'semester') hidden @endif>
                <label for="rp-semester">Semester</label>
                <select id="rp-semester" name="semester" class="select" @disabled($periode !== 'semester')>
                    <option value="ganjil" @selected($semester === 'ganjil')>Ganjil</option>
                    <option value="genap" @selected($semester === 'genap')>Genap</option>
                </select>
            </div>
            <div class="field" data-rp-periode="rentang" @if ($periode !== 'rentang') hidden @endif>
                <label for="rp-mulai">Tanggal awal data</label>
                <input class="input" id="rp-mulai" name="tanggal_mulai" type="date" value="{{ $tanggalMulai->toDateString() }}" required @disabled($periode !== 'rentang')>
            </div>
            <div class="field" data-rp-periode="rentang" @if ($periode !== 'rentang') hidden @endif>
                <label for="rp-selesai">Tanggal akhir data</label>
                <input class="input" id="rp-selesai" name="tanggal_selesai" type="date" value="{{ $tanggalSelesai->toDateString() }}" required @disabled($periode !== 'rentang')>
            </div>
        </div>
        <div class="actions rp-filter-actions">
            <button class="button button-primary" type="submit"><i data-lucide="eye" class="rp-icon" aria-hidden="true"></i> Pratinjau laporan</button>
        </div>
    </form>

    @if (! $kelasDipilih)
        <p class="rp-state">{{ $daftarKelas->isEmpty() ? 'Tidak ada kelas yang dapat dicetak pada tahun pelajaran ini.' : 'Belum ada kelas yang dipilih.' }}</p>
    @elseif ($laporan->isEmpty())
        <p class="rp-state">Belum ada siswa aktif di kelas {{ $kelasDipilih->nama }}.</p>
    @else
        <div class="rp-preview">
            <section aria-labelledby="rp-daftar-laporan">
                <header class="rp-preview-head">
                    <h2 id="rp-daftar-laporan" class="rp-title">Daftar laporan &middot; {{ $kelasDipilih->nama }}</h2>
                    <p class="rp-meta">{{ $labelPeriode }} &middot; Pembagian {{ $tanggalPembagian->locale('id')->translatedFormat('j F Y') }}</p>
                </header>
                <div class="rp-summary">
                    <span><strong>{{ $laporan->count() }}</strong> siswa</span>
                    <span><strong>{{ $laporan->filter(fn ($item) => $item['transaksi']->isEmpty())->count() }}</strong> tanpa transaksi pada periode ini</span>
                </div>
                <div class="table-wrap panel">
                    <table class="rp-roster">
                        <thead><tr><th class="rp-number" scope="col" aria-label="Nomor absen">No.</th><th scope="col">Nama siswa</th><th class="rp-poin" scope="col">Saldo akhir</th></tr></thead>
                        <tbody>
                            @foreach ($laporan as $item)
                                <tr>
                                    <td>{{ $item['anggota']->nomor_absen ?? '-' }}</td>
                                    <td><strong>{{ $item['anggota']->siswa->nama_lengkap }}</strong>
                                        @if ($item['transaksi']->isEmpty())<span class="person-meta">Tidak ada transaksi</span>@endif
                                    </td>
                                    <td class="rp-poin">{{ $item['saldo_akhir'] }} poin</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <aside class="rp-signatures" aria-labelledby="rp-tanda-tangan">
                <h2 id="rp-tanda-tangan" class="rp-title">Penandatangan</h2>
                <form method="GET" action="{{ route('dokumen-poin-siswa.cetak-kelas') }}" target="_blank" rel="noopener">
                    <input type="hidden" name="tahun_pelajaran_id" value="{{ $tahunPelajaran->id }}">
                    <input type="hidden" name="kelas_id" value="{{ $kelasDipilih->id }}">
                    <input type="hidden" name="periode" value="{{ $periode }}">
                    <input type="hidden" name="semester" value="{{ $semester }}">
                    <input type="hidden" name="tanggal_mulai" value="{{ $tanggalMulai->toDateString() }}">
                    <input type="hidden" name="tanggal_selesai" value="{{ $tanggalSelesai->toDateString() }}">
                    <input type="hidden" name="tanggal_pembagian" value="{{ $tanggalPembagian->toDateString() }}">

                    <div class="rp-signatory">
                        <small>Wali Kelas</small>
                        <strong>{{ $penandatangan['wali_kelas']?->nama_lengkap ?? 'Belum tercatat' }}</strong>
                        @if (filled($penandatangan['wali_kelas']?->nip)) <small>NIP {{ $penandatangan['wali_kelas']->nip }}</small> @endif
                    </div>
                    @foreach (['guru_bk' => 'Guru BK', 'wakil_kesiswaan' => 'Wakil Kesiswaan'] as $peran => $label)
                        @php($pegawai = $penandatangan[$peran])
                        <div class="rp-signatory field">
                            @if ($pilihan[$peran]->isNotEmpty() && ($pilihan[$peran]->count() > 1 || ! $pegawai))
                                <label for="rp-{{ $peran }}">{{ $label }}</label>
                                <select id="rp-{{ $peran }}" name="{{ $peran }}_id" class="select" required>
                                    <option value="">Pilih {{ $label }}</option>
                                    @foreach ($pilihan[$peran] as $calon)
                                        <option value="{{ $calon->id }}" @selected($pegawai?->id === $calon->id)>{{ $calon->nama_lengkap }}</option>
                                    @endforeach
                                </select>
                                @if ($peran === 'guru_bk' && ! $pilihan['bk_sesuai_tingkat'])
                                    <small>Penugasan BK tingkat ini belum tercatat.</small>
                                @endif
                            @else
                                <small>{{ $label }}</small>
                                <strong>{{ $pegawai?->nama_lengkap ?? 'Belum tercatat' }}</strong>
                                @if ($pegawai)
                                    <input type="hidden" name="{{ $peran }}_id" value="{{ $pegawai->id }}">
                                    @if (filled($pegawai->nip)) <small>NIP {{ $pegawai->nip }}</small> @endif
                                @endif
                            @endif
                        </div>
                    @endforeach
                    @if (! $penandatangan['wali_kelas'] || $pilihan['guru_bk']->isEmpty() || $pilihan['wakil_kesiswaan']->isEmpty())
                        <p class="rp-meta" style="margin-top: 10px">Nama penandatangan yang belum tercatat dibiarkan kosong pada PDF.</p>
                    @endif
                    <p id="rp-perlu-pratinjau" class="rp-meta" style="margin-top: 10px" role="status" hidden>Pengaturan berubah. Perbarui pratinjau sebelum mencetak.</p>
                    <button id="rp-cetak" type="submit" class="button button-primary rp-pdf"><i data-lucide="printer" class="rp-icon" aria-hidden="true"></i> Cetak / Simpan PDF</button>
                </form>
            </aside>
        </div>
    @endif

    <script>
        (() => {
            const form = document.getElementById('rp-filter');
            const tahun = document.getElementById('rp-tahun');
            const periode = document.getElementById('rp-periode');
            const pembagian = document.getElementById('rp-tanggal-pembagian');
            const cetak = document.getElementById('rp-cetak');
            const perluPratinjau = document.getElementById('rp-perlu-pratinjau');
            const pengaturan = () => new URLSearchParams(new FormData(form)).toString();
            const ditinjau = pengaturan();
            const periksaPratinjau = () => {
                if (!cetak) return;
                cetak.disabled = pengaturan() !== ditinjau;
                perluPratinjau.hidden = !cetak.disabled;
            };

            tahun.addEventListener('change', () => {
                const url = new URL(form.action);
                url.searchParams.set('tahun_pelajaran_id', tahun.value);
                if (pembagian.value) url.searchParams.set('tanggal_pembagian', pembagian.value);
                window.location.assign(url);
            });

            periode.addEventListener('change', () => {
                form.querySelectorAll('[data-rp-periode]').forEach((field) => {
                    field.hidden = field.dataset.rpPeriode !== periode.value;
                    field.querySelector('input, select').disabled = field.hidden;
                });
            });
            form.addEventListener('input', periksaPratinjau);
            form.addEventListener('change', periksaPratinjau);
            periksaPratinjau();
        })();
    </script>
@endsection
