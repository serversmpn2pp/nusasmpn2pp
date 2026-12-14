@extends('layouts.app')
@section('admin-module', 'ujian-asesmen')

@section('title', ($mode === 'hasil' ? 'Nilai & Hasil Ujian Terpusat' : 'Pelaksanaan Ujian Terpusat').' - NUSA')

@section('content')
    <style>
        .execution-hero { display:grid; grid-template-columns:minmax(0,1.5fr) minmax(260px,.6fr); overflow:hidden; background:var(--primary); color:#fff; }
        .execution-hero-main,.execution-hero-side { padding:22px 24px; }
        .execution-hero-side { border-left:1px solid rgba(255,255,255,.18); background:rgba(255,255,255,.08); }
        .execution-hero h2 { margin:0; color:#fff; font-size:1.45rem; }
        .execution-hero p { margin:7px 0 0; color:rgba(255,255,255,.82); }
        .execution-flow { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; margin:0 0 22px; }
        .execution-flow-item { display:grid; grid-template-columns:34px minmax(0,1fr); gap:10px; align-items:center; min-height:68px; padding:12px; border:1px solid var(--line); border-left:4px solid var(--primary); border-radius:7px; background:#fff; }
        .execution-flow-number { display:grid; width:34px; height:34px; margin:0; place-items:center; align-self:center; border-radius:50%; background:var(--primary-soft); color:var(--primary-dark); font-size:.78rem; font-weight:900; line-height:1; }
        .execution-flow-item > div > strong,.execution-flow-item > div > span { display:block; }
        .execution-flow-item > div > span { margin-top:2px; color:var(--muted); font-size:.76rem; font-weight:650; }
        .execution-list { display:grid; gap:12px; }
        .execution-session-divider { display:flex; align-items:center; justify-content:space-between; gap:16px; margin-top:12px; padding:11px 14px; border:1px solid #c7d9e8; border-left:4px solid var(--primary); border-radius:7px; background:#eaf2f8; }
        .execution-session-divider:first-child { margin-top:0; }
        .execution-session-copy strong,.execution-session-copy span { display:block; }
        .execution-session-copy strong { color:var(--primary-dark); font-size:.92rem; }
        .execution-session-copy span { margin-top:2px; color:#50667b; font-size:.76rem; font-weight:650; }
        .execution-session-time { flex:0 0 auto; padding:6px 10px; border:1px solid #b8cede; border-radius:6px; background:#fff; color:var(--primary-dark); font-size:.8rem; font-weight:850; }
        .execution-summary { grid-template-columns:repeat(4,minmax(0,1fr)); }
        .execution-card { overflow:hidden; padding:0; border-left:5px solid #94a3b8; box-shadow:0 3px 10px rgba(15,52,96,.07); }
        .execution-card.is-needs-setup { border-left-color:#d89a00; }
        .execution-card.is-ready { border-left-color:#2563a8; }
        .execution-card.is-running { border-left-color:#0f8a83; }
        .execution-card.is-complete { border-left-color:#27864b; }
        .execution-card-head { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:16px; align-items:start; padding:18px 20px; border-bottom:1px solid var(--line); }
        .execution-card.is-needs-setup .execution-card-head { background:#fff9e8; }
        .execution-card.is-ready .execution-card-head { background:#eef5fb; }
        .execution-card.is-running .execution-card-head { background:#eaf8f6; }
        .execution-card.is-complete .execution-card-head { background:#edf8f0; }
        .execution-card-title { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
        .execution-card-title h2 { margin:0; font-size:1.08rem; }
        .execution-status-badge.is-running { background:#d6f1ed; color:#116b66; }
        .execution-status-badge.is-complete { background:#dff1e5; color:#1f6d3b; }
        .execution-meta { margin:6px 0 0; color:var(--muted); font-size:.82rem; font-weight:650; }
        .execution-token { min-width:128px; text-align:right; }
        .execution-token span,.execution-token strong { display:block; }
        .execution-token span { color:var(--muted); font-size:.7rem; font-weight:750; text-transform:uppercase; }
        .execution-token strong { margin-top:2px; color:var(--primary-dark); font-size:1.2rem; }
        .execution-card-body { padding:18px 20px; }
        .execution-card-stats { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:10px; }
        .execution-stat { min-width:0; padding:10px 12px 11px; border:1px solid var(--line); border-top:3px solid #94a3b8; border-radius:7px; background:#f8fafc; }
        .execution-stat.is-question { border-top-color:#315f91; background:#f3f7fb; }
        .execution-stat.is-participant { border-top-color:#4f7f70; background:#f3f8f6; }
        .execution-stat.is-pending { border-top-color:#d09a1d; background:#fffaf0; }
        .execution-stat.is-progress { border-top-color:#168a9b; background:#eef9fa; }
        .execution-stat.is-complete { border-top-color:#3d8a59; background:#f1f8f3; }
        .execution-stat.is-review { border-top-color:#b7791f; background:#fff8eb; }
        .execution-stat.is-score { border-top-color:#536fa8; background:#f1f4fa; }
        .execution-stat strong,.execution-stat span { display:block; }
        .execution-stat strong { color:var(--primary-dark); font-size:1.12rem; }
        .execution-stat span { margin-top:2px; color:var(--muted); font-size:.72rem; font-weight:700; }
        .execution-actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; }
        .supervisor-details { margin-top:16px; border-top:1px solid var(--line); padding-top:14px; }
        .supervisor-details > summary { padding:11px 13px; border:1px solid #c8d8e6; border-radius:7px; background:#f4f8fb; cursor:pointer; color:var(--primary-dark); font-weight:800; list-style:none; }
        .supervisor-details > summary::-webkit-details-marker { display:none; }
        .supervisor-details[open] > summary { border-color:#9ebbd3; background:#eaf3fa; }
        .supervisor-summary { display:flex; align-items:center; justify-content:space-between; gap:12px; }
        .supervisor-summary > .help-text { display:inline-flex; align-items:center; gap:9px; color:var(--primary-dark); font-weight:800; }
        .supervisor-summary > .help-text::after { content:'›'; font-size:1.12rem; line-height:1; transform:rotate(90deg); transition:transform .18s ease; }
        .supervisor-details[open] .supervisor-summary > .help-text::after { transform:rotate(-90deg); }
        .supervisor-summary-copy { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
        .supervisor-batch-intro { display:flex; align-items:center; justify-content:space-between; gap:14px; margin-top:12px; padding:11px 13px; border:1px solid #bfdbfe; border-left:4px solid var(--primary); border-radius:7px; background:#eff6ff; }
        .supervisor-batch-intro p { margin:0; color:#36516c; font-size:.78rem; line-height:1.45; }
        .supervisor-grid { display:grid; gap:10px; margin-top:12px; }
        .supervisor-entry { display:grid; gap:8px; }
        .supervisor-row { display:grid; grid-template-columns:minmax(130px,.6fr) minmax(180px,1fr) minmax(180px,1fr) minmax(180px,.8fr) auto; gap:10px; align-items:end; padding:12px; border:1px solid var(--line); border-radius:7px; background:#fff; }
        .supervisor-row.is-odd { border-color:#d5e0e9; box-shadow:inset 4px 0 0 #557fa6; }
        .supervisor-row.is-even { border-color:#c9dde6; box-shadow:inset 4px 0 0 #4c918e; background:#eef7f8; }
        .supervisor-row.is-dirty { border-color:#eab308; box-shadow:inset 4px 0 0 #eab308; background:#fffdf4; }
        .supervisor-room strong,.supervisor-room span { display:block; }
        .supervisor-room span { margin-top:3px; color:var(--muted); font-size:.74rem; }
        .supervisor-room .supervisor-dirty { display:none; margin-top:7px; color:#854d0e; font-size:.7rem; font-weight:800; }
        .supervisor-row.is-dirty .supervisor-dirty { display:block; }
        .supervisor-proof { display:flex; flex-wrap:wrap; gap:6px; margin-top:7px; }
        .proof-overview { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:0 0 18px; padding:15px 18px; }
        .proof-overview-copy strong,.proof-overview-copy span { display:block; }
        .proof-overview-copy span { margin-top:3px; color:var(--muted); font-size:.78rem; }
        .proof-overview-stats { display:flex; flex-wrap:wrap; gap:8px; }
        .supervisor-row .actions { display:grid; gap:7px; align-self:stretch; align-content:end; }
        .supervisor-row .actions .button { text-align:center; }
        .supervisor-batch-actions { position:sticky; bottom:10px; z-index:5; display:flex; align-items:center; justify-content:space-between; gap:14px; padding:12px 14px; border:1px solid #bfdbfe; border-radius:7px; background:rgba(255,255,255,.97); box-shadow:0 8px 22px rgba(15,52,96,.12); }
        .supervisor-batch-actions strong,.supervisor-batch-actions span { display:block; }
        .supervisor-batch-actions span { margin-top:2px; color:var(--muted); font-size:.72rem; }
        .supervisor-batch-unsaved { display:none; color:#854d0e !important; font-weight:800; }
        .supervisor-batch-actions.has-dirty .supervisor-batch-unsaved { display:block; }
        .assigned-supervisor { min-height:44px; padding:8px 10px; border:1px solid var(--line); border-radius:7px; background:#fff; }
        .assigned-supervisor strong,.assigned-supervisor span { display:block; }
        .assigned-supervisor span { margin-top:2px; color:var(--muted); font-size:.7rem; }
        .supervisor-replacement { padding:11px 13px; border:1px solid #eab308; border-left:4px solid var(--accent); border-radius:7px; background:#fffbeb; }
        .supervisor-replacement:not([open]) { width:max-content; max-width:100%; justify-self:start; padding:0; border:0; background:transparent; }
        .supervisor-replacement:not([open]) > summary { padding:8px 11px; border:1px solid #e6bd45; border-radius:6px; background:#fff9e8; font-size:.78rem; }
        .supervisor-replacement > summary { display:flex; align-items:center; justify-content:space-between; gap:12px; cursor:pointer; color:#713f12; font-weight:850; }
        .supervisor-replacement-copy { margin:8px 0 0; color:#854d0e; font-size:.78rem; }
        .replacement-form { display:grid; grid-template-columns:minmax(170px,.65fr) minmax(210px,1fr) minmax(230px,1.2fr) auto; gap:10px; align-items:end; margin-top:12px; }
        .replacement-history { display:grid; gap:7px; margin-top:13px; padding-top:12px; border-top:1px solid #fde68a; }
        .replacement-history h4 { margin:0; color:#713f12; font-size:.8rem; }
        .replacement-history-item { padding:9px 10px; border-radius:6px; background:rgba(255,255,255,.78); }
        .replacement-history-item strong,.replacement-history-item span { display:block; }
        .replacement-history-item span { margin-top:3px; color:#854d0e; font-size:.72rem; line-height:1.45; }
        .retake-details { margin-top:16px; border-top:1px solid var(--line); padding-top:14px; }
        .retake-details > summary { display:flex; align-items:center; justify-content:space-between; gap:12px; cursor:pointer; color:var(--primary-dark); font-weight:800; }
        .retake-shell { display:grid; gap:14px; margin-top:12px; }
        .retake-intro { margin:0; padding:11px 13px; border-left:4px solid var(--primary); background:#eef5fb; color:#36516c; font-size:.8rem; line-height:1.5; }
        .retake-manual { border:1px solid var(--line); border-radius:7px; background:#f8fafc; }
        .retake-manual > summary { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 14px; cursor:pointer; color:var(--primary-dark); font-weight:800; }
        .retake-manual[open] > summary { border-bottom:1px solid var(--line); }
        .retake-manual-form { display:grid; gap:12px; padding:14px; }
        .retake-manual-copy { margin:0; color:var(--muted); font-size:.78rem; line-height:1.5; }
        .retake-form { display:grid; gap:14px; }
        .retake-candidates { border:1px solid var(--line); border-radius:7px; overflow:hidden; }
        .retake-candidate { display:grid; grid-template-columns:32px minmax(180px,1.2fr) minmax(90px,.45fr) minmax(120px,.55fr); gap:10px; align-items:center; min-height:54px; padding:10px 12px; border-bottom:1px solid var(--line); background:#fff; }
        .retake-candidate:last-child { border-bottom:0; }
        .retake-candidate:hover { background:#f8fafc; }
        .retake-candidate input { width:18px; height:18px; margin:0; }
        .retake-candidate strong,.retake-candidate span { display:block; }
        .retake-candidate span { margin-top:2px; color:var(--muted); font-size:.72rem; }
        .retake-fields { display:grid; grid-template-columns:repeat(2,minmax(190px,1fr)); gap:12px; padding:14px; border:1px solid var(--line); border-radius:7px; background:#f8fafc; }
        .retake-fields .field.is-wide { grid-column:1 / -1; }
        .retake-form-actions { display:flex; align-items:center; justify-content:space-between; gap:12px; }
        .retake-form-actions p { margin:0; max-width:620px; color:var(--muted); font-size:.76rem; }
        .retake-scheduled { display:grid; gap:8px; padding-top:4px; }
        .retake-scheduled h4 { margin:0; font-size:.85rem; color:var(--primary-dark); }
        .retake-scheduled-row { display:grid; grid-template-columns:minmax(190px,1fr) minmax(200px,1fr) minmax(105px,.45fr) auto; gap:12px; align-items:center; padding:11px 12px; border:1px solid var(--line); border-radius:7px; background:#fff; }
        .retake-scheduled-row strong,.retake-scheduled-row span { display:block; }
        .retake-scheduled-row span { margin-top:3px; color:var(--muted); font-size:.72rem; line-height:1.4; }
        .retake-token { color:var(--primary-dark); font-size:1rem; letter-spacing:0; }
        .retake-row-actions { display:grid; gap:7px; min-width:145px; }
        .retake-row-actions .button { width:100%; text-align:center; }
        .empty-execution { padding:28px; text-align:center; color:var(--muted); }
        .central-wizard-actions { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:20px; }
        @media (max-width:1050px) { .execution-summary,.execution-flow { grid-template-columns:repeat(2,minmax(0,1fr)); } .execution-card-stats { grid-template-columns:repeat(3,minmax(0,1fr)); } .supervisor-row,.replacement-form { grid-template-columns:repeat(2,minmax(0,1fr)); } .supervisor-room,.supervisor-row .actions { grid-column:1 / -1; } .replacement-form .button { width:100%; } .retake-scheduled-row { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media (max-width:680px) { .execution-hero { grid-template-columns:1fr; } .execution-hero-side { border-top:1px solid rgba(255,255,255,.18); border-left:0; } .execution-flow,.execution-card-stats { grid-template-columns:1fr 1fr; } .execution-session-divider { align-items:flex-start; flex-direction:column; gap:8px; } .execution-card-head { grid-template-columns:1fr; } .execution-token { text-align:left; } .supervisor-row,.replacement-form { grid-template-columns:1fr; } .supervisor-room,.supervisor-row .actions { grid-column:auto; } .supervisor-row .button,.replacement-form .button { width:100%; } .supervisor-summary,.supervisor-batch-intro,.supervisor-batch-actions { align-items:stretch; flex-direction:column; } .supervisor-batch-intro .button,.supervisor-batch-actions .button { width:100%; } .supervisor-replacement:not([open]) { width:100%; justify-self:stretch; } .supervisor-replacement:not([open]) > summary { box-sizing:border-box; width:100%; } .proof-overview { align-items:flex-start; flex-direction:column; } .central-wizard-actions { align-items:stretch; flex-direction:column-reverse; } .central-wizard-actions .button { width:100%; text-align:center; } .retake-candidate { grid-template-columns:28px minmax(0,1fr); } .retake-candidate > :nth-child(n+3) { grid-column:2; } .retake-fields,.retake-scheduled-row { grid-template-columns:1fr; } .retake-fields .field.is-wide { grid-column:auto; } .retake-form-actions { align-items:stretch; flex-direction:column; } .retake-form-actions .button { width:100%; } }
        @media (max-width:480px) { .execution-summary,.execution-flow { grid-template-columns:1fr; } }
    </style>

    @php
        $halamanHasil = $mode === 'hasil';
        $judulHalaman = $halamanHasil ? 'Nilai & hasil ujian' : 'Pelaksanaan ujian';
        $subjudulHalaman = $halamanHasil
            ? ($hasilTka ? \App\Models\UjianCbt::HASIL_TKA_MANDIRI : 'Periksa jawaban, selesaikan koreksi manual, dan masukkan nilai final ke nilai siswa.')
            : 'Atur pengawas, lihat token, dan pantau peserta selama ujian berlangsung.';
    @endphp

    <div class="page-header">
        <div>
            <p class="eyebrow">Ujian Terpusat · Tahap {{ $tahapAktif }}</p>
            <h1 class="page-title">{{ $judulHalaman }}</h1>
            <p class="page-subtitle">{{ $subjudulHalaman }}</p>
        </div>
        <div class="actions"><a href="{{ route('ujian-terpusat.show', $kegiatan) }}" class="button button-muted">Ringkasan ujian</a></div>
    </div>

    @if (session('berhasil')) <div class="alert">{{ session('berhasil') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger"><strong>Ada bagian yang perlu diperbaiki.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif

    <section class="panel execution-hero">
        <div class="execution-hero-main">
            <p class="eyebrow" style="color:var(--accent);">{{ $kegiatan->jenisUjianCbt?->nama }}</p>
            <h2>{{ $kegiatan->nama }}</h2>
            <p>{{ $kegiatan->tahunPelajaran?->nama }} · Semester {{ ucfirst($kegiatan->semester) }} · {{ $kegiatan->labelPeriode() }}</p>
        </div>
        <div class="execution-hero-side"><strong>{{ $ringkasan['paket_siap'] }} paket siap</strong><p>{{ $ringkasan['peserta'] }} peserta tersinkron ke ruang ujian</p></div>
    </section>

    @include('ujian-terpusat.partials.alur')

    <div class="stats-grid execution-summary">
        @if ($halamanHasil)
            <div class="panel stat active"><p class="stat-label">Selesai mengerjakan</p><p class="stat-value">{{ $ringkasan['selesai'] }}</p></div>
            <div class="panel stat warning"><p class="stat-label">Perlu koreksi manual</p><p class="stat-value">{{ $ringkasan['perlu_manual'] }}</p></div>
            @if ($hasilTka)
                <div class="panel stat"><p class="stat-label">Paket dipublikasikan</p><p class="stat-value">{{ $ringkasan['paket_terbit'] }}</p></div>
            @else
                <div class="panel stat"><p class="stat-label">Nilai sudah dimasukkan</p><p class="stat-value">{{ $ringkasan['nilai_diterapkan'] }}</p></div>
            @endif
            <div class="panel stat"><p class="stat-label">Total peserta</p><p class="stat-value">{{ $ringkasan['peserta'] }}</p></div>
        @else
            <div class="panel stat"><p class="stat-label">Belum mulai</p><p class="stat-value">{{ $ringkasan['belum_mulai'] }}</p></div>
            <div class="panel stat warning"><p class="stat-label">Sedang mengerjakan</p><p class="stat-value">{{ $ringkasan['sedang'] }}</p></div>
            <div class="panel stat active"><p class="stat-label">Selesai mengerjakan</p><p class="stat-value">{{ $ringkasan['selesai'] }}</p></div>
            <div class="panel stat"><p class="stat-label">Total peserta</p><p class="stat-value">{{ $ringkasan['peserta'] }}</p></div>
        @endif
    </div>

    @if (! $halamanHasil)
        <section class="panel proof-overview">
            <div class="proof-overview-copy"><strong>Kelengkapan bukti ruang</strong><span>Pengawas mengunggah foto daftar hadir dan berita acara dari Tugas Pengawas Saya.</span></div>
            <div class="proof-overview-stats">
                <span class="badge badge-active">{{ $ringkasan['bukti_valid'] }} valid</span>
                <span class="badge badge-warning">{{ $ringkasan['bukti_menunggu'] }} menunggu</span>
                <span class="badge badge-muted">{{ $ringkasan['bukti_belum_lengkap'] }} perlu tindakan</span>
            </div>
        </section>
    @endif

    <div class="execution-flow" aria-label="Alur {{ strtolower($judulHalaman) }}">
        @if ($halamanHasil)
            <div class="execution-flow-item"><span class="execution-flow-number">1</span><div><strong>Periksa jawaban</strong><span>Jawaban objektif dikoreksi otomatis oleh NUSA.</span></div></div>
            <div class="execution-flow-item"><span class="execution-flow-number">2</span><div><strong>Selesaikan uraian</strong><span>Guru memeriksa jawaban yang memerlukan koreksi manual.</span></div></div>
            @if ($hasilTka)
                <div class="execution-flow-item"><span class="execution-flow-number">3</span><div><strong>Publikasikan hasil</strong><span>Hasil final ditampilkan di Ujian Saya.</span></div></div>
            @else
                <div class="execution-flow-item"><span class="execution-flow-number">3</span><div><strong>Masukkan nilai</strong><span>Hasil final diterapkan ke komponen nilai siswa.</span></div></div>
            @endif
        @else
            <div class="execution-flow-item"><span class="execution-flow-number">1</span><div><strong>Siapkan ruang</strong><span>Tentukan pengawas dan pastikan ruang ujian siap.</span></div></div>
            <div class="execution-flow-item"><span class="execution-flow-number">2</span><div><strong>Bagikan token</strong><span>Token ditampilkan kepada peserta saat ujian dibuka.</span></div></div>
            <div class="execution-flow-item"><span class="execution-flow-number">3</span><div><strong>Pantau langsung</strong><span>Lihat siswa yang belum mulai, mengerjakan, atau selesai.</span></div></div>
        @endif
    </div>

    <div class="execution-list">
        @php
            $kelompokSesiSebelumnya = null;
            $nomorKelompokSesi = 0;
        @endphp
        @forelse ($jadwal as $item)
            @php
                $paket = $item->ujianCbt;
                $pengawas = $item->pengawasRuangUjianTerpusat->keyBy('ruang_kegiatan_ujian_cbt_id');
                $paketSiap = $paket && in_array($paket->status, ['terjadwal', 'berlangsung', 'selesai'], true);
                $belumMulai = max(0, ($paket?->peserta_ujian_cbt_count ?? 0) - ($paket?->peserta_sedang_count ?? 0) - ($paket?->peserta_selesai_count ?? 0));
                $jumlahPesertaPaket = (int) ($paket?->peserta_ujian_cbt_count ?? 0);
                $jumlahSedang = (int) ($paket?->peserta_sedang_count ?? 0);
                $jumlahSelesai = (int) ($paket?->peserta_selesai_count ?? 0);
                $statusPelaksanaan = match (true) {
                    ! $paketSiap => 'needs-setup',
                    $paket?->status === 'selesai' || ($jumlahPesertaPaket > 0 && $jumlahSelesai >= $jumlahPesertaPaket) => 'complete',
                    $paket?->status === 'berlangsung' || $jumlahSedang > 0 => 'running',
                    default => 'ready',
                };
                $labelStatusPelaksanaan = match ($statusPelaksanaan) {
                    'complete' => 'Selesai',
                    'running' => 'Sedang berlangsung',
                    'ready' => 'Siap digunakan',
                    default => $paket ? 'Paket masih draf' : 'Paket belum dibuat',
                };
                $kelasBadgePelaksanaan = match ($statusPelaksanaan) {
                    'complete' => 'is-complete',
                    'running' => 'is-running',
                    'ready' => 'badge-active',
                    default => 'badge-warning',
                };
                $kunciKelompokSesi = implode('|', [
                    $item->tanggal?->format('Y-m-d') ?? '-',
                    (string) $item->waktu_mulai,
                    (string) $item->waktu_selesai,
                ]);
                $tampilkanPemisahSesi = $kunciKelompokSesi !== $kelompokSesiSebelumnya;
                if ($tampilkanPemisahSesi) {
                    $kelompokSesiSebelumnya = $kunciKelompokSesi;
                    $nomorKelompokSesi++;
                }
                $pesertaTidakHadir = $item->pesertaSusulan ?? collect();
                $calonManual = $item->pesertaCalonSusulanManual ?? collect();
                $calonNilaiPengganti = $item->calonNilaiPengganti;
                $calonBukaSusulan = $item->pesertaBukaSusulan ?? collect();
                $riwayatPembukaan = $item->riwayatPembukaanSusulan ?? collect();
                $calonSusulan = $pesertaTidakHadir->filter(function ($peserta) {
                    $belumPernahMulai = in_array($peserta->status_kehadiran_ujian, ['sakit', 'izin', 'alfa'], true)
                        && ! in_array($peserta->status, ['sedang_mengerjakan', 'selesai'], true)
                        && (int) $peserta->jawaban_nyata_count === 0;
                    $lanjutanWaktuHabis = $peserta->susulanLanjutanMenungguJadwal();

                    return ($belumPernahMulai || $lanjutanWaktuHabis)
                        && ! in_array($peserta->status_susulan, ['dijadwalkan', \App\Models\PesertaUjianCbt::TANPA_SUSULAN_CBT], true)
                        && ! $peserta->nilai_siswa_id;
                });
                $susulanAktif = $pesertaTidakHadir->where('status_susulan', 'dijadwalkan');
                $riwayatSusulan = $pesertaTidakHadir->whereIn('status_susulan', ['selesai', 'dibatalkan']);
                $tanpaSusulan = $pesertaTidakHadir->where('status_susulan', \App\Models\PesertaUjianCbt::TANPA_SUSULAN_CBT);
            @endphp
            @if ($tampilkanPemisahSesi)
                <div class="execution-session-divider" role="heading" aria-level="2">
                    <div class="execution-session-copy">
                        <strong>{{ $item->sesiKegiatanUjianCbt?->nama ?: 'Sesi '.$nomorKelompokSesi }}</strong>
                        <span>{{ $item->tanggal?->locale('id')->translatedFormat('l, d F Y') }}</span>
                    </div>
                    <span class="execution-session-time">{{ $item->labelWaktu() }}</span>
                </div>
            @endif
            <section class="panel execution-card is-{{ $statusPelaksanaan }}">
                <div class="execution-card-head">
                    <div>
                        <div class="execution-card-title"><h2>{{ $item->mataPelajaran?->nama }} · Tingkat {{ $item->tingkat }}</h2><span class="badge execution-status-badge {{ $kelasBadgePelaksanaan }}">{{ $labelStatusPelaksanaan }}</span></div>
                        <p class="execution-meta">{{ $item->tanggal?->locale('id')->translatedFormat('l, d F Y') }} · {{ $item->labelWaktu() }} · {{ $item->kelas->pluck('nama')->join(', ') }}</p>
                    </div>
                    <div class="execution-token"><span>{{ $halamanHasil ? 'Status paket' : 'Token ujian' }}</span><strong>{{ $halamanHasil ? ($paket?->labelStatus() ?? 'Belum siap') : ($paket?->token ?: 'Tanpa token') }}</strong></div>
                </div>
                <div class="execution-card-body">
                    <div class="execution-card-stats">
                        <div class="execution-stat is-question"><strong>{{ $paket?->soal_ujian_cbt_count ?? 0 }}</strong><span>Soal</span></div>
                        <div class="execution-stat is-participant"><strong>{{ $paket?->peserta_ujian_cbt_count ?? 0 }}</strong><span>Peserta</span></div>
                        @if ($halamanHasil)
                            <div class="execution-stat is-complete"><strong>{{ $paket?->peserta_selesai_count ?? 0 }}</strong><span>Selesai</span></div>
                            <div class="execution-stat is-review"><strong>{{ $item->perlu_koreksi_manual }}</strong><span>Perlu koreksi</span></div>
                            @if ($hasilTka || $item->hasil_tka)
                                <div class="execution-stat is-score"><strong>{{ $paket?->hasil_difinalisasi_pada ? ($paket->tampilkan_hasil ? 'Terbit' : 'Final') : 'Draf' }}</strong><span>Hasil CBT</span></div>
                            @else
                                <div class="execution-stat is-score"><strong>{{ $paket?->nilai_diterapkan_count ?? 0 }}</strong><span>Nilai masuk</span></div>
                            @endif
                        @else
                            <div class="execution-stat is-pending"><strong>{{ $belumMulai }}</strong><span>Belum mulai</span></div>
                            <div class="execution-stat is-progress"><strong>{{ $paket?->peserta_sedang_count ?? 0 }}</strong><span>Mengerjakan</span></div>
                            <div class="execution-stat is-complete"><strong>{{ $paket?->peserta_selesai_count ?? 0 }}</strong><span>Selesai</span></div>
                        @endif
                    </div>

                    <div class="execution-actions">
                        @if ($paketSiap)
                            @if ($halamanHasil)
                                <a href="{{ route('ujian-cbt.hasil.index', $paket) }}" class="button button-primary">Lihat hasil ujian</a>
                                @if ($item->boleh_kelola_nilai)<a href="{{ route('ujian-cbt.koreksi-manual.index', $paket) }}" class="button button-muted">Koreksi uraian</a>@endif
                            @else
                                <a href="{{ route('ujian-cbt.monitoring.index', $paket) }}" class="button button-primary">Pantau ujian</a>
                            @endif
                        @else
                            <a href="{{ route('paket-soal-terpusat.show', $item) }}" class="button button-primary">Siapkan paket soal</a>
                        @endif
                    </div>

                    @if (! $halamanHasil && $paketSiap && ($pesertaTidakHadir->isNotEmpty() || $calonManual->isNotEmpty() || $calonBukaSusulan->isNotEmpty() || $riwayatPembukaan->isNotEmpty()))
                        <details class="retake-details" {{ $susulanAktif->isNotEmpty() || $calonSusulan->isNotEmpty() ? 'open' : '' }}>
                            <summary>
                                <span>Ketidakhadiran & ujian susulan</span>
                                <span class="badge {{ $susulanAktif->isNotEmpty() ? 'badge-warning' : 'badge-muted' }}">
                                    {{ $calonSusulan->count() }} belum dijadwalkan · {{ $susulanAktif->count() }} terjadwal · {{ $calonManual->count() }} dapat dipilih manual
                                </span>
                            </summary>
                            <div class="retake-shell">
                                <p class="retake-intro">
                                    Status Sakit, Izin, atau Alfa tetap tersimpan sebagai riwayat ujian utama. Panitia dapat memilih siswa yang diizinkan mengikuti susulan dengan paket soal yang sama.
                                </p>

                                @if ($bolehAturSusulan && $calonBukaSusulan->isNotEmpty())
                                    <details class="retake-manual">
                                        <summary><span>Buka untuk Susulan</span><span class="badge badge-warning">Nilai sudah diterapkan</span></summary>
                                        <form class="retake-manual-form" method="POST" action="{{ route('ujian-terpusat.susulan.buka', [$kegiatan, $item]) }}">
                                            @csrf
                                            <p class="retake-manual-copy">Gunakan hanya atas persetujuan panitia, misalnya karena gangguan HP. Penerapan nilai siswa yang dipilih dibatalkan, nilai lama masuk riwayat, dan jawaban tersimpan tetap dipertahankan. Nilai siswa lain tidak diubah. Publikasi nilai akademik mapel kembali menjadi draf.</p>
                                            <div class="field">
                                                <label for="peserta_buka_{{ $item->id }}">Siswa yang diizinkan susulan</label>
                                                <select id="peserta_buka_{{ $item->id }}" name="peserta_buka_id" class="input" required>
                                                    <option value="">Pilih siswa</option>
                                                    @foreach ($calonBukaSusulan as $pesertaBuka)
                                                        <option value="{{ $pesertaBuka->id }}" @selected((string) old('peserta_buka_id') === (string) $pesertaBuka->id)>{{ $pesertaBuka->anggotaKelas?->siswa?->nama_lengkap }} · {{ $pesertaBuka->kelasUjianCbt?->kelas?->nama }} · NISN {{ $pesertaBuka->anggotaKelas?->siswa?->nisn }} · Nilai {{ $pesertaBuka->nilaiSiswa?->nilai ?? '-' }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="field">
                                                <label for="alasan_buka_{{ $item->id }}">Alasan pembukaan susulan</label>
                                                <textarea id="alasan_buka_{{ $item->id }}" name="alasan" class="input" rows="3" minlength="10" maxlength="1000" required placeholder="Contoh: HP bermasalah sehingga jawaban tidak tersimpan; disetujui panitia.">{{ old('alasan') }}</textarea>
                                            </div>
                                            <label class="help-text"><input type="checkbox" name="konfirmasi" value="1" required> Saya menyetujui pembatalan penerapan nilai khusus siswa yang dipilih untuk ujian susulan.</label>
                                            <div class="retake-form-actions"><p>Setelah dibuka, pilih siswa pada daftar penjadwalan susulan di bawah. Hasil susulan perlu dikoreksi dan diterapkan kembali.</p><button type="submit" class="button button-primary">Buka untuk Susulan</button></div>
                                        </form>
                                    </details>
                                @endif

                                @if ($bolehAturSusulan && $riwayatPembukaan->isNotEmpty())
                                    <details class="retake-manual">
                                        <summary><span>Riwayat pembukaan susulan</span><span class="badge badge-muted">{{ $riwayatPembukaan->count() }} pembukaan</span></summary>
                                        <div class="retake-scheduled">
                                            @foreach ($riwayatPembukaan as $riwayat)
                                                <div class="retake-scheduled-row">
                                                    <div><strong>{{ $riwayat->pesertaUjianCbt?->anggotaKelas?->siswa?->nama_lengkap }}</strong><span>Nilai sebelumnya: {{ data_get($riwayat->nilai_sebelumnya, 'nilai', '-') }}</span></div>
                                                    <div><strong>{{ $riwayat->created_at?->format('d-m-Y H:i') }}</strong><span>{{ $riwayat->dibukaOleh?->nama ?: 'Petugas' }}</span></div>
                                                    <div><span>Alasan</span><strong>{{ $riwayat->alasan }}</strong></div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif

                                @if ($bolehAturSusulan && $calonManual->isNotEmpty())
                                    <details class="retake-manual">
                                        <summary>
                                            <span>Tambahkan calon secara manual</span>
                                            <span class="badge badge-muted">{{ $calonManual->count() }} siswa dapat dipilih</span>
                                        </summary>
                                        <form class="retake-manual-form" method="POST" action="{{ route('ujian-terpusat.susulan.calon-manual', [$kegiatan, $item]) }}" data-retake-manual>
                                            @csrf
                                            <p class="retake-manual-copy">Pilih siswa yang belum pernah membuka ujian atau siswa yang selesai otomatis karena waktu habis. Jawaban siswa yang waktu habis tetap dipertahankan saat susulan.</p>
                                            <div class="field">
                                                <label for="cari_calon_manual_{{ $item->id }}">Cari siswa</label>
                                                <input id="cari_calon_manual_{{ $item->id }}" class="input" type="search" placeholder="Ketik nama, NISN, atau kelas" autocomplete="off" data-retake-manual-search>
                                            </div>
                                            <div class="retake-candidates">
                                                @foreach ($calonManual as $pesertaManual)
                                                    <label class="retake-candidate" data-retake-manual-row data-search="{{ str(($pesertaManual->anggotaKelas?->siswa?->nama_lengkap ?? '').' '.($pesertaManual->anggotaKelas?->siswa?->nisn ?? '').' '.($pesertaManual->kelasUjianCbt?->kelas?->nama ?? ''))->lower() }}">
                                                        <input type="checkbox" name="peserta_manual_ids[]" value="{{ $pesertaManual->id }}" @checked(in_array($pesertaManual->id, old('peserta_manual_ids', [])))>
                                                        <span>
                                                            <strong>{{ $pesertaManual->anggotaKelas?->siswa?->nama_lengkap ?: 'Nama siswa tidak ditemukan' }}</strong>
                                                            <span>NISN {{ $pesertaManual->anggotaKelas?->siswa?->nisn ?: '-' }}</span>
                                                        </span>
                                                        <span><strong>{{ $pesertaManual->kelasUjianCbt?->kelas?->nama ?: '-' }}</strong><span>Kelas</span></span>
                                                        <span>
                                                            @if ($pesertaManual->status === 'selesai' && $pesertaManual->cara_selesai === 'waktu_habis')
                                                                <span class="badge badge-warning">Waktu habis</span>
                                                                <span>{{ $pesertaManual->jawaban_peserta_ujian_cbt_count }} jawaban tersimpan</span>
                                                            @else
                                                                <span class="badge badge-muted">Belum pernah mulai</span>
                                                            @endif
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <div class="retake-fields">
                                                <div class="field">
                                                    <label for="alasan_manual_{{ $item->id }}">Alasan penambahan manual</label>
                                                    <select id="alasan_manual_{{ $item->id }}" name="alasan_manual" class="input" required>
                                                        <option value="">Pilih alasan</option>
                                                        <option value="sakit" @selected(old('alasan_manual') === 'sakit')>Sakit</option>
                                                        <option value="izin" @selected(old('alasan_manual') === 'izin')>Izin</option>
                                                        <option value="alfa" @selected(old('alasan_manual') === 'alfa')>Alfa</option>
                                                        <option value="gangguan_perangkat" @selected(old('alasan_manual') === 'gangguan_perangkat')>Gangguan perangkat</option>
                                                        <option value="gangguan_jaringan" @selected(old('alasan_manual') === 'gangguan_jaringan')>Gangguan jaringan</option>
                                                        <option value="lainnya" @selected(old('alasan_manual') === 'lainnya')>Lainnya</option>
                                                    </select>
                                                </div>
                                                <div class="field is-wide">
                                                    <label for="catatan_manual_{{ $item->id }}">Catatan <span class="help-text">(opsional)</span></label>
                                                    <input id="catatan_manual_{{ $item->id }}" name="catatan_manual" class="input" maxlength="1000" value="{{ old('catatan_manual') }}" placeholder="Contoh: surat izin sudah diterima">
                                                </div>
                                            </div>
                                            <div class="retake-form-actions">
                                                <p>Setelah ditambahkan, nama siswa masuk ke daftar penjadwalan susulan di bawah.</p>
                                                <button type="submit" class="button button-primary">Tambahkan ke calon susulan</button>
                                            </div>
                                        </form>
                                    </details>
                                @endif

                                @if ($bolehAturSusulan && $calonNilaiPengganti->isNotEmpty())
                                    <details class="retake-details">
                                        <summary>Tanpa susulan CBT</summary>
                                        <form class="retake-form" method="POST" action="{{ route('ujian-terpusat.susulan.tanpa-cbt', [$kegiatan, $item]) }}"
                                            onsubmit="return confirm('Tetapkan siswa tanpa susulan CBT dan buka input nilai pengganti?')">
                                            @csrf
                                            <div class="field">
                                                <label for="peserta_tanpa_susulan_{{ $item->id }}">Siswa yang tidak mengikuti CBT</label>
                                                <select id="peserta_tanpa_susulan_{{ $item->id }}" name="peserta_tanpa_susulan_id" class="input" required>
                                                    <option value="">Pilih siswa</option>
                                                    @foreach ($calonNilaiPengganti as $pesertaPengganti)
                                                        <option value="{{ $pesertaPengganti->id }}" @selected((string) old('peserta_tanpa_susulan_id') === (string) $pesertaPengganti->id)>{{ $pesertaPengganti->anggotaKelas?->siswa?->nama_lengkap }} · {{ $pesertaPengganti->kelasUjianCbt?->kelas?->nama }} · {{ $pesertaPengganti->labelStatusKehadiranUjian() }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="field">
                                                <label for="alasan_tanpa_susulan_{{ $item->id }}">Alasan tanpa susulan CBT</label>
                                                <input id="alasan_tanpa_susulan_{{ $item->id }}" name="alasan_tanpa_susulan" class="input" value="{{ old('alasan_tanpa_susulan') }}" minlength="5" maxlength="1000" required>
                                            </div>
                                            <div class="retake-form-actions"><button type="submit" class="button button-primary">Tetapkan tanpa susulan CBT</button></div>
                                        </form>
                                    </details>
                                @endif

                                @if ($tanpaSusulan->isNotEmpty())
                                    <div class="retake-scheduled">
                                        <h4>Tanpa susulan CBT</h4>
                                        @foreach ($tanpaSusulan as $pesertaPengganti)
                                            <p><strong>{{ $pesertaPengganti->anggotaKelas?->siswa?->nama_lengkap }}</strong> · {{ $pesertaPengganti->kelasUjianCbt?->kelas?->nama }}<br><span class="help-text">{{ $pesertaPengganti->catatan_susulan }}</span></p>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($bolehAturSusulan && $calonSusulan->isNotEmpty())
                                    <form class="retake-form" method="POST" action="{{ route('ujian-terpusat.susulan.store', [$kegiatan, $item]) }}">
                                        @csrf
                                        <div class="retake-candidates">
                                            @foreach ($calonSusulan as $pesertaSusulan)
                                                <label class="retake-candidate">
                                                    <input type="checkbox" name="peserta_ids[]" value="{{ $pesertaSusulan->id }}" {{ in_array($pesertaSusulan->id, old('peserta_ids', [])) || $pesertaSusulan->status_susulan === 'menunggu_jadwal' ? 'checked' : '' }}>
                                                    <span>
                                                        <strong>{{ $pesertaSusulan->anggotaKelas?->siswa?->nama_lengkap ?: 'Nama siswa tidak ditemukan' }}</strong>
                                                        <span>NISN {{ $pesertaSusulan->anggotaKelas?->siswa?->nisn ?: '-' }}</span>
                                                    </span>
                                                    <span><strong>{{ $pesertaSusulan->kelasUjianCbt?->kelas?->nama ?: '-' }}</strong><span>Kelas</span></span>
                                                    <span>
                                                        <span class="badge {{ $pesertaSusulan->status_kehadiran_ujian === 'alfa' ? 'badge-danger' : 'badge-warning' }}">{{ $pesertaSusulan->labelStatusKehadiranUjian() }}</span>
                                                        @if($pesertaSusulan->status_susulan === 'menunggu_jadwal')<span>Menunggu jadwal susulan</span>@endif
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>

                                        <div class="retake-fields">
                                            <div class="field"><label for="susulan_mulai_{{ $item->id }}">Mulai susulan</label><input id="susulan_mulai_{{ $item->id }}" name="susulan_mulai" class="input" type="datetime-local" value="{{ old('susulan_mulai') }}" required></div>
                                            <div class="field"><label for="susulan_selesai_{{ $item->id }}">Selesai susulan</label><input id="susulan_selesai_{{ $item->id }}" name="susulan_selesai" class="input" type="datetime-local" value="{{ old('susulan_selesai') }}" required></div>
                                            <div class="field"><label for="ruang_susulan_{{ $item->id }}">Ruang resmi</label><select id="ruang_susulan_{{ $item->id }}" name="ruang_susulan_kegiatan_ujian_cbt_id" class="input" required><option value="">Pilih ruang</option>@foreach($kegiatan->ruangKegiatanUjianCbt->where('aktif', true)->sortBy('urutan') as $ruang)<option value="{{ $ruang->id }}" @selected((string) old('ruang_susulan_kegiatan_ujian_cbt_id') === (string) $ruang->id)>{{ $ruang->kode }} · {{ $ruang->nama }}{{ $ruang->lokasi ? ' · '.$ruang->lokasi : '' }}</option>@endforeach</select></div>
                                            <div class="field"><label for="pengawas_susulan_{{ $item->id }}">Pengawas</label><select id="pengawas_susulan_{{ $item->id }}" name="pengawas_susulan_pegawai_id" class="input" required><option value="">Pilih pengawas</option>@foreach($pegawai as $orang)<option value="{{ $orang->id }}" @selected((string) old('pengawas_susulan_pegawai_id') === (string) $orang->id)>{{ $orang->nama_lengkap }}{{ $orang->nip ? ' · '.$orang->nip : '' }}</option>@endforeach</select></div>
                                            <div class="field is-wide"><label for="catatan_susulan_{{ $item->id }}">Catatan <span class="help-text">(opsional)</span></label><input id="catatan_susulan_{{ $item->id }}" name="catatan_susulan" class="input" maxlength="1000" value="{{ old('catatan_susulan') }}" placeholder="Contoh: membawa surat keterangan sakit"></div>
                                        </div>

                                        <div class="retake-form-actions">
                                            <p>Ruang dan pengawas wajib dipilih. NUSA akan menolak jadwal yang bertabrakan dengan ujian utama atau susulan lain. Token enam angka dibuat otomatis.</p>
                                            <button type="submit" class="button button-primary">Jadwalkan susulan</button>
                                        </div>
                                    </form>
                                @elseif ($calonSusulan->isNotEmpty())
                                    <p class="help-text">Hanya panitia atau administrator CBT yang dapat menetapkan peserta dan jadwal susulan.</p>
                                @endif

                                @if ($susulanAktif->isNotEmpty() || $riwayatSusulan->isNotEmpty())
                                    <div class="retake-scheduled">
                                        <h4>Jadwal dan riwayat susulan</h4>
                                        @foreach ($susulanAktif->concat($riwayatSusulan) as $pesertaSusulan)
                                            <div class="retake-scheduled-row">
                                                <div><strong>{{ $pesertaSusulan->anggotaKelas?->siswa?->nama_lengkap }}</strong><span>{{ $pesertaSusulan->kelasUjianCbt?->kelas?->nama }} · Ketidakhadiran awal: {{ $pesertaSusulan->labelStatusKehadiranUjian() }}</span></div>
                                                <div><strong>{{ $pesertaSusulan->susulan_mulai?->locale('id')->translatedFormat('d F Y, H:i') }}-{{ $pesertaSusulan->susulan_selesai?->format('H:i') }}</strong><span>{{ $pesertaSusulan->ruang_susulan ?: 'Ruang belum ditentukan' }} · {{ $pesertaSusulan->pengawasSusulan?->nama_lengkap ?: 'Pengawas belum ditentukan' }}</span></div>
                                                <div><span>Status</span><strong>{{ $pesertaSusulan->labelStatusSusulan() }}</strong>@if($pesertaSusulan->status_susulan === 'dijadwalkan')<span>Token</span><strong class="retake-token">{{ $pesertaSusulan->token_susulan }}</strong>@endif</div>
                                                <div class="retake-row-actions">
                                                    @if($pesertaSusulan->kelompok_susulan)
                                                        <a href="{{ route('tugas-pengawas-ujian.susulan.show', $pesertaSusulan->kelompok_susulan) }}" class="button button-muted">Buka tugas pengawas</a>
                                                    @endif
                                                    @if ($bolehAturSusulan && $pesertaSusulan->status_susulan === 'dijadwalkan')
                                                        <form method="POST" action="{{ route('ujian-terpusat.susulan.batalkan', [$kegiatan, $item, $pesertaSusulan]) }}" onsubmit="return confirm('Batalkan jadwal susulan siswa ini?')">@csrf @method('PATCH')<button type="submit" class="button button-danger">Batalkan</button></form>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endif

                    @if (! $halamanHasil && $item->ruangPelaksanaan->isNotEmpty())
                        @php
                            $jumlahRuangSiap = $item->ruangPelaksanaan->filter(
                                fn ($ruang) => filled($pengawas->get($ruang->id)?->pengawas_utama_pegawai_id)
                            )->count();
                            $formPengawasId = 'form-pengawas-jadwal-'.$item->id;
                            $gunakanNilaiLamaPengawas = (string) old('jadwal_form_id') === (string) $item->id;
                            $bukaPengawas = (string) session('pengawas_jadwal_terbuka') === (string) $item->id
                                || $gunakanNilaiLamaPengawas;
                        @endphp
                        <details id="pengawas-jadwal-{{ $item->id }}" class="supervisor-details" data-supervisor-details @if($bukaPengawas) open data-auto-focus="true" @endif>
                            <summary class="supervisor-summary">
                                <span class="supervisor-summary-copy">Pengawas ruang <span class="badge {{ $jumlahRuangSiap === $item->ruangPelaksanaan->count() ? 'badge-active' : 'badge-warning' }}">{{ $jumlahRuangSiap }} dari {{ $item->ruangPelaksanaan->count() }} siap</span></span>
                                <span class="help-text">Buka pengaturan</span>
                            </summary>
                            @if ($bolehAturPengawas)
                                <form id="{{ $formPengawasId }}" method="POST" action="{{ route('ujian-terpusat.pengawas.massal', [$kegiatan, $item]) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="jadwal_form_id" value="{{ $item->id }}">
                                </form>
                                <div class="supervisor-batch-intro">
                                    <p>Isi seluruh ruang, lalu simpan sekaligus. Penugasan yang sudah tersimpan tetap dikunci agar riwayat penggantian pengawas terjaga.</p>
                                    <button class="button button-primary" type="submit" form="{{ $formPengawasId }}">Simpan semua penugasan</button>
                                </div>
                            @endif
                            <div class="supervisor-grid">
                                @foreach ($item->ruangPelaksanaan as $ruang)
                                    @php
                                        $penugasan = $pengawas->get($ruang->id);
                                        $ruangOperasional = $item->ruangOperasional->get($ruang->id);
                                        $kelasStatusBukti = match($ruangOperasional?->status_bukti) {
                                            'valid' => 'badge-active',
                                            'menunggu_pemeriksaan', 'siap_dikirim' => 'badge-warning',
                                            'perlu_diulang' => 'badge-danger',
                                            default => 'badge-muted',
                                        };
                                    @endphp
                                    @if ($bolehAturPengawas)
                                        <div class="supervisor-entry">
                                            <div class="supervisor-row {{ $loop->odd ? 'is-odd' : 'is-even' }}" data-supervisor-row>
                                                <div class="supervisor-room">
                                                    <strong>{{ $ruang->nama }}</strong><span>{{ $ruang->lokasi ?: 'Lokasi belum dicatat' }}</span>
                                                    @if($ruangOperasional)<div class="supervisor-proof"><span class="badge {{ $kelasStatusBukti }}">{{ $ruangOperasional->labelStatusBukti() }}</span><span class="badge badge-muted">{{ $ruangOperasional->bukti_daftar_hadir_count }} hadir · {{ $ruangOperasional->bukti_berita_acara_count }} BA</span></div>@endif
                                                    <span class="supervisor-dirty">Belum disimpan</span>
                                                </div>
                                                <div class="field">
                                                    <label for="utama_{{ $item->id }}_{{ $ruang->id }}">Pengawas utama</label>
                                                    @if($penugasan?->pengawas_utama_pegawai_id)
                                                        <div class="assigned-supervisor"><strong>{{ $penugasan->pengawasUtama?->nama_lengkap }}</strong><span>Sudah ditugaskan</span></div>
                                                        <input type="hidden" form="{{ $formPengawasId }}" name="ruang[{{ $ruang->id }}][pengawas_utama_pegawai_id]" value="{{ $penugasan->pengawas_utama_pegawai_id }}">
                                                    @else
                                                        <select id="utama_{{ $item->id }}_{{ $ruang->id }}" form="{{ $formPengawasId }}" name="ruang[{{ $ruang->id }}][pengawas_utama_pegawai_id]" class="input" data-supervisor-control><option value="">Belum ditentukan</option>@foreach($pegawai as $orang)<option value="{{ $orang->id }}" @selected($gunakanNilaiLamaPengawas && (string) old("ruang.{$ruang->id}.pengawas_utama_pegawai_id") === (string) $orang->id)>{{ $orang->nama_lengkap }}</option>@endforeach</select>
                                                    @endif
                                                    @if($gunakanNilaiLamaPengawas) @error("ruang.{$ruang->id}.pengawas_utama_pegawai_id")<p class="error-text">{{ $message }}</p>@enderror @endif
                                                </div>
                                                <div class="field">
                                                    <label for="pendamping_{{ $item->id }}_{{ $ruang->id }}">Pendamping</label>
                                                    @if($penugasan?->pengawas_pendamping_pegawai_id)
                                                        <div class="assigned-supervisor"><strong>{{ $penugasan->pengawasPendamping?->nama_lengkap }}</strong><span>Sudah ditugaskan</span></div>
                                                        <input type="hidden" form="{{ $formPengawasId }}" name="ruang[{{ $ruang->id }}][pengawas_pendamping_pegawai_id]" value="{{ $penugasan->pengawas_pendamping_pegawai_id }}">
                                                    @else
                                                        <select id="pendamping_{{ $item->id }}_{{ $ruang->id }}" form="{{ $formPengawasId }}" name="ruang[{{ $ruang->id }}][pengawas_pendamping_pegawai_id]" class="input" data-supervisor-control><option value="">Tidak ada</option>@foreach($pegawai as $orang)<option value="{{ $orang->id }}" @selected($gunakanNilaiLamaPengawas && (string) old("ruang.{$ruang->id}.pengawas_pendamping_pegawai_id") === (string) $orang->id)>{{ $orang->nama_lengkap }}</option>@endforeach</select>
                                                    @endif
                                                    @if($gunakanNilaiLamaPengawas) @error("ruang.{$ruang->id}.pengawas_pendamping_pegawai_id")<p class="error-text">{{ $message }}</p>@enderror @endif
                                                </div>
                                                <div class="field"><label for="catatan_{{ $item->id }}_{{ $ruang->id }}">Catatan tugas</label><input id="catatan_{{ $item->id }}_{{ $ruang->id }}" form="{{ $formPengawasId }}" name="ruang[{{ $ruang->id }}][catatan]" class="input" value="{{ $gunakanNilaiLamaPengawas ? old("ruang.{$ruang->id}.catatan", $penugasan?->catatan) : $penugasan?->catatan }}" placeholder="Opsional" data-supervisor-control>@if($gunakanNilaiLamaPengawas) @error("ruang.{$ruang->id}.catatan")<p class="error-text">{{ $message }}</p>@enderror @endif</div>
                                                <div class="actions">
                                                    <button class="button button-muted" type="submit" form="{{ $formPengawasId }}" name="only_room" value="{{ $ruang->id }}">Simpan ruang ini</button>
                                                    @if($bolehCetakDokumen && $paketSiap && $penugasan?->pengawas_utama_pegawai_id)
                                                        <a href="{{ route('ujian-terpusat.dokumen-ruang.cetak', [$kegiatan, $item, $ruang]) }}" target="_blank" rel="noopener" class="button button-muted">Cetak hadir & berita acara</a>
                                                    @elseif($bolehCetakDokumen && $paketSiap)
                                                        <span class="help-text">Tentukan pengawas utama untuk mencetak.</span>
                                                    @endif
                                                    @if($ruangOperasional)<a href="{{ route('tugas-pengawas-ujian.show', ['ruangUjianCbt' => $ruangOperasional, 'kembali' => 'panitia']) }}" class="button button-muted">Periksa bukti</a>@endif
                                                </div>
                                            </div>

                                            @if($penugasan?->pengawas_utama_pegawai_id || $penugasan?->pengawas_pendamping_pegawai_id)
                                                <details class="supervisor-replacement">
                                                    <summary><span>Ganti pengawas mendadak</span>@if($penugasan->riwayatPergantian->isNotEmpty())<span class="badge badge-warning">{{ $penugasan->riwayatPergantian->count() }} riwayat</span>@endif</summary>
                                                    <p class="supervisor-replacement-copy">Gunakan hanya ketika pengawas berhalangan atau harus diganti. Tugas langsung berpindah dan kedua pengawas mendapat notifikasi.</p>
                                                    <form class="replacement-form" method="POST" action="{{ route('ujian-terpusat.pengawas.ganti', [$kegiatan, $item, $ruang]) }}" onsubmit="return confirm('Ganti pengawas sekarang? Tugas akan langsung berpindah.')">
                                                        @csrf @method('PATCH')
                                                        <div class="field"><label for="peran_ganti_{{ $item->id }}_{{ $ruang->id }}">Posisi yang diganti</label><select id="peran_ganti_{{ $item->id }}_{{ $ruang->id }}" name="peran_pengawas" class="input" required>@if($penugasan?->pengawas_utama_pegawai_id)<option value="utama">Pengawas utama</option>@endif @if($penugasan?->pengawas_pendamping_pegawai_id)<option value="pendamping">Pengawas pendamping</option>@endif</select></div>
                                                        <div class="field"><label for="pengganti_{{ $item->id }}_{{ $ruang->id }}">Pengawas pengganti</label><select id="pengganti_{{ $item->id }}_{{ $ruang->id }}" name="pegawai_pengganti_id" class="input" required><option value="">Pilih pegawai</option>@foreach($pegawai as $orang)<option value="{{ $orang->id }}">{{ $orang->nama_lengkap }}{{ $orang->nip ? ' · '.$orang->nip : '' }}</option>@endforeach</select></div>
                                                        <div class="field"><label for="alasan_ganti_{{ $item->id }}_{{ $ruang->id }}">Alasan penggantian</label><input id="alasan_ganti_{{ $item->id }}_{{ $ruang->id }}" name="alasan" class="input" required maxlength="1000" placeholder="Contoh: sakit atau berhalangan mendadak"></div>
                                                        <button class="button button-primary" type="submit">Ganti sekarang</button>
                                                    </form>

                                                    @if($penugasan->riwayatPergantian->isNotEmpty())
                                                        <div class="replacement-history">
                                                            <h4>Riwayat penggantian</h4>
                                                            @foreach($penugasan->riwayatPergantian->take(5) as $riwayat)
                                                                <div class="replacement-history-item"><strong>{{ $riwayat->labelPeran() }}: {{ $riwayat->pegawaiLama?->nama_lengkap }} → {{ $riwayat->pegawaiBaru?->nama_lengkap }}</strong><span>{{ $riwayat->diganti_pada?->locale('id')->translatedFormat('d F Y, H:i') }} oleh {{ $riwayat->digantiOleh?->nama ?: 'sistem' }} · {{ $riwayat->alasan }}</span></div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </details>
                                            @endif
                                        </div>
                                    @else
                                        <div class="supervisor-row {{ $loop->odd ? 'is-odd' : 'is-even' }}">
                                            <div class="supervisor-room">
                                                <strong>{{ $ruang->nama }}</strong><span>{{ $ruang->lokasi ?: 'Lokasi belum dicatat' }}</span>
                                                @if($ruangOperasional)<div class="supervisor-proof"><span class="badge {{ $kelasStatusBukti }}">{{ $ruangOperasional->labelStatusBukti() }}</span><span class="badge badge-muted">{{ $ruangOperasional->bukti_daftar_hadir_count }} hadir · {{ $ruangOperasional->bukti_berita_acara_count }} BA</span></div>@endif
                                            </div>
                                            <div><span class="help-text">Pengawas utama</span><strong>{{ $penugasan?->pengawasUtama?->nama_lengkap ?: 'Belum ditentukan' }}</strong></div>
                                            <div><span class="help-text">Pendamping</span><strong>{{ $penugasan?->pengawasPendamping?->nama_lengkap ?: 'Tidak ada' }}</strong></div>
                                            @if($bolehCetakDokumen && $paketSiap && $penugasan?->pengawas_utama_pegawai_id)
                                                <div class="actions"><a href="{{ route('ujian-terpusat.dokumen-ruang.cetak', [$kegiatan, $item, $ruang]) }}" target="_blank" rel="noopener" class="button button-muted">Cetak hadir & berita acara</a>@if($ruangOperasional)<a href="{{ route('tugas-pengawas-ujian.show', ['ruangUjianCbt' => $ruangOperasional, 'kembali' => 'panitia']) }}" class="button button-muted">Periksa bukti</a>@endif</div>
                                            @elseif($bolehCetakDokumen && $paketSiap)
                                                <div class="actions"><span class="help-text">Pengawas utama belum ditentukan.</span></div>
                                            @endif
                                        </div>
                                    @endif
                                @endforeach
                                @if ($bolehAturPengawas)
                                    <div class="supervisor-batch-actions" data-supervisor-batch-actions>
                                        <div><strong>Simpan penugasan seluruh ruang</strong><span>Pemeriksaan bentrok dilakukan sebelum data disimpan.</span><span class="supervisor-batch-unsaved">Ada perubahan yang belum disimpan.</span></div>
                                        <button class="button button-primary" type="submit" form="{{ $formPengawasId }}">Simpan semua penugasan</button>
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endif
                </div>
            </section>
        @empty
            <section class="panel empty-execution"><strong>Belum ada jadwal dalam cakupan Anda.</strong><p class="help-text" style="margin-top:6px;">Panitia perlu menyusun jadwal dan peserta terlebih dahulu.</p></section>
        @endforelse
    </div>

    <div class="central-wizard-actions">
        @if ($halamanHasil)
            <a href="{{ route('ujian-terpusat.pelaksanaan-nilai.index', $kegiatan) }}" class="button button-muted">Kembali ke Pelaksanaan</a>
            <a href="{{ route('ujian-terpusat.show', $kegiatan) }}" class="button button-primary">Selesai</a>
        @else
            <a href="{{ route('paket-soal-terpusat.index', ['kegiatan' => $kegiatan->id]) }}" class="button button-muted">Kembali ke Paket Soal</a>
            <a href="{{ route('ujian-terpusat.nilai-hasil.index', $kegiatan) }}" class="button button-primary">Lanjut ke Nilai & Hasil</a>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-supervisor-details]').forEach((details) => {
                const actions = details.querySelector('[data-supervisor-batch-actions]');
                details.querySelectorAll('[data-supervisor-control]').forEach((control) => {
                    control.addEventListener('change', () => {
                        control.closest('[data-supervisor-row]')?.classList.add('is-dirty');
                        actions?.classList.add('has-dirty');
                    });
                });
            });

            document.querySelectorAll('[data-retake-manual]').forEach((form) => {
                const search = form.querySelector('[data-retake-manual-search]');
                const rows = Array.from(form.querySelectorAll('[data-retake-manual-row]'));
                search?.addEventListener('input', () => {
                    const query = search.value.trim().toLocaleLowerCase('id-ID');
                    rows.forEach((row) => {
                        row.hidden = query !== '' && ! row.dataset.search.includes(query);
                    });
                });
            });

            const target = document.querySelector('[data-supervisor-details][data-auto-focus="true"]');
            if (target && !window.location.hash) {
                requestAnimationFrame(() => target.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            }
        });
    </script>
@endpush
