<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Poin Siswa - {{ $kelasDipilih?->nama ?? $laporan->first()['siswa']->nama_lengkap }}</title>
    <style>
        @page { margin: 28pt {{ $marginSamping }}pt 49pt; }
        body { margin: 0; color: #232e37; font: 10pt/1.38 "DejaVu Sans", sans-serif; }
        h1, h2, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { vertical-align: top; word-wrap: break-word; }
        .siswa-berikutnya { page-break-before: always; }
        .kop { border-top: 2.5pt solid #184266; border-bottom: 0.6pt solid #d7e2e8; }
        .kop td { padding: 9pt 0 8pt; vertical-align: middle; }
        .kop .logo { width: 8.5%; }
        .kop img { width: 32pt; height: 32pt; }
        .sekolah { color: #184266; font-size: 10.5pt; font-weight: bold; }
        .meta { color: #4d5f6c; font-size: 8.5pt; }
        .merek { width: 13%; text-align: right; color: #184266; font-size: 15pt; font-weight: bold; }
        .merek span { color: #155b54; }
        .judul { margin: 14pt 0 9pt; }
        .judul td { vertical-align: bottom; }
        .label-rapor { color: #155b54; font-size: 8pt; font-weight: bold; }
        h1 { font-size: 22pt; line-height: 1.18; color: #184266; margin: 1pt 0 3pt; }
        .kol-periode { width: 32%; }
        .periode { border-left: 1.5pt solid #d6a347; padding-left: 7pt; }
        .periode strong { font-size: 9pt; }
        .identitas { background: #edf3f7; padding: 6pt 8pt; color: #4d5f6c; font-size: 9pt; margin-bottom: 15pt; }
        .identitas strong { color: #232e37; }
        h2 { color: #184266; font-size: 14pt; line-height: 1.23; }
        .bagian-rincian { margin-bottom: 6pt; page-break-after: avoid; }
        .bagian-rincian td { vertical-align: bottom; }
        .kanan { text-align: right; }
        .transaksi { border-top: 1.5pt solid #184266; }
        .transaksi thead { display: table-header-group; }
        .transaksi th, .transaksi td { text-align: left; padding: 6pt 8pt; border-bottom: 0.5pt solid #d7e2e8; }
        .transaksi th { background: #edf3f7; color: #184266; font-size: 8.5pt; }
        .transaksi td { font-size: 9.5pt; }
        .transaksi tr { page-break-inside: avoid; }
        .transaksi .tanggal { width: 19%; }
        .transaksi td.tanggal { color: #4d5f6c; font-size: 9pt; }
        .transaksi .poin { width: 11%; text-align: right; }
        .transaksi td.poin { color: #184266; font-weight: bold; font-size: 11pt; }
        .transaksi td.poin-negatif { color: #155b54; }
        .detail { color: #4d5f6c; font-size: 8.5pt; margin-top: 1pt; }
        .durasi { color: #8a4f18; }
        .transaksi .rincian td { padding-top: 3pt; padding-bottom: 3pt; color: #4d5f6c; }
        .transaksi .kosong { padding: 10pt 8pt; color: #4d5f6c; }
        .ringkasan { margin-top: 10pt; background: #eaf5f1; page-break-inside: avoid; }
        .ringkasan > tbody > tr > td { padding: 7pt 9pt; }
        .ringkasan h2 { font-size: 9pt; color: #155b54; margin-bottom: 3pt; }
        .mutasi td { width: 33%; padding-right: 4pt; }
        .mutasi strong { display: block; font-size: 11pt; margin-top: 1pt; }
        .saldo { width: 23%; vertical-align: middle; background: #155b54; color: #fff; }
        .saldo p { font-size: 8.5pt; }
        .saldo strong { font-size: 19pt; line-height: 1.1; }
        .pengesahan { margin-top: 19pt; page-break-inside: avoid; }
        .kepala-pengesahan td { padding-bottom: 5pt; border-bottom: 0.6pt solid #d7e2e8; }
        .kepala-pengesahan h2 { font-size: 9.5pt; }
        .tanda-tangan { margin-top: 8pt; }
        .tanda-tangan td { width: 33%; padding: 0 6pt; text-align: center; font-size: 9pt; }
        .jabatan { color: #184266; }
        .ruang-tanda-tangan { height: 34pt; border-bottom: 0.5pt solid #a0b3c0; margin-bottom: 4pt; }
        .nip { font-size: 8pt; color: #4d5f6c; }
        .ajakan-nusa { margin-top: 12pt; border-left: 2pt solid #155b54; background: #edf3f7; }
        .ajakan-nusa td { padding: 6pt 8pt; vertical-align: middle; }
        .ajakan-nusa .logo-nusa { width: 11%; text-align: center; }
        .ajakan-nusa .logo-nusa img { width: 30pt; height: 30pt; }
        .ajakan-nusa .isi-ajakan { border-left: 0.5pt solid #c4d5e0; }
        .ajakan-nusa h2 { font-size: 10pt; margin-bottom: 2pt; }
        .ajakan-nusa p { font-size: 8.5pt; }
    </style>
</head>
<body>
    @foreach ($laporan as $item)
        @php($siswa = $item['siswa'])
        <section class="{{ $loop->first ? '' : 'siswa-berikutnya' }}">
            <table class="kop" role="presentation" data-awal-siswa="{{ $siswa->id }}">
                <tr>
                    <td class="logo"><img src="logo-smpn2pp-cetak.jpg" alt="Logo SMP Negeri 2 Padang Panjang"></td>
                    <td>
                        <p class="sekolah">SMP Negeri 2 Padang Panjang</p>
                        <p class="meta">Kesiswaan &amp; Bimbingan Konseling</p>
                    </td>
                    <td class="merek">NUSA<span>.</span></td>
                </tr>
            </table>

            <table class="judul" role="presentation">
                <tr>
                    <td>
                        <p class="label-rapor">LAMPIRAN RAPOR</p>
                        <h1>Rekap Poin Siswa</h1>
                        <p class="meta">@if ($periode === 'semester')Semester {{ ucfirst($semester) }} &middot; @endif Tahun Pelajaran {{ $tahunPelajaran->nama }}</p>
                    </td>
                    <td class="kol-periode">
                        <div class="periode">
                            <p class="meta">Periode pencatatan</p>
                            <strong>{{ $tanggalMulai->locale('id')->translatedFormat('j M Y') }} s.d. {{ $tanggalSelesai->locale('id')->translatedFormat('j M Y') }}</strong>
                        </div>
                    </td>
                </tr>
            </table>
            <p class="identitas">
                Siswa <strong>{{ $siswa->nama_lengkap }}</strong>
                @if ($kelasDipilih) &nbsp;&middot;&nbsp; Kelas <strong>{{ $kelasDipilih->nama }}</strong> @endif
                @if ($item['anggota']?->nomor_absen) &nbsp;&middot;&nbsp; Absen <strong>{{ $item['anggota']->nomor_absen }}</strong> @endif
                @if (filled($siswa->nis) && $siswa->nis !== '-') &nbsp;&middot;&nbsp; NIS <strong>{{ $siswa->nis }}</strong> @endif
            </p>

            <table class="bagian-rincian" role="presentation">
                <tr><td><h2>Rincian poin resmi</h2></td><td class="kanan meta">{{ $item['transaksi']->count() }} catatan</td></tr>
            </table>
            <table class="transaksi">
                <thead><tr><th class="tanggal" scope="col">Tanggal</th><th scope="col">Keterangan</th><th class="poin" scope="col">Poin</th></tr></thead>
                <tbody>
                    @forelse ($item['transaksi'] as $baris)
                        @php($uraian = $baris['rincian']->first())
                        <tr>
                            <td class="tanggal">{{ $baris['tanggal']->locale('id')->translatedFormat('j M Y') }}</td>
                            <td>
                                <strong>{{ $uraian && $baris['jenis'] === 'pengurangan' ? 'Pengurangan poin: '.$uraian : ($uraian ?? $baris['label']) }}</strong>
                                @if ($baris['durasi_terlambat'] !== null)
                                    <p class="detail durasi">Durasi terlambat: <strong>{{ $baris['durasi_terlambat'] }} menit</strong></p>
                                @endif
                                @if ($baris['tanggal_kejadian'] && ! $baris['tanggal_kejadian']->isSameDay($baris['tanggal']))
                                    <p class="detail">Kejadian: {{ $baris['tanggal_kejadian']->locale('id')->translatedFormat('j M Y') }}</p>
                                @endif
                            </td>
                            <td @class(['poin', 'poin-negatif' => $baris['poin'] < 0])>{{ $baris['poin'] > 0 ? '+' : '' }}{{ $baris['poin'] }}</td>
                        </tr>
                        @foreach ($baris['rincian']->slice(1) as $butir)
                            <tr class="rincian"><td></td><td>{{ $butir }}</td><td></td></tr>
                        @endforeach
                    @empty
                        <tr><td colspan="3" class="kosong">Tidak ada poin tercatat pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <table class="ringkasan" role="presentation">
                <tbody>
                    <tr>
                        <td>
                            <h2>Ringkasan poin</h2>
                            <table class="mutasi" role="presentation">
                                <tr>
                                    <td><span class="meta">Saldo awal</span><strong>{{ $item['saldo_awal'] }}</strong></td>
                                    <td><span class="meta">Penambahan</span><strong>{{ $item['bertambah'] > 0 ? '+' : '' }}{{ $item['bertambah'] }}</strong></td>
                                    <td><span class="meta">Pengurangan</span><strong>{{ $item['berkurang'] > 0 ? '-' : '' }}{{ $item['berkurang'] }}</strong></td>
                                </tr>
                            </table>
                        </td>
                        <td class="saldo"><p>Saldo akhir</p><strong>{{ $item['saldo_akhir'] }}</strong> poin</td>
                    </tr>
                </tbody>
            </table>

            <table class="pengesahan" role="presentation">
                <tr><td>
                    <table class="kepala-pengesahan" role="presentation">
                        <tr>
                            <td><h2>Pengesahan</h2></td>
                            <td class="kanan meta">Padang Panjang, {{ $tanggalPembagian->locale('id')->translatedFormat('j F Y') }}</td>
                        </tr>
                    </table>
                    <table class="tanda-tangan" role="presentation">
                        <tr>
                            @foreach (['wali_kelas' => 'Wali Kelas', 'guru_bk' => 'Guru BK', 'wakil_kesiswaan' => 'Wakil Kesiswaan'] as $peran => $label)
                                <td>
                                    <strong class="jabatan">{{ $label }}</strong>
                                    <div class="ruang-tanda-tangan"></div>
                                    <p><strong>{{ $penandatangan[$peran]?->nama_lengkap ?: '................................' }}</strong></p>
                                    @if (filled($penandatangan[$peran]?->nip))
                                        <p class="nip">NIP {{ $penandatangan[$peran]->nip }}</p>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </table>
                    {{-- Keep the invitation in the same row as the signatures so it cannot occupy a page of its own. --}}
                    <table class="ajakan-nusa" role="presentation">
                        <tr>
                            <td class="logo-nusa"><img src="logo-nusa-cetak.jpg" alt="Logo NUSA"></td>
                            <td class="isi-ajakan">
                                <h2>Pantau perkembangan anak di NUSA</h2>
                                <p>Unduh <strong>NUSA SMPN 2 Padang Panjang</strong> di Google Play Store.</p>
                                <p class="meta">Masuk dengan akun orang tua untuk melihat rincian presensi dan poin anak.</p>
                            </td>
                        </tr>
                    </table>
                </td></tr>
            </table>
        </section>
    @endforeach
</body>
</html>
