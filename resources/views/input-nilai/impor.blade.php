@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Impor Nilai Excel - NUSA')

@section('content')
    @include('input-nilai._impor-styles')
    @php($parameter = ['guru_mata_pelajaran_id' => $penugasan->id, 'semester' => $semester])
    <div class="page-header">
        <div><p class="eyebrow">Penilaian</p><h1 class="page-title">Impor nilai Excel</h1></div>
        <div class="actions">
            <a href="{{ route('input-nilai.kolektif', $kembali) }}" class="button button-muted">
                <i data-lucide="arrow-left" aria-hidden="true"></i> Input nilai
            </a>
            <a href="{{ route('input-nilai.kolektif.export', $parameter) }}" class="button button-muted">
                <i data-lucide="download" aria-hidden="true"></i> Ekspor Excel
            </a>
        </div>
    </div>

    @include('input-nilai._impor-konteks')

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="panel panel-pad" aria-label="Unggah nilai Excel">
        <form action="{{ route('input-nilai.impor.unggah', $parameter) }}" method="POST" enctype="multipart/form-data" class="nilai-impor-upload">
            @csrf
            <div class="field">
                <label for="berkas_excel">File Excel ekspor NUSA</label>
                <input id="berkas_excel" name="berkas_excel" type="file" class="input" aria-describedby="nilai-impor-batas"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                <span class="help-text" id="nilai-impor-batas">.xlsx &middot; maksimal 5 MB</span>
            </div>
            <button type="submit" class="button button-primary">
                <i data-lucide="eye" aria-hidden="true"></i> Pratinjau impor
            </button>
        </form>
        <p class="help-text nilai-impor-catatan">Sel kosong tidak menghapus nilai. Nilai akhir, bobot, dan komponen terkunci tidak diimpor.</p>
    </section>
@endsection
