@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Remedial STS - NUSA')

@section('content')
    @include('input-nilai._remedial-styles')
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
        @include('input-nilai._remedial-kolektif', [
            'kolomRemedial' => 'nilai_remedial_sts',
            'labelNilaiDipakai' => 'Nilai STS dipakai',
            'tanggalMinimal' => $konteks['jadwal']?->tanggal->toDateString(),
            'tujuanKolektif' => route('input-nilai.remedial-sts.kolektif', $komponen),
            'tujuanMuatUlang' => route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']),
        ])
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

@include('input-nilai._remedial-scripts')
