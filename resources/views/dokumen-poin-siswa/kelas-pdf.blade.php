<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Poin Siswa - {{ $kelasDipilih->nama }}</title>
    <style>
        @page { margin: 34pt {{ $marginSamping }}pt 49pt; }
        body { margin: 0; color: #1c2b36; font: 10pt/1.35 "DejaVu Sans", sans-serif; }
        h1, h2, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { vertical-align: top; word-wrap: break-word; }
        .siswa-berikutnya { page-break-before: always; }
        .kop { border-bottom: 1.5pt solid #256861; margin-bottom: 16pt; }
        .kop td { padding: 0 0 10pt; vertical-align: middle; }
        .kop .logo { width: 11%; }
        .kop img { width: 40pt; height: 40pt; }
        .kop .sekolah { font-weight: bold; font-size: 11pt; }
        .kop .tujuan { font-size: 8.5pt; color: #455864; }
        .kop .merek { width: 12%; text-align: right; color: #184d78; font-weight: bold; font-size: 14pt; }
        h1 { font-size: 21pt; line-height: 1.15; margin-bottom: 4pt; }
        .periode { color: #455864; font-size: 9pt; margin-bottom: 12pt; }
        .identitas { border: 0.6pt solid #cdd9df; margin-bottom: 12pt; }
        .identitas td { padding: 8pt 10pt; }
        .identitas .kelas { width: 29%; border-left: 0.6pt solid #cdd9df; }
        .nama { font-weight: bold; font-size: 13pt; color: #163b56; margin: 1pt 0 3pt; }
        .label { color: #455864; font-size: 8.5pt; }
        .ringkasan { margin-bottom: 16pt; }
        .ringkasan td { width: 25%; border: 0.6pt solid #cdd9df; padding: 7pt 8pt; }
        .ringkasan .akhir { background: #edf5f2; border-color: #a5c9bc; }
        .angka { display: block; color: #163b56; font-weight: bold; font-size: 17pt; margin-top: 2pt; }
        h2 { font-size: 12pt; margin: 0 0 6pt; color: #163b56; }
        .transaksi thead { display: table-header-group; }
        .transaksi th, .transaksi td { text-align: left; padding: 5pt 7pt; border-bottom: 0.5pt solid #d8e1e6; }
        .transaksi th { background: #edf2f5; font-size: 8.5pt; }
        .transaksi td { font-size: 9.5pt; }
        .transaksi tr { page-break-inside: avoid; }
        .transaksi .tanggal { width: 19%; }
        .transaksi .poin { width: 11%; text-align: right; }
        .transaksi .rincian td { padding-top: 3pt; padding-bottom: 3pt; color: #455864; }
        .transaksi .kosong { background: #f6f8f9; padding: 11pt 8pt; }
        .keterangan { color: #455864; font-size: 8.5pt; margin-top: 7pt; }
        .pengesahan { margin-top: 17pt; page-break-inside: avoid; }
        .tanggal-bagi { text-align: right; font-size: 9.5pt; margin: 0 0 8pt; }
        .tanda-tangan td { width: 33.33%; padding: 0 5pt; text-align: center; font-size: 9pt; }
        .ruang-tanda-tangan { height: 36pt; }
        .pejabat { font-weight: bold; }
        .nip { font-size: 8pt; color: #455864; }
    </style>
</head>
<body>
    @foreach ($laporan as $item)
        @php($anggota = $item['anggota'])
        <section class="{{ $loop->first ? '' : 'siswa-berikutnya' }}">
            <table class="kop" role="presentation" data-awal-anggota="{{ $anggota->id }}">
                <tr>
                    <td class="logo"><img src="logo-smpn2pp-cetak.jpg" alt="Logo sekolah"></td>
                    <td><p class="sekolah">SMP Negeri 2 Padang Panjang</p><p class="tujuan">Lampiran rapor untuk orang tua / wali siswa</p></td>
                    <td class="merek">NUSA.</td>
                </tr>
            </table>

            <h1>Rekap Poin Siswa</h1>
            <p class="periode">Tahun pelajaran {{ $tahunPelajaran->nama }} &middot; {{ $labelPeriode }}</p>

            <table class="identitas" role="presentation">
                <tr>
                    <td><p class="label">Nama siswa</p><p class="nama">{{ $anggota->siswa->nama_lengkap }}</p>
                        @if (filled($anggota->siswa->nis) && $anggota->siswa->nis !== '-')
                            <p class="label">NIS: {{ $anggota->siswa->nis }}</p>
                        @endif
                    </td>
                    <td class="kelas"><p class="label">Kelas</p><p class="nama">{{ $kelasDipilih->nama }}</p>
                        <p class="label">Nomor absen: {{ $anggota->nomor_absen ?? '-' }}</p>
                    </td>
                </tr>
            </table>

            <table class="ringkasan" role="presentation">
                <tr>
                    <td><span class="label">Saldo awal</span><strong class="angka">{{ $item['saldo_awal'] }}</strong></td>
                    <td><span class="label">Poin bertambah</span><strong class="angka">{{ $item['bertambah'] > 0 ? '+' : '' }}{{ $item['bertambah'] }}</strong></td>
                    <td><span class="label">Poin berkurang</span><strong class="angka">{{ $item['berkurang'] > 0 ? '-' : '' }}{{ $item['berkurang'] }}</strong></td>
                    <td class="akhir"><span class="label">Saldo akhir</span><strong class="angka">{{ $item['saldo_akhir'] }}</strong></td>
                </tr>
            </table>

            <h2>Rincian poin resmi</h2>
            <table class="transaksi">
                <thead><tr><th class="tanggal" scope="col">Tanggal tercatat</th><th scope="col">Keterangan</th><th class="poin" scope="col">Poin</th></tr></thead>
                <tbody>
                    @forelse ($item['transaksi'] as $baris)
                        <tr>
                            <td>{{ $baris['tanggal']->locale('id')->translatedFormat('j M Y') }}</td>
                            <td><strong>{{ $baris['rincian']->first() ?? $baris['label'] }}</strong>
                                @if ($baris['rincian']->isNotEmpty())
                                    <br><span class="label">{{ $baris['label'] }}@if ($baris['tanggal_kejadian'] && ! $baris['tanggal_kejadian']->isSameDay($baris['tanggal'])) &middot; Kejadian: {{ $baris['tanggal_kejadian']->locale('id')->translatedFormat('j M Y') }}@endif</span>
                                @endif
                            </td>
                            <td class="poin"><strong>{{ $baris['poin'] > 0 ? '+' : '' }}{{ $baris['poin'] }}</strong></td>
                        </tr>
                        @foreach ($baris['rincian']->slice(1) as $butir)
                            <tr class="rincian"><td></td><td>{{ $butir }}</td><td></td></tr>
                        @endforeach
                    @empty
                        <tr><td colspan="3" class="kosong">Tidak ada poin tercatat pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="keterangan">Saldo akhir adalah poin kedisiplinan yang masih tercatat sampai {{ $tanggalSelesai->locale('id')->translatedFormat('j F Y') }}. Poin ini bukan nilai akademik.</p>

            <table class="pengesahan" role="presentation">
                <tr><td>
                    <p class="tanggal-bagi">Padang Panjang, {{ $tanggalPembagian->locale('id')->translatedFormat('j F Y') }}</p>
                    <table class="tanda-tangan" role="presentation">
                        <tr>
                            @foreach (['wali_kelas' => 'Wali Kelas', 'guru_bk' => 'Guru BK', 'wakil_kesiswaan' => 'Wakil Kesiswaan'] as $peran => $label)
                                <td>
                                    <strong>{{ $label }}</strong>
                                    <div class="ruang-tanda-tangan"></div>
                                    <p class="pejabat">{{ $penandatangan[$peran]?->nama_lengkap ?: '................................' }}</p>
                                    @if (filled($penandatangan[$peran]?->nip))
                                        <p class="nip">NIP {{ $penandatangan[$peran]->nip }}</p>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </table>
                </td></tr>
            </table>
        </section>
    @endforeach
</body>
</html>
