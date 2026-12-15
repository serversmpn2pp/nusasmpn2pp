<?php

namespace Tests\Feature;

use App\Models\AbsensiSiswa;
use App\Models\AnggotaKelas;
use App\Models\AturanSanksiPoin;
use App\Models\ButirPelanggaranLaporan;
use App\Models\JenisPelanggaranSiswa;
use App\Models\KategoriPembinaanSiswa;
use App\Models\Kelas;
use App\Models\LaporanPembinaanSiswa;
use App\Models\Pegawai;
use App\Models\PendampinganSiswa;
use App\Models\Pengguna;
use App\Models\PenguranganPoinSiswa;
use App\Models\PenugasanGuruBkTingkat;
use App\Models\PenugasanGuruWaliSiswa;
use App\Models\Peran;
use App\Models\SanksiPoinSiswa;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Models\TransaksiPoinSiswa;
use App\Services\Pembinaan\DokumenRekapPoinService;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DokumenPoinSiswaTest extends TestCase
{
    use RefreshDatabase;

    public function test_laporan_individual_hanya_memuat_data_resmi_dan_penandatangan_otomatis(): void
    {
        $administrator = Pengguna::where('username', 'administrator')->firstOrFail();
        [$tahun, $kelas, $siswa, $waliKelas, $guruWali] = $this->buatSiswaLengkap();
        $guruBk = $this->buatAkunPeran('Guru BK Dokumen', '198001012010011001', 'bk')[0];

        $laporanResmi = $this->buatLaporan($tahun, $kelas, $siswa, 'PB-DOK-001', 'disahkan', 15);
        ButirPelanggaranLaporan::create([
            'laporan_pembinaan_siswa_id' => $laporanResmi->id,
            'jenis_pelanggaran_siswa_id' => JenisPelanggaranSiswa::firstOrFail()->id,
            'kode_pelanggaran' => 'A-01',
            'nama_pelanggaran' => 'Datang terlambat berulang',
            'tingkat' => 'ringan',
            'poin' => 15,
        ]);
        $laporanMenunggu = $this->buatLaporan($tahun, $kelas, $siswa, 'PB-DOK-002', 'pemeriksaan_bk', 20);

        TransaksiPoinSiswa::create([
            'siswa_id' => $siswa->id,
            'tahun_pelajaran_id' => $tahun->id,
            'laporan_pembinaan_siswa_id' => $laporanResmi->id,
            'kunci_sumber' => 'dokumen-poin:pelanggaran',
            'jenis' => 'pelanggaran',
            'poin' => 15,
            'keterangan' => 'Poin pelanggaran resmi.',
            'tercatat_pada' => '2026-08-10 08:00:00',
            'dibuat_oleh_pengguna_id' => $administrator->id,
        ]);
        $pengurangan = PenguranganPoinSiswa::create([
            'siswa_id' => $siswa->id,
            'tahun_pelajaran_id' => $tahun->id,
            'tanggal_kegiatan' => '2026-09-01',
            'jenis_kegiatan' => 'Menjadi petugas upacara',
            'deskripsi' => 'Melaksanakan tugas dengan baik.',
            'poin_pengurangan' => 5,
            'status' => 'disetujui',
            'disetujui_oleh_pegawai_id' => $guruBk->id,
            'diputuskan_pada' => '2026-09-01 10:00:00',
        ]);
        TransaksiPoinSiswa::create([
            'siswa_id' => $siswa->id,
            'tahun_pelajaran_id' => $tahun->id,
            'pengurangan_poin_siswa_id' => $pengurangan->id,
            'kunci_sumber' => 'dokumen-poin:pengurangan',
            'jenis' => 'pengurangan',
            'poin' => -5,
            'keterangan' => 'Pengurangan poin disetujui.',
            'tercatat_pada' => '2026-09-01 10:00:00',
            'dibuat_oleh_pengguna_id' => $administrator->id,
        ]);

        SanksiPoinSiswa::create([
            'siswa_id' => $siswa->id,
            'tahun_pelajaran_id' => $tahun->id,
            'aturan_sanksi_poin_id' => AturanSanksiPoin::firstOrFail()->id,
            'poin_saat_terpicu' => 15,
            'status' => 'diproses',
            'terpicu_pada' => '2026-08-11 08:00:00',
            'petugas_pegawai_id' => $guruBk->id,
        ]);
        PendampinganSiswa::create([
            'siswa_id' => $siswa->id,
            'tahun_pelajaran_id' => $tahun->id,
            'petugas_pegawai_id' => $guruWali->id,
            'jenis_tindakan' => 'pembinaan_wali',
            'tanggal_tindak_lanjut' => '2026-08-12',
            'catatan' => 'Pembinaan bersama guru wali.',
            'status' => 'selesai',
            'hasil' => 'Siswa berkomitmen datang lebih awal.',
            'selesai_pada' => '2026-08-12 10:00:00',
            'dibuat_oleh_pengguna_id' => $administrator->id,
        ]);

        $this->actingAs($administrator)
            ->get(route('dokumen-poin-siswa.laporan', [
                'siswa' => $siswa,
                'tahun_pelajaran_id' => $tahun->id,
                'periode' => 'semester',
                'semester' => 'ganjil',
            ]))
            ->assertOk()
            ->assertSee('LAPORAN POIN INDIVIDUAL SISWA')
            ->assertSee($siswa->nama_lengkap)
            ->assertSee($laporanResmi->nomor_laporan)
            ->assertDontSee($laporanMenunggu->nomor_laporan)
            ->assertSee('Datang terlambat berulang')
            ->assertSee('Menjadi petugas upacara')
            ->assertSee('Siswa berkomitmen datang lebih awal.')
            ->assertSee($guruBk->nama_lengkap)
            ->assertSee($waliKelas->nama_lengkap)
            ->assertSee($guruWali->nama_lengkap)
            ->assertSee('Total poin terkini')
            ->assertSee('Tanggal pembagian')
            ->assertSee(route('dokumen-poin-siswa.cetak-siswa', $siswa))
            ->assertSee('10');
    }

    public function test_pdf_individual_hanya_mencantumkan_durasi_keterlambatan_yang_tercatat(): void
    {
        [$tahun, $kelas, $siswa, $waliKelas] = $this->buatSiswaLengkap();
        $siswa->update(['nama_lengkap' => 'Nadia Kirana Putri']);
        $kelas->anggotaKelas()->where('siswa_id', $siswa->id)->update(['nomor_absen' => 8]);
        [$bk] = $this->buatAkunPeran('Rini Adelia, S.Pd.', '198001012010011001', 'bk');
        $this->buatAkunPeran('Hadi Pranata, M.Pd.', '197701012003011002', 'wakil_pimpinan_kesiswaan');
        $this->tetapkanBk($kelas, $bk);
        $manual = AbsensiSiswa::create([
            'tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'siswa_id' => $siswa->id,
            'tanggal' => '2026-11-13', 'sumber' => 'manual', 'jam_masuk' => '06:22:00',
            'status_kehadiran' => 'hadir', 'status_masuk' => 'terlambat', 'menit_terlambat' => 5,
            'alasan_hadir_manual' => 'tidak_membawa_kartu', 'sanksi_manual_menit' => 5,
        ]);
        $jenisPelanggaranId = JenisPelanggaranSiswa::firstOrFail()->id;

        foreach ([
            ['2026-09-07', 'Terlambat masuk sekolah', 'terlambat', 4, null, 15],
            ['2026-10-05', 'Terlambat masuk sekolah', null, 11, null, 15],
            ['2026-10-19', 'Terlambat tanpa durasi', 'terlambat', null, null, 15],
            ['2026-11-13', 'Presensi manual: sanksi kartu', 'terlambat', 5, $manual->id, 5],
            ['2026-11-23', 'Tidak membawa kartu pelajar', LaporanPembinaanSiswa::PRESENSI_TANPA_KARTU, null, null, 5],
        ] as $i => [$tanggal, $nama, $jenis, $menit, $absensiId, $poin]) {
            $resmi = $this->buatLaporan($tahun, $kelas, $siswa, 'IND-PDF-'.$i, 'disahkan', $poin);
            $resmi->update([
                'tanggal_kejadian' => $tanggal, 'sumber_laporan' => 'absensi_otomatis', 'jenis_presensi_otomatis' => $jenis,
                'menit_terlambat_tercatat' => $menit, 'absensi_siswa_id' => $absensiId,
            ]);
            $resmi->butirPelanggaranLaporan()->create([
                'jenis_pelanggaran_siswa_id' => $jenisPelanggaranId, 'kode_pelanggaran' => 'IND-PDF',
                'nama_pelanggaran' => $nama, 'tingkat' => 'ringan', 'poin' => $poin,
            ]);
            $this->buatTransaksiKelas($kelas, $siswa, 'ind-pdf-'.$i, $poin, $tanggal.' 08:00:00', [
                'laporan_pembinaan_siswa_id' => $resmi->id,
            ]);
        }
        $lain = $this->tambahSiswaKelas($kelas, 'Nama Siswa Lain', 9);
        $this->buatTransaksiKelas($kelas, $lain, 'ind-pdf-lain', 50, '2026-10-10 08:00:00');
        $rekap = app(DokumenRekapPoinService::class)->laporanSiswa(
            $siswa, $tahun, Carbon::parse('2026-09-01'), Carbon::parse('2026-12-15')->endOfDay(),
        );
        $this->assertSame([4, 11, null, null, null], $rekap['transaksi']->pluck('durasi_terlambat')->all());
        $this->assertSame(55, $rekap['saldo_akhir']);

        $filter = [
            'siswa' => $siswa, 'tahun_pelajaran_id' => $tahun->id, 'periode' => 'rentang',
            'tanggal_mulai' => '2026-09-01', 'tanggal_selesai' => '2026-12-15', 'tanggal_pembagian' => '2026-12-16',
        ];
        $response = $this->actingAs($waliKelas->pengguna)->get(route('dokumen-poin-siswa.cetak-siswa', $filter))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('rekap-poin-nadia-kirana-putri-2026-09-01-sd-2026-12-15.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(1, preg_match_all('~/Type\s*/Page\b~', $response->getContent()));

        if (getenv('NUSA_CHECK_PDF_POIN')) {
            file_put_contents(storage_path('framework/testing/nusa-rekap-poin-individual.pdf'), $response->getContent());
        }

        $this->getJson(route('dokumen-poin-siswa.cetak-siswa', [...$filter, 'tanggal_pembagian' => 'bukan-tanggal']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_pembagian');
    }

    public function test_dua_jenis_surat_dibuat_dari_data_siswa_dan_jadwal_pemanggilan_wajib(): void
    {
        $administrator = Pengguna::where('username', 'administrator')->firstOrFail();
        [$tahun, $kelas, $siswa] = $this->buatSiswaLengkap();
        [$kepalaSekolah] = $this->buatAkunPeran('Kepala Sekolah Dokumen', '197501012001011001', 'pimpinan');
        [$wakilKesiswaan] = $this->buatAkunPeran('Wakil Kesiswaan Dokumen', '197701012003011002', 'wakil_pimpinan_kesiswaan');
        $laporan = $this->buatLaporan($tahun, $kelas, $siswa, 'PB-SRT-001', 'disahkan', 10);
        ButirPelanggaranLaporan::create([
            'laporan_pembinaan_siswa_id' => $laporan->id,
            'jenis_pelanggaran_siswa_id' => JenisPelanggaranSiswa::firstOrFail()->id,
            'kode_pelanggaran' => 'B-01',
            'nama_pelanggaran' => 'Tidak mematuhi tata tertib',
            'tingkat' => 'ringan',
            'poin' => 10,
        ]);
        TransaksiPoinSiswa::create([
            'siswa_id' => $siswa->id,
            'tahun_pelajaran_id' => $tahun->id,
            'laporan_pembinaan_siswa_id' => $laporan->id,
            'kunci_sumber' => 'dokumen-surat:poin',
            'jenis' => 'pelanggaran',
            'poin' => 10,
            'keterangan' => 'Poin surat orang tua.',
            'tercatat_pada' => '2026-08-10 08:00:00',
            'dibuat_oleh_pengguna_id' => $administrator->id,
        ]);

        $this->actingAs($administrator)
            ->get(route('dokumen-poin-siswa.surat', [
                'siswa' => $siswa,
                'tahun_pelajaran_id' => $tahun->id,
            ]))
            ->assertOk()
            ->assertSee('Buat Surat Orang Tua')
            ->assertSee('Surat Pemberitahuan Poin')
            ->assertSee('Surat Pemanggilan Orang Tua')
            ->assertSee('Bapak Dokumen / Ibu Dokumen');

        $this->get(route('dokumen-poin-siswa.cetak-surat', [
            'siswa' => $siswa,
            'tahun_pelajaran_id' => $tahun->id,
            'jenis_surat' => 'pemberitahuan',
            'nomor_surat' => '421.3/001/SMPN2/2026',
            'tanggal_surat' => '2026-08-15',
            'nama_penerima' => 'Bapak Dokumen',
            'alamat_penerima' => 'Padang Panjang',
        ]))
            ->assertOk()
            ->assertSee('Pemberitahuan Perkembangan Poin Siswa')
            ->assertSee('421.3/001/SMPN2/2026')
            ->assertSee('Tidak mematuhi tata tertib')
            ->assertSee($kepalaSekolah->nama_lengkap)
            ->assertSee($wakilKesiswaan->nama_lengkap);

        $this->get(route('dokumen-poin-siswa.cetak-surat', [
            'siswa' => $siswa,
            'tahun_pelajaran_id' => $tahun->id,
            'jenis_surat' => 'pemanggilan',
            'tanggal_surat' => '2026-08-15',
            'nama_penerima' => 'Bapak Dokumen',
        ]))->assertSessionHasErrors(['tanggal_pertemuan', 'jam_pertemuan', 'tempat_pertemuan', 'keperluan']);

        $this->get(route('dokumen-poin-siswa.cetak-surat', [
            'siswa' => $siswa,
            'tahun_pelajaran_id' => $tahun->id,
            'jenis_surat' => 'pemanggilan',
            'tanggal_surat' => '2026-08-15',
            'nama_penerima' => 'Bapak Dokumen',
            'tanggal_pertemuan' => '2026-08-20',
            'jam_pertemuan' => '09:00',
            'tempat_pertemuan' => 'Ruang BK',
            'keperluan' => 'Membahas pembinaan siswa.',
        ]))
            ->assertOk()
            ->assertSee('Pemanggilan Orang Tua/Wali Siswa')
            ->assertSee('Ruang BK')
            ->assertSee('09:00 WIB');
    }

    public function test_guru_wali_tidak_dapat_mencetak_dokumen_siswa_di_luar_tugasnya(): void
    {
        [$tahun, $kelas, $siswaDitugaskan, , $guruWali] = $this->buatSiswaLengkap();
        $siswaLain = Siswa::create([
            'nama_lengkap' => 'Siswa Di Luar Dokumen',
            'nis' => 'DOK-002',
            'nisn' => '0077000002',
            'aktif' => true,
        ]);
        AnggotaKelas::create([
            'tahun_pelajaran_id' => $tahun->id,
            'kelas_id' => $kelas->id,
            'siswa_id' => $siswaLain->id,
            'status_keanggotaan' => 'aktif',
            'tanggal_masuk' => $tahun->tanggal_mulai,
        ]);
        $akunGuruWali = $guruWali->pengguna;

        $this->actingAs($akunGuruWali)
            ->get(route('dokumen-poin-siswa.laporan', [
                'siswa' => $siswaDitugaskan,
                'tahun_pelajaran_id' => $tahun->id,
            ]))->assertOk();

        $this->get(route('dokumen-poin-siswa.cetak-siswa', [
            'siswa' => $siswaDitugaskan,
            'tahun_pelajaran_id' => $tahun->id,
        ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->get(route('dokumen-poin-siswa.cetak-siswa', [
            'siswa' => $siswaLain,
            'tahun_pelajaran_id' => $tahun->id,
        ]))->assertForbidden();

        $this->get(route('dokumen-poin-siswa.laporan', [
            'siswa' => $siswaLain,
            'tahun_pelajaran_id' => $tahun->id,
        ]))->assertForbidden();

        $this->get(route('dokumen-poin-siswa.surat', [
            'siswa' => $siswaLain,
            'tahun_pelajaran_id' => $tahun->id,
        ]))->assertForbidden();
    }

    public function test_pratinjau_kelas_mencakup_siswa_tanpa_poin_dan_hanya_rincian_resmi(): void
    {
        [$tahun, $kelas, $siswa, $waliKelas] = $this->buatSiswaLengkap();
        $tanpaPoin = $this->tambahSiswaKelas($kelas, 'Siswa Tanpa Poin', 2);
        $saldoNol = $this->tambahSiswaKelas($kelas, 'Siswa Saldo Nol', 3);
        $this->tambahSiswaKelas($kelas, 'Siswa Sudah Pindah', 4, 'pindah');
        $kelas->anggotaKelas()->update(['nomor_absen' => null]);
        foreach ([$siswa, $tanpaPoin, $saldoNol] as $indeks => $murid) {
            $kelas->anggotaKelas()->where('siswa_id', $murid->id)->update(['nomor_absen' => $indeks + 1]);
        }
        [$bk] = $this->buatAkunPeran('Guru BK Tingkat Delapan', '198001012010011001', 'bk');
        [$bkLain] = $this->buatAkunPeran('Guru BK Tingkat Sembilan', '198001012010011002', 'bk');
        [$wakil] = $this->buatAkunPeran('Wakil Kesiswaan Uji', '197701012003011002', 'wakil_pimpinan_kesiswaan');
        $this->tetapkanBk($kelas, $bk);
        $this->tetapkanBk($kelas, $bkLain, 9);

        $resmi = $this->buatLaporan($tahun, $kelas, $siswa, 'PKEL-001', 'disahkan', 15);
        $batal = $this->buatLaporan($tahun, $kelas, $siswa, 'PKEL-002', 'dibatalkan', 12);
        $resmi->update(['jenis_presensi_otomatis' => 'terlambat', 'menit_terlambat_tercatat' => 7]);
        $batal->update(['jenis_presensi_otomatis' => 'terlambat', 'menit_terlambat_tercatat' => 19]);
        $this->buatLaporan($tahun, $kelas, $siswa, 'PKEL-DRAF', 'pemeriksaan_bk', 98);
        foreach ([[$resmi, 'Terlambat masuk sekolah'], [$batal, 'Butir dari laporan yang dibatalkan']] as [$laporan, $label]) {
            $laporan->butirPelanggaranLaporan()->create([
                'jenis_pelanggaran_siswa_id' => JenisPelanggaranSiswa::firstOrFail()->id,
                'kode_pelanggaran' => 'PKEL', 'nama_pelanggaran' => $label, 'tingkat' => 'ringan', 'poin' => $laporan->total_poin,
            ]);
        }
        $pengurangan = PenguranganPoinSiswa::create([
            'siswa_id' => $siswa->id, 'tahun_pelajaran_id' => $tahun->id, 'tanggal_kegiatan' => '2026-09-03',
            'jenis_kegiatan' => 'Menjadi petugas upacara', 'deskripsi' => 'Rincian internal kegiatan pengurangan',
            'poin_pengurangan' => 5, 'status' => 'disetujui',
        ]);
        $this->buatTransaksiKelas($kelas, $siswa, 'saldo-awal', 4, '2026-08-20 08:00:00');
        $this->buatTransaksiKelas($kelas, $siswa, 'resmi', 15, '2026-09-02 08:00:00', ['laporan_pembinaan_siswa_id' => $resmi->id]);
        $this->buatTransaksiKelas($kelas, $siswa, 'pengurangan', -5, '2026-09-03 08:00:00', [
            'jenis' => 'pengurangan', 'pengurangan_poin_siswa_id' => $pengurangan->id,
        ]);
        $this->buatTransaksiKelas($kelas, $siswa, 'batal-masuk', 12, '2026-09-05 08:00:00', ['laporan_pembinaan_siswa_id' => $batal->id]);
        $this->buatTransaksiKelas($kelas, $siswa, 'batal-koreksi', -12, '2026-09-06 08:00:00', [
            'jenis' => 'pembatalan', 'laporan_pembinaan_siswa_id' => $batal->id,
        ]);
        $this->buatTransaksiKelas($kelas, $siswa, 'setelah-batas', 50, '2026-12-16 08:00:00');
        $this->buatTransaksiKelas($kelas, $saldoNol, 'nol-masuk', 7, '2026-12-15 23:59:00');
        $this->buatTransaksiKelas($kelas, $saldoNol, 'nol-keluar', -7, '2026-12-15 23:59:10', ['jenis' => 'penyesuaian']);

        $filter = ['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'periode' => 'rentang',
            'tanggal_mulai' => '2026-09-01', 'tanggal_selesai' => '2026-12-15', 'tanggal_pembagian' => '2026-12-16'];
        $this->actingAs($waliKelas->pengguna)->get(route('rekap-poin-siswa.index', ['kelas_id' => $kelas->id]))
            ->assertOk()->assertSeeText('Cetak per Kelas');
        $response = $this->get(route('dokumen-poin-siswa.kelas', $filter))
            ->assertOk()->assertSeeText('Siswa Tanpa Poin')->assertSeeText('Siswa Saldo Nol')
            ->assertDontSeeText('Siswa Sudah Pindah')->assertSeeText('Pembagian 16 Desember 2026')
            ->assertSeeText($bk->nama_lengkap)->assertDontSeeText($bkLain->nama_lengkap)->assertSeeText($wakil->nama_lengkap);
        $data = $response->original->getData();
        $laporan = $data['laporan']->keyBy('anggota.siswa_id');
        $this->assertSame([$siswa->id, $tanpaPoin->id, $saldoNol->id], $laporan->keys()->all());
        $rekap = $laporan[$siswa->id];
        $this->assertSame(4, $rekap['saldo_awal']);
        $this->assertSame(27, $rekap['bertambah']);
        $this->assertSame(17, $rekap['berkurang']);
        $this->assertSame(14, $rekap['saldo_akhir']);
        $this->assertCount(4, $rekap['transaksi']);
        $this->assertSame([7, null, null, null], $rekap['transaksi']->pluck('durasi_terlambat')->all());
        $this->assertSame(0, $laporan[$saldoNol->id]['saldo_akhir']);
        $this->assertCount(2, $laporan[$saldoNol->id]['transaksi']);
        $this->assertTrue($laporan[$tanpaPoin->id]['transaksi']->isEmpty());

        $html = view('dokumen-poin-siswa.rekap-pdf', $data + ['marginSamping' => 38])->render();
        $this->assertStringContainsString('Terlambat masuk sekolah', $html);
        $this->assertStringContainsString('Durasi terlambat: <strong>7 menit</strong>', $html);
        $this->assertSame(1, substr_count($html, 'Durasi terlambat:'));
        $this->assertLessThan(strpos($html, 'Ringkasan poin'), strpos($html, 'Rincian poin resmi'));
        $this->assertStringContainsString('Menjadi petugas upacara', $html);
        $this->assertStringContainsString('Koreksi poin resmi', $html);
        $this->assertStringContainsString('Tidak ada poin tercatat pada periode ini.', $html);
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $bagianSiswa = $xpath->query('/html/body/section');
        $this->assertCount(3, $bagianSiswa);
        foreach ($bagianSiswa as $bagian) {
            $this->assertCount(1, $xpath->query('.//table[@class="ajakan-nusa"]', $bagian));
            $ajakan = $xpath->query('./table[@class="pengesahan"]//table[@class="tanda-tangan"]/following-sibling::table[@class="ajakan-nusa"]', $bagian);
            $this->assertCount(1, $ajakan);
            $this->assertStringContainsString('NUSA SMPN 2 Padang Panjang di Google Play Store.', $ajakan->item(0)->textContent);
            $this->assertSame('logo-nusa-cetak.jpg', $xpath->evaluate('string(.//img/@src)', $ajakan->item(0)));
        }
        foreach (['PKEL-DRAF', 'Butir dari laporan yang dibatalkan', 'Kronologi untuk dokumen poin siswa', 'Catatan transaksi internal', 'Rincian internal kegiatan pengurangan'] as $privat) {
            $this->assertStringNotContainsString($privat, $html);
        }
        if (getenv('NUSA_CHECK_PDF_POIN')) {
            file_put_contents(storage_path('framework/testing/nusa-rekap-poin-preview.html'), $response->getContent());
        }
        $this->get(route('dokumen-poin-siswa.cetak-kelas', $filter))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_cetak_kelas_memeriksa_cakupan_dan_pilihan_penandatangan_di_server(): void
    {
        [$tahun, $kelas, , $waliKelas, $guruWali] = $this->buatSiswaLengkap();
        $lain = Kelas::create(['tahun_pelajaran_id' => $tahun->id, 'nama' => 'IX.A', 'tingkat' => 9, 'aktif' => true]);
        [$bk] = $this->buatAkunPeran('Guru BK A', '198001012010011001', 'bk');
        [$bkCadangan] = $this->buatAkunPeran('Guru BK B', '198001012010011002', 'bk');
        [$bkLain] = $this->buatAkunPeran('Guru BK C', '198001012010011003', 'bk');
        $this->tetapkanBk($kelas, $bk);
        $this->tetapkanBk($kelas, $bkCadangan);
        $this->tetapkanBk($lain, $bkLain);
        $filter = ['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'tanggal_pembagian' => '2026-12-16'];

        $this->actingAs($guruWali->pengguna)->get(route('dokumen-poin-siswa.kelas', $filter))->assertForbidden();
        $this->get(route('dokumen-poin-siswa.cetak-kelas', $filter))->assertForbidden();
        $this->actingAs($waliKelas->pengguna)->get(route('dokumen-poin-siswa.kelas', [...$filter, 'kelas_id' => $lain->id]))->assertForbidden();
        $this->actingAs($bk->pengguna)->get(route('dokumen-poin-siswa.cetak-kelas', [...$filter, 'kelas_id' => $lain->id]))->assertForbidden();
        $this->get(route('dokumen-poin-siswa.kelas', $filter))->assertOk()
            ->assertSeeText($bk->nama_lengkap)->assertSeeText($bkCadangan->nama_lengkap)->assertDontSeeText($bkLain->nama_lengkap);
        $this->getJson(route('dokumen-poin-siswa.cetak-kelas', $filter))->assertUnprocessable()->assertJsonValidationErrors('guru_bk_id');
        $this->getJson(route('dokumen-poin-siswa.cetak-kelas', [...$filter, 'guru_bk_id' => $bkLain->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('guru_bk_id');
        $this->getJson(route('dokumen-poin-siswa.cetak-kelas', [...$filter, 'guru_bk_id' => $bkCadangan->id, 'wakil_kesiswaan_id' => $bk->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('wakil_kesiswaan_id');
        $this->get(route('dokumen-poin-siswa.cetak-kelas', [...$filter, 'guru_bk_id' => $bkCadangan->id]))->assertOk();
    }

    public function test_pdf_per_kelas_memuat_halaman_lanjutan_dan_memulai_siswa_berikut_di_halaman_baru(): void
    {
        [$tahun, $kelas, $siswa, $waliKelas] = $this->buatSiswaLengkap();
        $siswa->update(['nama_lengkap' => 'Alya Maharani Putri']);
        $kelas->anggotaKelas()->where('siswa_id', $siswa->id)->update(['nomor_absen' => 1]);
        $bima = $this->tambahSiswaKelas($kelas, 'Bima Pratama', 2);
        $this->tambahSiswaKelas($kelas, 'Citra Nadhira', 3);
        [$bk] = $this->buatAkunPeran('Rina Mayang, S.Pd.', '198001012010011001', 'bk');
        $this->buatAkunPeran('Surya Putra, M.Pd.', '197701012003011002', 'wakil_pimpinan_kesiswaan');
        $this->tetapkanBk($kelas, $bk);

        $jenisPelanggaranId = JenisPelanggaranSiswa::firstOrFail()->id;
        foreach ([[$siswa, 26], [$bima, 14]] as [$murid, $jumlahTransaksi]) {
            $resmi = $this->buatLaporan($tahun, $kelas, $murid, 'PKEL-PDF-'.$murid->id, 'disahkan', 2);
            $resmi->update(['tanggal_kejadian' => '2026-08-01']);
            $resmi->butirPelanggaranLaporan()->create([
                'jenis_pelanggaran_siswa_id' => $jenisPelanggaranId,
                'kode_pelanggaran' => 'PKEL', 'nama_pelanggaran' => 'Datang setelah bel masuk sekolah', 'tingkat' => 'ringan', 'poin' => 2,
            ]);
            for ($i = 1; $i <= $jumlahTransaksi; $i++) {
                $this->buatTransaksiKelas($kelas, $murid, 'panjang-'.$murid->id.'-'.$i, 2, sprintf('2026-08-%02d 10:00:00', $i), [
                    'laporan_pembinaan_siswa_id' => $resmi->id,
                ]);
            }
        }

        $response = $this->actingAs($waliKelas->pengguna)->get(route('dokumen-poin-siswa.cetak-kelas', [
            'tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'semester' => 'ganjil', 'tanggal_pembagian' => '2026-12-16',
        ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThanOrEqual(6, preg_match_all('~/Type\s*/Page\b~', $pdf));

        if (getenv('NUSA_CHECK_PDF_POIN')) {
            file_put_contents(storage_path('framework/testing/nusa-rekap-poin-contoh.pdf'), $pdf);
        }
    }

    private function tambahSiswaKelas(Kelas $kelas, string $nama, int $nomor, string $status = 'aktif'): Siswa
    {
        $siswa = Siswa::create(['nama_lengkap' => $nama, 'nis' => 'KEL-'.$nomor, 'aktif' => true]);
        $kelas->anggotaKelas()->create(['tahun_pelajaran_id' => $kelas->tahun_pelajaran_id,
            'siswa_id' => $siswa->id, 'nomor_absen' => $nomor, 'status_keanggotaan' => $status]);

        return $siswa;
    }

    private function tetapkanBk(Kelas $kelas, Pegawai $pegawai, ?int $tingkat = null): void
    {
        PenugasanGuruBkTingkat::create(['tahun_pelajaran_id' => $kelas->tahun_pelajaran_id, 'pegawai_id' => $pegawai->id,
            'tingkat' => $tingkat ?? $kelas->tingkat, 'tanggal_mulai' => '2026-07-01', 'aktif' => true]);
    }

    private function buatTransaksiKelas(Kelas $kelas, Siswa $siswa, string $kunci, int $poin, string $tanggal, array $tambahan = []): void
    {
        TransaksiPoinSiswa::create($tambahan + ['tahun_pelajaran_id' => $kelas->tahun_pelajaran_id, 'siswa_id' => $siswa->id,
            'kunci_sumber' => 'uji-poin-kelas:'.$kunci, 'jenis' => 'pelanggaran', 'poin' => $poin,
            'keterangan' => 'Catatan transaksi internal', 'tercatat_pada' => $tanggal]);
    }

    private function buatSiswaLengkap(): array
    {
        $tahun = TahunPelajaran::create([
            'nama' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'aktif' => true,
        ]);
        [$waliKelas] = $this->buatAkunPeran('Wali Kelas Dokumen', '198201012012011002', 'wali_kelas');
        [$guruWali, $akunGuruWali] = $this->buatAkunPeran('Guru Wali Dokumen', '198301012013011003', 'guru_wali');
        $kelas = Kelas::create([
            'tahun_pelajaran_id' => $tahun->id,
            'wali_kelas_id' => $waliKelas->id,
            'nama' => 'VIII.D',
            'tingkat' => 8,
            'kapasitas' => 32,
            'aktif' => true,
        ]);
        $siswa = Siswa::create([
            'nama_lengkap' => 'Siswa Dokumen Individual',
            'nis' => 'DOK-001',
            'nisn' => '0077000001',
            'nama_ayah' => 'Bapak Dokumen',
            'nama_ibu' => 'Ibu Dokumen',
            'alamat' => 'Padang Panjang',
            'aktif' => true,
        ]);
        AnggotaKelas::create([
            'tahun_pelajaran_id' => $tahun->id,
            'kelas_id' => $kelas->id,
            'siswa_id' => $siswa->id,
            'status_keanggotaan' => 'aktif',
            'tanggal_masuk' => $tahun->tanggal_mulai,
        ]);
        PenugasanGuruWaliSiswa::create([
            'siswa_id' => $siswa->id,
            'guru_wali_pegawai_id' => $guruWali->id,
            'tanggal_mulai' => $tahun->tanggal_mulai,
            'aktif' => true,
            'dibuat_oleh_pengguna_id' => Pengguna::where('username', 'administrator')->value('id'),
        ]);

        $akunGuruWali->load('daftarPeran');

        return [$tahun, $kelas, $siswa, $waliKelas, $guruWali];
    }

    private function buatLaporan(
        TahunPelajaran $tahun,
        Kelas $kelas,
        Siswa $siswa,
        string $nomor,
        string $statusVerifikasi,
        int $poin,
    ): LaporanPembinaanSiswa {
        return LaporanPembinaanSiswa::create([
            'nomor_laporan' => $nomor,
            'jenis_laporan' => 'pelanggaran',
            'tanggal_kejadian' => '2026-08-10',
            'tempat_kejadian' => 'Gerbang sekolah',
            'siswa_id' => $siswa->id,
            'kategori_pembinaan_siswa_id' => KategoriPembinaanSiswa::firstOrFail()->id,
            'tahun_pelajaran_id' => $tahun->id,
            'kelas_id' => $kelas->id,
            'anggota_kelas_id' => AnggotaKelas::where('siswa_id', $siswa->id)->value('id'),
            'tingkat' => 'ringan',
            'status' => 'selesai',
            'status_verifikasi' => $statusVerifikasi,
            'total_poin' => $poin,
            'kronologi' => 'Kronologi untuk dokumen poin siswa.',
            'dibuat_oleh_pengguna_id' => Pengguna::where('username', 'administrator')->value('id'),
        ]);
    }

    private function buatAkunPeran(string $nama, string $nip, string $kodePeran): array
    {
        $pegawai = Pegawai::create([
            'nama_lengkap' => $nama,
            'nip' => $nip,
            'aktif' => true,
        ]);
        $akun = Pengguna::create([
            'pegawai_id' => $pegawai->id,
            'nama' => $nama,
            'username' => $nip,
            'kata_sandi' => 'KataSandi-Uji-2026',
            'peran' => 'pegawai',
            'aktif' => true,
        ]);
        $akun->daftarPeran()->attach(Peran::where('kode', $kodePeran)->firstOrFail());
        $pegawai->setRelation('pengguna', $akun);

        return [$pegawai, $akun];
    }
}
