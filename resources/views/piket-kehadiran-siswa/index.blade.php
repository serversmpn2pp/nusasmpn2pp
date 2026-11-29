@extends('layouts.app')
@section('admin-module', 'kehadiran')

@section('title', 'Piket Kehadiran Siswa - NUSA')

@section('content')
    <style>
        .attendance-form { min-width:260px; }
        .attendance-form summary { color:var(--primary); font-weight:900; cursor:pointer; }
        .attendance-form[open] summary { margin-bottom:10px; }
        .attendance-form-fields { display:grid; gap:8px; }
        .attendance-form-fields textarea { min-height:70px; }
        .picket-evidence { display:grid; gap:4px; min-width:160px; margin-bottom:8px; font-size:13px; overflow-wrap:anywhere; }
        .picket-evidence small { color:var(--muted); }
        .picket-lock-reason { display:block; max-width:280px; color:var(--muted); font-size:13px; overflow-wrap:anywhere; }
        .picket-desktop .table-wrap { contain:inline-size layout paint; }
        .picket-desktop .employee-table { min-width:1080px; table-layout:fixed; }
        .picket-desktop :is(th,td):nth-child(1) { width:48px; }
        .picket-desktop :is(th,td):nth-child(2) { width:200px; }
        .picket-desktop :is(th,td):nth-child(3) { width:92px; }
        .picket-desktop :is(th,td):nth-child(4) { width:88px; }
        .picket-desktop :is(th,td):nth-child(6) { width:300px; }
        .picket-desktop .badge { white-space:nowrap; }
        .picket-mobile-list { display:none; }
        .picket-mobile-list .mobile-card { background:var(--panel,#fff); border:1px solid var(--line); border-radius:6px; padding:14px; min-width:0; }
        .picket-mobile-list .mobile-card-head { display:flex; justify-content:space-between; align-items:flex-start; gap:10px; }
        .picket-mobile-list .mobile-card-head > div { min-width:0; }
        .picket-mobile-list .mobile-card-head .badge { flex:none; width:fit-content; white-space:nowrap; }
        @media(max-width:820px){ .picket-desktop { display:none; } .picket-mobile-list { display:grid; gap:12px; } }
    </style>

    <div class="page-header">
        <div><p class="eyebrow">Tugas Guru Piket</p><h1 class="page-title">Kehadiran Siswa Hari Ini</h1><p class="page-subtitle">{{ now()->locale('id')->translatedFormat('l, d F Y') }} &middot; {{ $tahunPelajaranAktif->nama }}</p></div>
        <a href="{{ route('jadwal-piket-saya.index') }}" class="button button-muted">Jadwal piket saya</a>
    </div>

    @if (session('berhasil'))<div class="alert">{{ session('berhasil') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><strong>Catatan belum dapat disimpan.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="stats-grid">
        <div class="panel stat"><p class="stat-label">Siswa dipantau</p><p class="stat-value">{{ $ringkasan['total'] }}</p></div>
        <div class="panel stat active"><p class="stat-label">Hadir</p><p class="stat-value">{{ $ringkasan['hadir'] }}</p></div>
        <div class="panel stat inactive"><p class="stat-label">Sakit</p><p class="stat-value">{{ $ringkasan['sakit'] }}</p></div>
        <div class="panel stat"><p class="stat-label">Izin</p><p class="stat-value">{{ $ringkasan['izin'] }}</p></div>
        <div class="panel stat inactive"><p class="stat-label">Belum scan</p><p class="stat-value">{{ $ringkasan['belum_scan'] }}</p></div>
    </div>

    <form action="{{ route('piket-kehadiran-siswa.index') }}" method="GET" class="feature-filter panel panel-pad" style="margin-bottom:18px;" data-auto-filter>
        <div class="filter-grid">
            <div class="field"><label for="kelas_id">Kelas</label><select id="kelas_id" name="kelas_id" class="select" data-auto-submit><option value="">Semua kelas</option>@foreach ($kelas as $item)<option value="{{ $item->id }}" @selected((int) $kelasId === (int) $item->id)>{{ $item->nama }}</option>@endforeach</select></div>
            <div class="field"><label for="status">Status</label><select id="status" name="status" class="select" data-auto-submit><option value="semua" @selected($status === 'semua')>Semua status</option><option value="belum_scan" @selected($status === 'belum_scan')>Belum scan</option><option value="hadir" @selected($status === 'hadir')>Hadir</option><option value="sakit" @selected($status === 'sakit')>Sakit</option><option value="izin" @selected($status === 'izin')>Izin</option><option value="alfa" @selected($status === 'alfa')>Alfa</option></select></div>
            <div class="field"><label for="cari">Cari siswa</label><input id="cari" name="cari" class="input" value="{{ $cari }}" placeholder="Nama, NIS, atau NISN"></div>
            <div class="actions"><button type="submit" class="button button-primary">Cari</button><a href="{{ route('piket-kehadiran-siswa.index') }}" class="button button-muted">Reset</a></div>
        </div>
    </form>

    <section class="panel picket-desktop">
        <div class="table-wrap"><table class="employee-table"><thead><tr><th>No.</th><th>Siswa</th><th>Kelas</th><th>Status hari ini</th><th>Keterangan</th><th>Aksi piket</th></tr></thead><tbody>
            @forelse ($anggotaKelas as $anggota)
                @php
                    $absensi = $absensiPerSiswa->get($anggota->siswa_id);
                    $statusHariIni = $absensi?->status_kehadiran ?? 'belum_scan';
                    $labelStatus = $absensi?->labelHadirManualTanpaJam() ?? (['belum_scan'=>'Belum scan','hadir'=>'Hadir','sakit'=>'Sakit','izin'=>'Izin','alfa'=>'Alfa'][$statusHariIni] ?? ucfirst($statusHariIni));
                    $kelasBadge = match($statusHariIni){'hadir'=>'badge-active','sakit','izin'=>'badge-warning','alfa'=>'badge-danger',default=>'badge-muted'};
                    $rincianPiket = $rincianPerSiswa->get($anggota->siswa_id);
                    $bolehDicatat = $rincianPiket['dapat_dicatat'];
                @endphp
                <tr>
                    <td>{{ $anggotaKelas->firstItem() + $loop->index }}</td>
                    <td><p class="person-name">{{ $anggota->siswa?->nama_lengkap }}</p><p class="person-meta">NISN {{ $anggota->siswa?->nisn ?: '-' }}</p></td>
                    <td>{{ $anggota->kelas?->nama }}</td>
                    <td><span class="badge {{ $kelasBadge }}">{{ $labelStatus }}</span></td>
                    <td>@include('piket-kehadiran-siswa._rincian'){{ $absensi?->catatanKehadiran() ?: '-' }}</td>
                    <td>
                        @if ($bolehDicatat)
                            @include('piket-kehadiran-siswa._form-kehadiran')
                        @else
                            <span class="picket-lock-reason">{{ $rincianPiket['alasan_terkunci'] }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">Tidak ada siswa sesuai filter.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="picket-mobile-list">
        @forelse ($anggotaKelas as $anggota)
            @php
                $absensi = $absensiPerSiswa->get($anggota->siswa_id);
                $statusHariIni = $absensi?->status_kehadiran ?? 'belum_scan';
                $labelStatus = $absensi?->labelHadirManualTanpaJam() ?? (['belum_scan'=>'Belum scan','hadir'=>'Hadir','sakit'=>'Sakit','izin'=>'Izin','alfa'=>'Alfa'][$statusHariIni] ?? ucfirst($statusHariIni));
                $kelasBadge = match($statusHariIni){'hadir'=>'badge-active','sakit','izin'=>'badge-warning','alfa'=>'badge-danger',default=>'badge-muted'};
                $rincianPiket = $rincianPerSiswa->get($anggota->siswa_id);
                $bolehDicatat = $rincianPiket['dapat_dicatat'];
            @endphp
            <article class="mobile-card">
                <div class="mobile-card-head"><div><p class="person-name">{{ $anggota->siswa?->nama_lengkap }}</p><p class="person-meta">{{ $anggota->kelas?->nama }} &middot; NISN {{ $anggota->siswa?->nisn ?: '-' }}</p></div><span class="badge {{ $kelasBadge }}">{{ $labelStatus }}</span></div>
                @include('piket-kehadiran-siswa._rincian')
                @if($absensi?->catatanKehadiran())<p class="help-text" style="margin-top:10px;">{{ $absensi->catatanKehadiran() }}</p>@endif
                @if($bolehDicatat)
                    @include('piket-kehadiran-siswa._form-kehadiran')
                @else
                    <p class="picket-lock-reason">{{ $rincianPiket['alasan_terkunci'] }}</p>
                @endif
            </article>
        @empty
            <div class="panel empty-state">Tidak ada siswa sesuai filter.</div>
        @endforelse
    </section>

    @if ($anggotaKelas->hasPages())
        <nav class="pagination-simple"><div>Halaman {{ $anggotaKelas->currentPage() }} dari {{ $anggotaKelas->lastPage() }}</div><div class="actions">@if($anggotaKelas->onFirstPage())<span class="button button-muted" aria-disabled="true">Sebelumnya</span>@else<a href="{{ $anggotaKelas->previousPageUrl() }}" class="button button-muted">Sebelumnya</a>@endif @if($anggotaKelas->hasMorePages())<a href="{{ $anggotaKelas->nextPageUrl() }}" class="button button-muted">Berikutnya</a>@else<span class="button button-muted" aria-disabled="true">Berikutnya</span>@endif</div></nav>
    @endif

    <script>
        document.querySelectorAll('[data-auto-submit]').forEach(element => element.addEventListener('change', () => element.form.submit()));
        document.querySelectorAll('[data-hadir-manual]').forEach(form => {
            const status = form.querySelector('[name="status_kehadiran"]');
            const alasan = form.querySelector('[data-alasan-manual]');
            const pilihan = alasan.querySelector('[name="alasan_hadir_manual"]');
            const statusManual = form.querySelector('[data-status-masuk-manual]');
            const pilihanStatusManual = statusManual.querySelector('select');
            const gangguan = form.querySelector('[data-jam-gangguan]');
            const jam = gangguan.querySelector('input');
            const catatan = form.querySelector('[name="catatan"]');
            const labelOpsional = form.querySelector('[data-catatan-opsional]');
            const sync = () => {
                alasan.hidden = status.value !== 'hadir'; pilihan.disabled = alasan.hidden; pilihan.required = !alasan.hidden;
                gangguan.hidden = alasan.hidden || pilihan.value !== 'scan_bermasalah';
                jam.disabled = gangguan.hidden; jam.required = !gangguan.hidden;
                statusManual.hidden = alasan.hidden || pilihan.value === 'scan_bermasalah';
                pilihanStatusManual.disabled = statusManual.hidden;
                pilihanStatusManual.required = !statusManual.hidden;
                form.querySelector('[data-info-verifikasi]').hidden = gangguan.hidden;
                const opsional = !statusManual.hidden && !!pilihan.value;
                catatan.required = !opsional;
                catatan.minLength = opsional ? 0 : 3;
                labelOpsional.hidden = !opsional;
            };
            status.addEventListener('change', sync); pilihan.addEventListener('change', sync); sync();
        });
    </script>
@endsection
