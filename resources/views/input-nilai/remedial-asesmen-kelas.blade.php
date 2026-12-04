@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Remedial Asesmen Kelas CBT - NUSA')

@section('content')
    @include('input-nilai._remedial-styles')
    @php
        $guru = $komponen->guruMataPelajaran;
        $angka = fn ($nilai) => $nilai === null ? '-' : number_format((float) $nilai, 2, ',', '');
        $labelSumber = fn ($sumber) => $sumber === 'cbt' ? 'CBT terverifikasi' : 'Sumber belum terverifikasi';
        $urlKolektif = route('input-nilai.kolektif', [
            'tahun_pelajaran_id' => $guru->tahun_pelajaran_id,
            'kelas_id' => $guru->kelas_id,
            'guru_mata_pelajaran_id' => $guru->id,
            'semester' => $komponen->semester,
            'komponen' => [$komponen->id],
        ]);
    @endphp
    <div class="page-header">
        <div>
            <p class="eyebrow">Penilaian</p>
            <h1 class="page-title">Remedial Asesmen Kelas CBT</h1>
            <p class="page-subtitle">{{ $komponen->nama }} &middot; {{ $guru->mataPelajaran->nama }} &middot; {{ $guru->kelas->nama }} &middot; {{ $guru->tahunPelajaran->nama }} &middot; {{ ucfirst($komponen->semester) }}</p>
        </div>
        <div class="actions">
            <a href="{{ $urlKolektif }}" class="button button-muted">
                <i data-lucide="arrow-left" aria-hidden="true"></i> Input nilai
            </a>
        </div>
    </div>

    @if (session('berhasil'))
        <div class="alert" role="status">{{ session('berhasil') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @if ($konteks['alasan'] !== null)
        <div class="alert" role="status">{{ $konteks['alasan'] }}</div>
    @endif

    @if (isset($konteks['tautan']))
        @include('input-nilai._remedial-kolektif', [
            'kolomRemedial' => 'nilai_remedial_asesmen_kelas',
            'labelNilaiAwal' => 'Nilai awal',
            'labelNilaiDipakai' => 'Nilai dipakai',
            'tanggalMinimal' => $konteks['tautan']->ujianCbt->tanggal_selesai?->toDateString(),
            'tujuanKolektif' => route('input-nilai.remedial-asesmen-kelas.store', $komponen),
            'tujuanMuatUlang' => route('input-nilai.remedial-asesmen-kelas.index', $komponen),
            'tautanRiwayat' => fn ($anggotaId) => route('input-nilai.remedial-asesmen-kelas.index', [$komponen, 'anggota_id' => $anggotaId]).'#riwayat-remedial',
        ])
    @endif

    @if ($dipilih && $riwayat?->isNotEmpty())
        <section class="panel remedial-section" id="riwayat-remedial" aria-labelledby="judul-riwayat-remedial">
            <div class="panel-pad"><h2 id="judul-riwayat-remedial">Riwayat remedial: {{ $dipilih['anggota']->siswa->nama_lengkap }}</h2></div>
            <div class="table-wrap" role="region" aria-label="Riwayat perubahan remedial" tabindex="0">
                <table class="employee-table placement-table remedial-table remedial-riwayat">
                    <thead><tr><th scope="col">Pencatatan</th><th scope="col">Tanggal remedial</th><th scope="col">Nilai CBT</th><th scope="col">Remedial</th><th scope="col">Nilai dipakai</th><th scope="col">Alasan</th></tr></thead>
                    <tbody>
                        @foreach ($riwayat as $item)
                            <tr>
                                <td data-label="Pencatatan"><strong>{{ $item->dicatatOleh?->nama ?? '-' }}</strong><p class="person-meta">{{ $item->created_at->format('d/m/Y H:i') }}</p></td>
                                <td data-label="Tanggal remedial">{{ $item->tanggal_remedial?->format('d/m/Y') ?? '-' }}</td>
                                <td data-label="Nilai CBT">{{ $angka($item->nilai_cbt) }}</td>
                                <td data-label="Remedial">{{ $item->nilai_remedial === null ? 'Dibatalkan' : $angka($item->nilai_remedial) }}</td>
                                <td data-label="Nilai dipakai">{{ $angka($item->nilai_dipakai) }}</td>
                                <td data-label="Alasan">{{ $item->alasan }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $riwayat->links() }}
            @if ($dipilih['boleh'] && $dipilih['nilai']->nilai_remedial_asesmen_kelas !== null)
                <div class="panel-pad">
                    <details class="remedial-batal" @if ($errors->has('alasan') || $errors->has('remedial')) open @endif>
                        <summary>Batalkan remedial dan gunakan nilai CBT</summary>
                        <form method="POST" action="{{ route('input-nilai.remedial-asesmen-kelas.batalkan', [$komponen, $dipilih['anggota']->id]) }}" class="remedial-form">
                            @csrf
                            <input type="hidden" name="sidik" value="{{ $dipilih['sidik'] }}">
                            <div class="field">
                                <label for="alasan_batal_remedial">Alasan pembatalan</label>
                                <textarea id="alasan_batal_remedial" name="alasan" class="input" rows="2" maxlength="500" required>{{ old('alasan') }}</textarea>
                            </div>
                            <button type="submit" class="button button-danger"><i data-lucide="undo-2" aria-hidden="true"></i> Batalkan remedial</button>
                        </form>
                    </details>
                </div>
            @endif
        </section>
    @endif
@endsection

@include('input-nilai._remedial-scripts')
