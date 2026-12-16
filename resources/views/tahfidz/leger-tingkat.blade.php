@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Leger Tahfidz per Tingkat - NUSA')
@include('tahfidz._assets')

@section('content')
    <div class="tf-page">
        <div class="page-header">
            <div><p class="eyebrow">Akademik / Penilaian</p><h1 class="page-title">Leger Tahfidz per Tingkat</h1></div>
        </div>
        @include('tahfidz._rapor-nav')
        @include('tahfidz._pesan')

        @if (! $tahunDipilih)
            <p class="empty-state">Belum ada tahun pelajaran yang dapat ditampilkan.</p>
        @else
            <form method="GET" action="{{ route('tahfidz.rapor.leger.tingkat') }}" class="feature-filter tf-filters tf-leger-tingkat-filter">
                <div class="field">
                    <label for="tf-leger-tahun">Tahun pelajaran</label>
                    <select id="tf-leger-tahun" name="tahun" class="select">
                        @foreach ($tahun as $item)
                            <option value="{{ $item->id }}" @selected($item->id === $tahunDipilih->id)>{{ $item->nama }}{{ $item->aktif ? ' (aktif)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="tf-leger-tingkat">Tingkat</label>
                    <select id="tf-leger-tingkat" name="tingkat" class="select">
                        @foreach ([7, 8, 9] as $pilihan)
                            <option value="{{ $pilihan }}" @selected($tingkat === $pilihan)>Tingkat {{ $pilihan }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="button button-muted" type="submit">Tampilkan</button>
            </form>

            <section class="tf-surface tf-leger tf-leger-tingkat" aria-labelledby="tf-leger-judul">
                <header class="tf-band tf-rapor-band">
                    <div>
                        <h2 id="tf-leger-judul">Tingkat {{ $tingkat }}</h2>
                        <p class="person-meta">{{ $tahunDipilih->nama }} &middot; {{ $baris->pluck('anggota.kelompok_tahfidz_id')->unique()->count() }} kelompok &middot; {{ $baris->count() }} siswa</p>
                    </div>
                    <a href="{{ route('tahfidz.rapor.leger.tingkat.excel', ['tahun' => $tahunDipilih->id, 'tingkat' => $tingkat]) }}" class="button button-primary"><i data-lucide="download" aria-hidden="true"></i> Ekspor Excel</a>
                </header>

                @if ($baris->isEmpty())
                    <p class="empty-state">Belum ada anggota Tahfidz di tingkat ini.</p>
                @else
                    @php($teratas = $baris->whereStrict('peringkat', 1))
                    @if ($teratas->isNotEmpty())
                        <dl class="tf-leger-puncak">
                            <div><dt>Peringkat pertama</dt><dd>{{ $teratas->count() === 1 ? $teratas->first()['anggota']->siswa->nama_lengkap : $teratas->count().' siswa (seri)' }}</dd></div>
                            <div><dt>Nilai tertinggi</dt><dd>{{ number_format($teratas->first()['nilai_akhir'], 2, ',', '') }}</dd></div>
                            <div><dt>Siswa berperingkat</dt><dd>{{ $baris->whereNotNull('peringkat')->count() }} dari {{ $baris->count() }}</dd></div>
                        </dl>
                    @else
                        <p class="tf-leger-belum-peringkat">Belum ada nilai akhir yang bisa diperingkat.</p>
                    @endif
                    @include('tahfidz._leger-tabel', ['perTingkat' => true])
                @endif
            </section>
        @endif
    </div>
@endsection
