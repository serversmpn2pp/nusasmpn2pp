@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Remedial STS - NUSA')

@section('content')
    <style>
        .remedial-section { margin-bottom: 16px; }
        .remedial-section h2 { margin: 0 0 6px; font-size: 1.08rem; }
        .remedial-section h3 { margin: 0 0 8px; font-size: 1rem; }
        .remedial-metrik { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 16px 0; }
        .remedial-metrik > div { border-top: 2px solid var(--line); padding: 8px 0; }
        .remedial-metrik > div:last-child { border-color: var(--primary); }
        .remedial-metrik dt { color: var(--muted); font-size: .82rem; }
        .remedial-metrik dd { margin: 4px 0 0; color: var(--primary); font-size: 1.1rem; font-weight: 800; }
        .remedial-field { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 16px; }
        .remedial-field .input { min-width: 0; width: 100%; }
        .remedial-form { max-width: 740px; }
        .remedial-batal { margin-top: 16px; }
        .remedial-batal summary { color: var(--primary); cursor: pointer; font-weight: 700; margin-bottom: 10px; }
        .remedial-table { width: 100%; min-width: 0; }
        .remedial-table td { vertical-align: middle; overflow-wrap: anywhere; }
        .remedial-table td .button { white-space: normal; }
        .remedial-sumber { display: block; margin: 3px 0 0; color: var(--muted); font-size: .78rem; font-weight: 500; }
        .remedial-row-aktif { background: var(--primary-soft); }
        .remedial-mode { margin-bottom: 16px; }
        .remedial-batch-fields { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 3fr); gap: 0 16px; }
        .remedial-batch-fields .input { min-width: 0; width: 100%; }
        .remedial-batch-table input { width: 128px; min-width: 0; max-width: 100%; }
        .remedial-batch-table td { vertical-align: top; }
        .remedial-batch-label { display: none; }
        .remedial-batch-footer { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
        .remedial-batch-error { max-width: 24rem; margin: 4px 0 0; }
        #form-remedial, #riwayat-remedial { scroll-margin-top: 84px; }
        @media (max-width: 900px) {
            .remedial-table tbody tr { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 12px; }
            .remedial-table td { min-width: 0; padding: 0; }
            .remedial-table td:first-child, .remedial-table td:last-child { grid-column: 1 / -1; }
            .remedial-table td::before { margin-bottom: 2px; text-transform: none; }
            .remedial-table td:first-child::before, .remedial-table td:last-child::before { display: none; }
            .remedial-riwayat tbody tr { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .remedial-batch-table tbody tr { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .remedial-batch-table td:last-child { grid-column: auto; }
            .remedial-batch-table td:last-child::before { display: block; }
            .remedial-batch-table td:nth-child(4)::before { display: none; }
            .remedial-batch-label { display: block; margin-bottom: 2px; color: var(--muted); font-size: .76rem; font-weight: 800; }
        }
        @media (max-width: 520px) { .remedial-field, .remedial-batch-fields { grid-template-columns: minmax(0, 1fr); } }
    </style>
    @php
        $guru = $komponen->guruMataPelajaran;
        $angka = fn ($nilai) => $nilai === null ? '-' : number_format((float) $nilai, 2, ',', '');
        $labelSumber = fn ($sumber) => \App\Models\RiwayatRemedialSts::LABEL_SUMBER[$sumber] ?? 'Sumber belum terverifikasi';
    @endphp
    <div class="page-header">
        <div>
            <p class="eyebrow">Penilaian</p>
            <h1 class="page-title">Remedial STS</h1>
            <p class="page-subtitle">{{ $guru->mataPelajaran->nama }} &middot; {{ $guru->kelas->nama }} &middot; {{ $guru->tahunPelajaran->nama }} &middot; {{ ucfirst($komponen->semester) }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('input-nilai.index', ['komponen_nilai_id' => $komponen->id]) }}" class="button button-muted">
                <i data-lucide="arrow-left" aria-hidden="true"></i> Input nilai
            </a>
        </div>
    </div>

    @if (isset($konteks['tautan']))
        <nav class="actions remedial-mode" aria-label="Mode remedial STS">
            <a href="{{ route('input-nilai.remedial-sts.index', $komponen) }}" class="button {{ $kolektif ? 'button-muted' : 'button-primary' }}"
                @unless($kolektif) aria-current="page" @endunless>
                <i data-lucide="user" aria-hidden="true"></i> Per siswa
            </a>
            <a href="{{ route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']) }}"
                class="button {{ $kolektif ? 'button-primary' : 'button-muted' }}" @if ($kolektif) aria-current="page" @endif>
                <i data-lucide="table-2" aria-hidden="true"></i> Catat kolektif
            </a>
        </nav>
    @endif

    @if (session('berhasil'))
        <div class="alert" role="status">{{ session('berhasil') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($konteks['alasan'] !== null)
        <div class="alert" role="status">{{ $konteks['alasan'] }}</div>
    @endif

    @if (isset($konteks['tautan']) && $kolektif)
        @include('input-nilai._remedial-sts-kolektif')
    @elseif (isset($konteks['tautan']))
        @if ($dipilih && ! $dipilih['boleh'] && $konteks['alasan'] === null)
            <div class="alert alert-danger">{{ $dipilih['alasan'] }}</div>
        @endif
        @if ($sidik)
            @php
                $hasil = $dipilih['nilai'];
                $tujuan = route('input-nilai.remedial-sts.store', [$komponen, $dipilih['anggota']->id]);
                $batalTerbuka = old('aksi') === 'batalkan';
            @endphp
            <section class="panel panel-pad remedial-section" id="form-remedial" aria-labelledby="judul-form-remedial">
                <h2 id="judul-form-remedial">{{ $hasil->nilai_remedial_sts !== null ? 'Perbarui remedial' : 'Catat remedial' }}: {{ $dipilih['anggota']->siswa->nama_lengkap }}</h2>
                <dl class="remedial-metrik">
                    <div><dt>Nilai awal</dt><dd>{{ $angka($hasil->nilai) }} <span class="remedial-sumber">{{ $labelSumber($dipilih['sumber']) }}</span></dd></div>
                    <div><dt>Remedial tersimpan</dt><dd>{{ $angka($hasil->nilai_remedial_sts) }}</dd></div>
                    <div><dt>Nilai STS setelah simpan</dt><dd><output data-remedial-preview aria-live="polite">{{ $angka($hasil->nilaiAkademik()) }}</output></dd></div>
                </dl>
                <form action="{{ $tujuan }}" method="POST" class="remedial-form">
                    @csrf
                    <input type="hidden" name="aksi" value="simpan">
                    <input type="hidden" name="sidik" value="{{ $sidik }}">
                    <div class="remedial-field">
                        <div class="field">
                            <label for="nilai_remedial">Nilai remedial</label>
                            <input id="nilai_remedial" name="nilai_remedial" class="input" type="text" inputmode="decimal" maxlength="6" required
                                pattern="(?:100(?:[.,]0{1,2})?|[0-9]{1,2}(?:[.,][0-9]{1,2})?)" title="Nilai 0 sampai 100 dengan maksimal dua angka desimal"
                                value="{{ old('nilai_remedial', $hasil->nilai_remedial_sts === null ? '' : $angka($hasil->nilai_remedial_sts)) }}" data-nilai-awal="{{ $hasil->nilai }}">
                        </div>
                        <div class="field">
                            <label for="tanggal_remedial">Tanggal remedial</label>
                            <input id="tanggal_remedial" name="tanggal_remedial" type="date" class="input" min="{{ $tanggalAwal }}" max="{{ now()->toDateString() }}"
                                value="{{ old('tanggal_remedial', $terakhir?->tanggal_remedial?->toDateString() ?? now()->toDateString()) }}" required>
                        </div>
                    </div>
                    <div class="field">
                        <label for="alasan_remedial">Alasan / catatan remedial</label>
                        <textarea id="alasan_remedial" name="alasan" class="input" rows="2" maxlength="500" required>{{ ! $batalTerbuka ? old('alasan') : '' }}</textarea>
                    </div>
                    <button type="submit" class="button button-primary"><i data-lucide="save" aria-hidden="true"></i> Simpan remedial</button>
                </form>
                @if ($hasil->nilai_remedial_sts !== null)
                    <details class="remedial-batal" @if ($batalTerbuka) open @endif>
                        <summary>Batalkan remedial dan gunakan nilai awal</summary>
                        <form method="POST" action="{{ $tujuan }}" class="remedial-form">
                            @csrf
                            <input type="hidden" name="aksi" value="batalkan">
                            <input type="hidden" name="sidik" value="{{ $sidik }}">
                            <div class="field">
                                <label for="alasan_batal_remedial">Alasan pembatalan</label>
                                <textarea id="alasan_batal_remedial" name="alasan" class="input" rows="2" maxlength="500" required>{{ $batalTerbuka ? old('alasan') : '' }}</textarea>
                            </div>
                            <button type="submit" class="button button-danger"><i data-lucide="undo-2" aria-hidden="true"></i> Batalkan remedial</button>
                        </form>
                    </details>
                @endif
            </section>
        @endif

        <section class="panel remedial-section" aria-label="Daftar siswa STS">
            <div class="table-wrap" role="region" aria-label="Nilai awal dan remedial per siswa" tabindex="0">
                <table class="employee-table placement-table remedial-table">
                    <thead><tr><th scope="col">Siswa</th><th scope="col">Nilai awal</th><th scope="col">Remedial</th><th scope="col">Nilai dipakai</th><th scope="col">Aksi</th></tr></thead>
                    <tbody>
                        @foreach ($baris as $row)
                            @php($hasil = $row['nilai'])
                            <tr @class(['remedial-row-aktif' => $dipilih && $dipilih['anggota']->id === $row['anggota']->id])>
                                <td data-label="Siswa"><strong>{{ $row['anggota']->siswa->nama_lengkap }}</strong></td>
                                <td data-label="Nilai awal">
                                    {{ $angka($hasil?->nilai) }}
                                    @if ($hasil?->nilai !== null)<span class="remedial-sumber">{{ $labelSumber($row['sumber']) }}</span>@endif
                                </td>
                                <td data-label="Remedial">{{ $angka($hasil?->nilai_remedial_sts) }}</td>
                                <td data-label="Nilai dipakai"><strong>{{ $angka($hasil?->nilaiAkademik()) }}</strong></td>
                                <td data-label="Aksi">
                                    @if ($row['boleh'])
                                        <a class="button button-muted button-sm" href="{{ route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $row['anggota']->id]) }}#form-remedial"
                                            aria-label="{{ $hasil->nilai_remedial_sts !== null ? 'Perbarui remedial' : 'Catat remedial' }} {{ $row['anggota']->siswa->nama_lengkap }}">
                                            <i data-lucide="pencil" aria-hidden="true"></i> {{ $hasil->nilai_remedial_sts !== null ? 'Perbarui' : 'Catat remedial' }}
                                        </a>
                                    @else
                                        <span class="help-text">{{ $konteks['alasan'] === null ? $row['alasan'] : 'Terkunci' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($baris->isEmpty()) <div class="empty-state panel-pad">Belum ada siswa aktif di kelas ini.</div> @endif
            </div>
        </section>

        @if ($riwayat?->isNotEmpty())
            <section class="panel remedial-section" id="riwayat-remedial" aria-labelledby="judul-riwayat-remedial">
                <div class="panel-pad"><h2 id="judul-riwayat-remedial">Riwayat remedial: {{ $dipilih['anggota']->siswa->nama_lengkap }}</h2></div>
                <div class="table-wrap" role="region" aria-label="Riwayat perubahan remedial" tabindex="0">
                    <table class="employee-table placement-table remedial-table remedial-riwayat">
                        <thead><tr><th scope="col">Pencatatan</th><th scope="col">Tanggal remedial</th><th scope="col">Nilai awal</th><th scope="col">Remedial</th><th scope="col">Nilai dipakai</th><th scope="col">Alasan</th></tr></thead>
                        <tbody>
                            @foreach ($riwayat as $item)
                                <tr>
                                    <td data-label="Pencatatan"><strong>{{ $item->dicatatOleh?->nama ?? '-' }}</strong><p class="person-meta">{{ $item->created_at->format('d/m/Y H:i') }}</p></td>
                                    <td data-label="Tanggal remedial">{{ $item->tanggal_remedial?->format('d/m/Y') ?? '-' }}</td>
                                    <td data-label="Nilai awal">{{ $angka($item->nilai_awal) }} <span class="remedial-sumber">{{ $labelSumber($item->sumber_nilai_awal) }}</span></td>
                                    <td data-label="Remedial">{{ $item->nilai_remedial === null ? 'Dibatalkan' : $angka($item->nilai_remedial) }}</td>
                                    <td data-label="Nilai dipakai">{{ $angka($item->nilai_dipakai) }}</td>
                                    <td data-label="Alasan">{{ $item->alasan }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $riwayat->links() }}
            </section>
        @endif
    @endif
@endsection

@push('scripts')
    <script>
        (() => {
            const format = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const previewNilai = (field, cadangan) => {
                const isi = field.value.trim();
                if (isi === '') return cadangan;
                const nilai = Number(isi.replace(',', '.'));
                if (!field.validity.valid || !Number.isFinite(nilai) || nilai < 0 || nilai > 100) return '-';
                return format.format(Math.max(Number(field.dataset.nilaiAwal), nilai));
            };
            const input = document.querySelector('#nilai_remedial');
            const preview = document.querySelector('[data-remedial-preview]');
            if (input && preview) {
                const refresh = () => preview.value = previewNilai(input, format.format(Number(input.dataset.nilaiAwal)));
                input.addEventListener('input', refresh);
                refresh();
            }

            const kolektif = document.querySelector('[data-remedial-kolektif]');
            if (!kolektif) return;
            const tanggal = kolektif.querySelector('[data-remedial-tanggal]');
            const aksi = kolektif.querySelector('[data-remedial-simpan]');
            const status = kolektif.querySelector('[data-remedial-jumlah]');
            const kolom = [...kolektif.querySelectorAll('[data-remedial-kolektif-nilai]')].map(field => ({
                field, output: field.closest('tr').querySelector('output'),
            }));
            let jumlah = 0;
            let mengirim = false;
            const refresh = () => {
                let palingAwal = tanggal.dataset.remedialTanggal;
                jumlah = 0;
                for (const { field, output } of kolom) {
                    output.value = previewNilai(field, output.dataset.tersimpan);
                    if (field.value.trim() !== '') {
                        jumlah++;
                        if (field.dataset.tanggalAwal > palingAwal) palingAwal = field.dataset.tanggalAwal;
                    }
                }
                tanggal.min = palingAwal;
                status.textContent = `${jumlah} siswa diisi`;
                aksi.disabled = jumlah === 0;
            };
            kolom.forEach(({ field }, i) => {
                field.addEventListener('input', refresh);
                field.addEventListener('keydown', (event) => {
                    if (event.key !== 'Enter' || event.isComposing) return;
                    event.preventDefault();
                    kolom[i + (event.shiftKey ? -1 : 1)]?.field.focus();
                });
            });
            kolektif.addEventListener('submit', () => { mengirim = true; });
            window.addEventListener('beforeunload', (event) => {
                if (mengirim || jumlah === 0) return;
                event.preventDefault();
                event.returnValue = '';
            });
            window.addEventListener('pageshow', () => { mengirim = false; refresh(); });
            refresh();
        })();
    </script>
@endpush
