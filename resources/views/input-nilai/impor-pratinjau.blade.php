@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Pratinjau Impor Nilai - NUSA')

@section('content')
    @include('input-nilai._impor-styles')
    @php
        $siapSimpan = $pratinjau['jumlahKesalahan'] === 0 && $perubahan->total() > 0;
        $tampilNilai = fn ($nilai) => $nilai === null ? '-' : str_replace('.', ',', $nilai);
    @endphp
    <div class="page-header">
        <div><p class="eyebrow">Penilaian</p><h1 class="page-title">Pratinjau impor nilai</h1></div>
        <div class="actions">
            <a href="{{ route('input-nilai.impor.create', ['guru_mata_pelajaran_id' => $penugasan->id, 'semester' => $semester]) }}" class="button button-muted">
                <i data-lucide="arrow-left" aria-hidden="true"></i> Pilih file lain
            </a>
            <form method="POST" action="{{ route('input-nilai.impor.konfirmasi', $token) }}">
                @csrf
                <button type="submit" class="button button-primary" @disabled(! $siapSimpan)>
                    <i data-lucide="save" aria-hidden="true"></i> Simpan sebagai draf
                </button>
            </form>
        </div>
    </div>

    @include('input-nilai._impor-konteks')
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <p class="nilai-impor-file"><span class="help-text">File:</span> {{ $pratinjau['nama_berkas'] }}</p>
    <dl class="nilai-impor-metrik" aria-label="Ringkasan impor">
        <div><dt>Nilai baru</dt><dd>{{ $baru }}</dd></div>
        <div><dt>Nilai diperbarui</dt><dd>{{ $perubahan->total() - $baru }}</dd></div>
        <div><dt>Kesalahan</dt><dd>{{ $pratinjau['jumlahKesalahan'] }}</dd></div>
    </dl>

    @if ($pratinjau['jumlahKesalahan'] > 0)
        <section class="alert alert-danger nilai-impor-problem" aria-label="Kesalahan Excel">
            <strong>Belum bisa disimpan. Periksa kesalahan pada file Excel.</strong>
            <ul>
                @foreach ($pratinjau['kesalahan'] as $masalah)
                    <li><strong>{{ $masalah['lokasi'] }}:</strong> {{ $masalah['pesan'] }}</li>
                @endforeach
            </ul>
            @if ($pratinjau['jumlahKesalahan'] > count($pratinjau['kesalahan']))
                <p>{{ $pratinjau['jumlahKesalahan'] - count($pratinjau['kesalahan']) }} kesalahan lainnya.</p>
            @endif
        </section>
    @endif

    @if ($perubahan->isEmpty())
        <div class="panel panel-pad empty-state">Tidak ada perubahan nilai yang dapat diimpor.</div>
    @else
        <section class="panel nilai-impor-perubahan" id="perubahan-nilai" aria-label="Nilai yang akan disimpan">
            <div class="table-wrap" tabindex="0" role="region" aria-label="Rincian perubahan nilai">
                <table class="employee-table placement-table nilai-impor-tabel">
                    <thead><tr><th scope="col">Sel Excel</th><th scope="col">Siswa</th><th scope="col">Komponen</th><th scope="col">Nilai di NUSA</th><th scope="col">Nilai dari Excel</th></tr></thead>
                    <tbody>
                        @foreach ($perubahan as $sel)
                            <tr>
                                <td data-label="Sel Excel">{{ $sel['alamat'] }}</td>
                                <td data-label="Siswa">{{ $sel['nama_siswa'] }}</td>
                                <td data-label="Komponen">{{ $sel['nama_komponen'] }}</td>
                                <td data-label="Nilai di NUSA" class="nilai-impor-skor">{{ $tampilNilai($sel['nilai_awal']) }}</td>
                                <td data-label="Nilai dari Excel" class="nilai-impor-skor"><strong>{{ $tampilNilai($sel['nilai']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $perubahan->fragment('perubahan-nilai')->links() }}
        </section>
    @endif
@endsection
