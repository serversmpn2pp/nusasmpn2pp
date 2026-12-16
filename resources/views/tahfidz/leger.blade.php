@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Leger Nilai Tahfidz - NUSA')
@include('tahfidz._assets')

@section('content')
    <div class="tf-page">
        <div class="page-header">
            <div><p class="eyebrow">Akademik / Penilaian</p><h1 class="page-title">Leger Nilai Tahfidz</h1></div>
        </div>
        @include('tahfidz._rapor-nav')
        @include('tahfidz._pesan')

        @if (! $kelompok)
            <p class="empty-state">Belum ada kelompok Tahfidz yang dapat ditampilkan.</p>
        @else
            @include('tahfidz._filter-rapor-kelompok', ['aksi' => route('tahfidz.rapor.leger')])
            <section class="tf-surface tf-leger" aria-labelledby="tf-leger-kelompok">
                <header class="tf-band tf-rapor-band">
                    <div>
                        <h2 id="tf-leger-kelompok">{{ $kelompok->nama }}</h2>
                        <p class="person-meta">{{ $kelompok->tahunPelajaran->nama }} &middot; {{ $kelompok->pembimbing->nama_lengkap }} &middot; {{ $baris->count() }} siswa</p>
                    </div>
                    <a href="{{ route('tahfidz.rapor.leger.excel', $kelompok) }}" class="button button-primary"><i data-lucide="download" aria-hidden="true"></i> Ekspor Excel</a>
                </header>

                @if ($baris->isEmpty())
                    <p class="empty-state">Belum ada anggota pada kelompok ini.</p>
                @else
                    @include('tahfidz._leger-tabel', ['perTingkat' => false])
                @endif
            </section>
        @endif
    </div>
@endsection
