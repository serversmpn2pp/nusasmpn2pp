<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap presensi siswa - {{ $kelasDipilih->nama }} - NUSA</title>
    <style>
        @page { margin: 32pt 42pt 38pt; }
        body { color: #172c3d; font: 9.5pt/1.25 "DejaVu Sans", sans-serif; margin: 0; }
        h1, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .kop { border-bottom: 1.5pt solid #176c66; margin-bottom: 8pt; }
        .kop td { padding: 0 0 8pt; }
        .sekolah { font-size: 11pt; font-weight: bold; }
        .nusa { width: 48pt; text-align: right; color: #174772; font-size: 14pt; font-weight: bold; }
        h1 { font-size: 17pt; line-height: 1.2; margin-bottom: 5pt; }
        .metadata { margin-bottom: 3pt; }
        .legenda { color: #455a6b; font-size: 8.5pt; margin: 7pt 0 5pt; }
        .catatan { color: #455a6b; font-size: 8.5pt; margin: 5pt 0; }
        .rekap thead { display: table-header-group; }
        .rekap th, .rekap td { padding: 1.2pt 6pt; line-height: 11pt; border-bottom: 0.55pt solid #d2dbe1; text-align: right; vertical-align: middle; }
        .rekap th { background: #e9f0f5; font-size: 8.5pt; }
        .rekap .nomor { width: 7%; text-align: center; }
        .rekap .nama { width: 55%; text-align: left; word-wrap: break-word; }
        .rekap .angka { width: 8%; }
        .rekap .jumlah { width: 14%; }
        .rekap .total td { background: #e8f3ef; border-top: 0.85pt solid #176c66; font-weight: bold; }
        .rekap .total .label { text-align: left; }
        .rekap .kosong { text-align: center; color: #455a6b; padding: 12pt 6pt; }
    </style>
</head>
<body>
    <table class="kop" role="presentation">
        <tr><td class="sekolah">SMP Negeri 2 Padang Panjang</td><td class="nusa">NUSA.</td></tr>
    </table>

    <h1>Rekap presensi siswa</h1>
    <p class="metadata"><strong>Kelas {{ $kelasDipilih->nama }}</strong> | Tahun pelajaran {{ $tahunPelajaran->nama }}</p>
    <p class="metadata">{{ $labelPeriode }}</p>
    <p class="catatan">{{ $ringkasan['siswa'] }} siswa | Data per {{ $waktuCetak }} WIB</p>
    <p class="legenda">S = Sakit | I = Izin | A = Alfa. Angka dalam hari.</p>
    @if (empty($hariAktif))
        <p class="catatan">Jadwal presensi aktif belum diatur. Tidak ada hari yang dihitung.</p>
    @elseif ($jumlahHariKalender === 0)
        <p class="catatan">Tidak ada hari presensi terjadwal yang dihitung dalam periode ini.</p>
    @endif

    <table class="rekap" aria-label="Rekap sakit, izin, dan alfa per siswa">
        <thead>
            <tr>
                <th scope="col" class="nomor">No.</th>
                <th scope="col" class="nama">Nama siswa</th>
                <th scope="col" class="angka">S</th>
                <th scope="col" class="angka">I</th>
                <th scope="col" class="angka">A</th>
                <th scope="col" class="jumlah">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($laporanAbsensi as $item)
                <tr>
                    <td class="nomor">{{ $item['anggota_kelas']->nomor_absen ?: '-' }}</td>
                    <td class="nama">{{ $item['anggota_kelas']->siswa?->nama_lengkap ?: '-' }}</td>
                    <td>{{ $item['sakit'] }}</td>
                    <td>{{ $item['izin'] }}</td>
                    <td>{{ $item['alfa'] }}</td>
                    <td>{{ $item['sakit'] + $item['izin'] + $item['alfa'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="kosong">Tidak ada siswa pada kelas yang dipilih.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="2" class="label">Jumlah kelas</td>
                <td>{{ $ringkasan['sakit'] }}</td>
                <td>{{ $ringkasan['izin'] }}</td>
                <td>{{ $ringkasan['alfa'] }}</td>
                <td>{{ $ringkasan['sakit'] + $ringkasan['izin'] + $ringkasan['alfa'] }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
