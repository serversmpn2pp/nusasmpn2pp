<?php

namespace Tests\Feature;

use App\Models\AbsensiSiswa;
use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\JawabanPesertaUjianCbt;
use App\Models\JenisUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Models\KehadiranRaporSts;
use App\Models\Kelas;
use App\Models\KelasUjianCbt;
use App\Models\KomponenNilai;
use App\Models\MataPelajaran;
use App\Models\NilaiSiswa;
use App\Models\Pegawai;
use App\Models\PengaturanAbsensi;
use App\Models\PengecualianRaporSts;
use App\Models\PublikasiNilaiSiswa;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PesertaUjianCbt;
use App\Models\RaporStsKelas;
use App\Models\RiwayatRemedialSts;
use App\Models\Siswa;
use App\Models\SoalCbt;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use App\Services\Absensi\KoreksiPresensiSiswaService;
use App\Services\Cbt\KoreksiOtomatisCbtService;
use App\Services\Cbt\PengacakPenyajianCbt;
use App\Services\Cbt\RekapHasilUjianCbtService;
use App\Services\Cbt\TerapkanNilaiCbtService;
use App\Services\Nilai\LegerStsService;
use App\Services\Nilai\RaporStsService;
use App\Services\Nilai\RekapNilaiRaporService;
use App\Services\Nilai\StsManualService;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class RaporStsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Driver pdo_sqlite diperlukan.');
        }
        $this->artisan('migrate:fresh');
        Carbon::setTestNow('2026-09-26 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_keterlambatan_rapor_mengikuti_periode_siswa_dan_tahun_pelajaran(): void
    {
        $d = $this->fondasi();
        $tahunLain = TahunPelajaran::create(['nama' => '2025/2026', 'tanggal_mulai' => '2025-07-01', 'tanggal_selesai' => '2026-06-30', 'aktif' => false]);
        foreach ([
            ['2026-08-02', 'hadir', 500],
            ['2026-08-03', 'hadir', 10],
            ['2026-08-04', 'hadir', 0],
            ['2026-08-05', 'hadir', 0],
            ['2026-08-06', 'sakit', 11],
            ['2026-08-07', 'izin', 13],
            ['2026-08-08', 'alfa', 17],
            ['2026-08-09', 'hadir', 123, $tahunLain->id],
            ['2026-08-10', 'hadir', 25],
            ['2026-08-11', 'hadir', 400],
        ] as $record) {
            [$tanggal, $status, $menit] = $record;
            AbsensiSiswa::create(['tanggal' => $tanggal, 'tahun_pelajaran_id' => $record[3] ?? $d['tahun']->id,
                'kelas_id' => $d['kelas']->id, 'anggota_kelas_id' => $d['anggota'][0]->id,
                'siswa_id' => $d['anggota'][0]->siswa_id, 'status_kehadiran' => $status, 'menit_terlambat' => $menit]);
        }
        AbsensiSiswa::create(['tanggal' => '2026-08-03', 'tahun_pelajaran_id' => $d['tahun']->id,
            'kelas_id' => $d['kelas']->id, 'anggota_kelas_id' => $d['anggota'][1]->id,
            'siswa_id' => $d['anggota'][1]->siswa_id, 'status_kehadiran' => 'hadir', 'menit_terlambat' => 12]);
        $sebelum = AbsensiSiswa::orderBy('id')->get()->toArray();
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-08-03', 'tanggal_akhir_presensi' => '2026-08-10']);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(['jumlah' => 2, 'total_menit' => 35], $laporan['baris'][0]['keterlambatan']);
        $this->assertSame(['jumlah' => 1, 'total_menit' => 12], $laporan['baris'][1]['keterlambatan']);
        $this->assertSame(['sakit' => 1, 'izin' => 1, 'alfa' => 1], $laporan['baris'][0]['kehadiran']);

        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-08-07', 'tanggal_akhir_presensi' => '2026-08-10']);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(['jumlah' => 1, 'total_menit' => 25], $laporan['baris'][0]['keterlambatan']);
        $this->assertSame(['jumlah' => 0, 'total_menit' => 0], $laporan['baris'][1]['keterlambatan']);
        $this->assertSame($sebelum, AbsensiSiswa::orderBy('id')->get()->toArray());
    }

    public function test_keterlambatan_tampil_di_rekap_pratinjau_dan_cetak_serta_mengikuti_koreksi_presensi(): void
    {
        $d = $this->fondasi();
        PengaturanAbsensi::create(['hari' => 'selasa', 'urutan_hari' => 2, 'jam_scan_masuk_mulai' => '06:00', 'jam_masuk' => '07:00', 'jam_scan_masuk_selesai' => '08:00', 'jam_scan_pulang_mulai' => '13:00', 'jam_pulang' => '14:00', 'jam_scan_pulang_selesai' => '15:00', 'aktif' => true]);
        foreach (['2026-08-04' => 15, '2026-08-07' => 20] as $tanggal => $menit) {
            AbsensiSiswa::create(['tanggal' => $tanggal, 'tahun_pelajaran_id' => $d['tahun']->id,
                'kelas_id' => $d['kelas']->id, 'anggota_kelas_id' => $d['anggota'][0]->id,
                'siswa_id' => $d['anggota'][0]->siswa_id, 'status_kehadiran' => 'hadir', 'status_masuk' => 'terlambat',
                'jam_masuk' => '07:'.$menit, 'jam_pulang' => null, 'menit_terlambat' => $menit, 'sumber' => 'scan']);
        }
        $sebelum = AbsensiSiswa::orderBy('id')->get()->toArray();
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-08-04', 'tanggal_akhir_presensi' => '2026-08-07']);
        $payload = $this->payload($d);
        $payload['siswa'][$d['anggota'][0]->id]['sakit'] = 1;
        $payload['siswa'][$d['anggota'][0]->id]['catatan_koreksi'] = 'Koreksi sakit khusus rapor.';
        $payload['siswa'][$d['anggota'][0]->id]['keterlambatan'] = ['jumlah' => 999, 'total_menit' => 999];
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $snapshot = KehadiranRaporSts::orderBy('id')->get()->toArray();
        $this->assertSame(['awal' => '2026-08-04', 'akhir' => '2026-08-07', 'sakit' => 0, 'izin' => 0, 'alfa' => 0, 'hari_tercatat' => 2], $snapshot[0]['rekap_sumber']);

        $index = $this->get(route('rapor-sts.index'))->assertOk()->assertSeeText('Total keterlambatan')
            ->assertSee('<span data-sts-late-count>2</span> kali', false)
            ->assertSee('<span data-sts-late-minutes>35</span> menit', false)
            ->assertSee('<span data-sts-late-count>0</span> kali', false)
            ->assertSee('<span data-sts-late-minutes>0</span> menit', false);
        $url = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][0]->id]);
        $cetak = $this->get($url)->assertOk()->assertSee('data-sts-late-count>2</span>', false)
            ->assertSee('data-sts-late-minutes>35</span>', false)
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 1 && $baris[0]['siap'] && $baris[0]['kehadiran']['sakit'] === 1);
        $pratinjau = $this->get($url.'&pratinjau=1')->assertOk()->assertSeeText('DRAF PRATINJAU')
            ->assertViewHas('baris', fn ($baris) => $baris[0]['keterlambatan'] === ['jumlah' => 2, 'total_menit' => 35]);
        $this->assertSame($sebelum, AbsensiSiswa::orderBy('id')->get()->toArray());
        $this->assertSame($snapshot, KehadiranRaporSts::orderBy('id')->get()->toArray());

        app(KoreksiPresensiSiswaService::class)->koreksi($d['admin'], $d['anggota'][0], [
            'tanggal' => '2026-08-04', 'status_kehadiran' => 'hadir', 'jam_masuk' => '07:05',
            'catatan' => 'Jam datang dikoreksi sesuai catatan petugas.',
        ]);
        $this->get($url)->assertOk()->assertSee('data-sts-late-minutes>25</span>', false)
            ->assertViewHas('baris', fn ($baris) => $baris[0]['keterlambatan'] === ['jumlah' => 2, 'total_menit' => 25]
                && $baris[0]['diperiksa'] && ! $baris[0]['sumber_berubah'] && $baris[0]['kehadiran']['sakit'] === 1);
        $this->assertSame($snapshot, KehadiranRaporSts::orderBy('id')->get()->toArray());
    }

    public function test_rekap_koreksi_dan_cetak_menjaga_presensi_asli_dan_nilai_sts(): void
    {
        $d = $this->fondasi();
        $this->actingAs($d['admin'])->get(route('rapor-sts.index'))->assertOk()
            ->assertSeeText('Pemeriksaan nilai dan kehadiran')->assertSeeText('Periode belum disimpan');
        $this->assertDatabaseCount('rapor_sts_kelas', 0);
        $this->simpanPeriode($d);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(100.0, $laporan['baris'][0]['rata']);
        $this->assertSame(0.0, $laporan['baris'][1]['rata']);
        $this->assertSame(['sakit' => 1, 'izin' => 1, 'alfa' => 0], $laporan['baris'][0]['kehadiran']);
        $this->assertFalse($laporan['baris'][0]['diperiksa']);
        $sebelum = AbsensiSiswa::get()->toArray();
        $payload = $this->payload($d);
        $id = $d['anggota'][0]->id;
        $payload['siswa'][$id]['sakit'] = 2;
        $payload['siswa'][$id]['catatan_koreksi'] = 'Surat sakit satu hari baru diterima.';
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($sebelum, AbsensiSiswa::get()->toArray());
        $this->assertDatabaseHas('kehadiran_rapor_sts', ['anggota_kelas_id' => $id, 'sakit' => 2, 'diperiksa_oleh_pengguna_id' => $d['admin']->id]);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk()
            ->assertSee('100,00')->assertSee('0,00')->assertSeeText('Perlu Bimbingan')
            ->assertSeeText('LAPORAN HASIL CAPAIAN PEMBELAJARAN')
            ->assertSeeText('A4 portrait')
            ->assertSee('images/logo-padang-panjang.png', false)
            ->assertDontSee('images/kartu-pelajar/logo-nusa.png', false)
            ->assertSee('images/kartu-pelajar/logo-smpn2pp.png', false)
            ->assertSee('class="attendance-list"', false)
            ->assertDontSeeText('DRAF PRATINJAU')->assertSeeText('Cetak / Simpan PDF')
            ->assertViewHas('baris', fn ($b) => $b->count() === 2 && $b[0]['kehadiran']['sakit'] === 2 && $b->every(fn ($r) => $r['siap']));
        $this->assertFalse($d['ujian']->fresh()->tampilkan_hasil);
    }

    public function test_rapor_menghitung_alfa_otomatis_dan_meminta_pemeriksaan_ulang_setelah_konfirmasi(): void
    {
        $d = $this->fondasi();
        foreach (['senin', 'selasa', 'rabu', 'kamis', 'jumat'] as $i => $hari) {
            PengaturanAbsensi::create(['hari' => $hari, 'urutan_hari' => $i + 1, 'jam_scan_masuk_mulai' => '06:00', 'jam_masuk' => '07:00', 'jam_scan_masuk_selesai' => '08:00', 'jam_scan_pulang_mulai' => '13:00', 'jam_pulang' => '14:00', 'jam_scan_pulang_selesai' => '15:00', 'aktif' => true]);
        }
        $d['anggota'][1]->update(['tanggal_masuk' => '2026-09-17']);
        foreach (['2026-09-14' => 'hadir', '2026-09-15' => 'izin', '2026-09-16' => 'sakit', '2026-09-17' => 'alfa'] as $tanggal => $status) {
            AbsensiSiswa::create(['tanggal' => $tanggal, 'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id,
                'anggota_kelas_id' => $d['anggota'][0]->id, 'siswa_id' => $d['anggota'][0]->siswa_id, 'status_kehadiran' => $status, 'sumber' => 'manual']);
        }
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-09-14', 'tanggal_akhir_presensi' => '2026-09-20']);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(['sakit' => 1, 'izin' => 1, 'alfa' => 2], $r['baris'][0]['kehadiran']);
        $this->assertSame(2, $r['baris'][1]['sumber']['alfa']);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $cetak = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][0]->id]);
        $this->get($cetak)->assertOk()->assertViewHas('baris', fn ($b) => $b[0]['kehadiran']['alfa'] === 2);
        if (getenv('NUSA_CAPTURE_ALFA_UI')) {
            $dir = storage_path('framework/testing/alfa-otomatis');
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            $index = $this->get(route('rapor-sts.index'))->assertOk();
            file_put_contents($dir.'/rapor.html', $index->getContent());
        }
        app(KoreksiPresensiSiswaService::class)->koreksi($d['admin'], $d['anggota'][0], ['tanggal' => '2026-09-18', 'status_kehadiran' => 'hadir', 'jam_masuk' => '06:50', 'catatan' => 'Scanner terganggu; hadir dikonfirmasi petugas.']);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(1, $r['baris'][0]['sumber']['alfa']);
        $this->assertTrue($r['baris'][0]['sumber_berubah']);
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $payload = $this->payload($d);
        $payload['siswa'][$d['anggota'][0]->id]['alfa'] = 1;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->get($cetak)->assertOk()->assertViewHas('baris', fn ($b) => $b[0]['kehadiran']['alfa'] === 1);
    }

    public function test_rapor_menunggu_hari_batas_berakhir_sebelum_mencetak_alfa_otomatis(): void
    {
        Carbon::setTestNow('2026-09-25 23:59:59');
        $d = $this->fondasi();
        PengaturanAbsensi::create(['hari' => 'jumat', 'urutan_hari' => 5, 'jam_scan_masuk_mulai' => '06:00', 'jam_masuk' => '07:00', 'jam_scan_masuk_selesai' => '08:00', 'jam_scan_pulang_mulai' => '13:00', 'jam_pulang' => '14:00', 'jam_scan_pulang_selesai' => '15:00', 'aktif' => true]);
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-09-25', 'tanggal_akhir_presensi' => '2026-09-25']);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(0, $r['baris'][1]['sumber']['alfa']);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $cetak = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]);
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $this->get(route('rapor-sts.index'))->assertSeeText('Periode presensi belum berakhir.');

        Carbon::setTestNow('2026-09-26 00:00:00');
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(1, $r['baris'][1]['sumber']['alfa']);
        $this->assertTrue($r['baris'][1]['sumber_berubah']);
        $this->assertFalse($r['baris'][1]['diperiksa']);
        $payload = $this->payload($d);
        $payload['siswa'][$d['anggota'][1]->id]['alfa'] = 1;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->get($cetak)->assertOk()->assertViewHas('baris', fn ($b) => $b[0]['kehadiran']['alfa'] === 1);
    }

    public function test_cetak_per_siswa_dan_seluruh_kelas_tetap_tersedia_saat_nilai_belum_lengkap(): void
    {
        $d = $this->fondasi();
        foreach ([
            'Pendidikan Agama Islam', 'Pendidikan Pancasila', 'Bahasa Indonesia',
            'Bahasa Inggris', 'Ilmu Pengetahuan Alam (IPA)', 'Ilmu Pengetahuan Sosial (IPS)',
            'Pendidikan Jasmani, Olahraga, dan Kesehatan (PJOK)', 'Informatika',
            'Seni Budaya', 'Keminangkabauan',
        ] as $index => $nama) {
            $mapel = MataPelajaran::create(['kode' => 'CETAK-KOSONG-'.$index, 'nama' => $nama, 'aktif' => true]);
            GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        }
        $this->simpanPeriode($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $jawabanAsli = $d['peserta']->map(fn ($p) => $p->jawabanPesertaUjianCbt()->get()->toArray())->all();
        $individu = $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]))
            ->assertOk()->assertSeeText('Belum tersedia')->assertSee('0,00')->assertDontSeeText('Alya Contoh')
            ->assertDontSeeText('DRAF PRATINJAU')->assertDontSeeText('Rapor final')
            ->assertSeeText('10 mata pelajaran belum tersedia')
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 1 && $baris[0]['siap']
                && ! $baris[0]['nilai_tuntas'] && $baris[0]['jumlah'] === null && $baris[0]['rata'] === null);
        $kelas = $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk()
            ->assertSee('100,00')->assertSee('0,00')->assertSeeText('Cetak / Simpan PDF')
            ->assertHeader('Cache-Control')
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 2 && $baris->every(fn ($b) => $b['siap'] && ! $b['nilai_lengkap']));
        $this->assertStringContainsString('no-store', $kelas->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $kelas->headers->get('Cache-Control'));
        $this->assertSame(20, substr_count($kelas->getContent(), '<td class="description">Belum tersedia</td>'));
        $index = $this->get(route('rapor-sts.index'))->assertOk()->assertSeeText('2 siswa memiliki nilai yang belum tersedia.');
        $this->assertSame(3, substr_count($index->getContent(), 'data-sts-print target='));
        $leger = app(LegerStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([1, 2], $leger['baris']->pluck('ranking')->all());
        $this->assertSame([9.09, 0.0], $leger['baris']->pluck('rata_leger')->all());
        $this->assertTrue($leger['ranking_sementara']);
        $this->assertSame(2, $leger['ringkasan']['masuk_ranking']);
        $this->assertSame($jawabanAsli, $d['peserta']->map(fn ($p) => $p->jawabanPesertaUjianCbt()->get()->toArray())->all());
        $this->assertFalse($d['ujian']->fresh()->tampilkan_hasil);
        $this->assertDatabaseCount('pengecualian_rapor_sts', 0);

        if (getenv('NUSA_CAPTURE_STS_PRINT')) {
            $dir = storage_path('framework/testing/rapor-sts-print');
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($dir.'/individual.html', $individu->getContent());
            file_put_contents($dir.'/class.html', $kelas->getContent());
            file_put_contents($dir.'/index.html', $index->getContent());
            $mapel = MataPelajaran::create(['nama' => 'Pendidikan Inklusi', 'aktif' => true]);
            GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
            $d['anggota'][1]->siswa->update(['nama_lengkap' => 'Bima Contoh Nama Siswa yang Lebih Panjang']);
            $padat = $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk();
            file_put_contents($dir.'/dense.html', $padat->getContent());
            foreach (['2026-07-01' => 20, '2026-09-20' => 25] as $tanggal => $menit) {
                AbsensiSiswa::create(['tanggal' => $tanggal, 'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id,
                    'anggota_kelas_id' => $d['anggota'][1]->id, 'siswa_id' => $d['anggota'][1]->siswa_id,
                    'status_kehadiran' => 'hadir', 'menit_terlambat' => $menit]);
            }
            $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
            $terlambat = $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk();
            $pratinjau = $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id, 'pratinjau' => 1]))->assertOk();
            file_put_contents($dir.'/late.html', $terlambat->getContent());
            file_put_contents($dir.'/preview.html', $pratinjau->getContent());
        }
    }

    public function test_seluruh_nilai_belum_tersedia_boleh_dicetak_tanpa_memfinalisasi_atau_memberi_nol(): void
    {
        $d = $this->fondasi();
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $d['peserta'][1]->update(['status' => 'aktif', 'status_kehadiran_ujian' => 'alfa']);
        $this->simpanPeriode($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk()
            ->assertSeeText('Belum tersedia')->assertDontSee('100,00')->assertDontSee('0,00')
            ->assertDontSeeText('Tidak mengikuti STS')->assertDontSeeText('DRAF PRATINJAU')
            ->assertViewHas('baris', fn ($baris) => $baris->every(fn ($b) => $b['siap'] && $b['jumlah_bernilai'] === 0 && $b['jumlah'] === null && $b['rata'] === null));
        $this->assertNull($d['ujian']->fresh()->hasil_difinalisasi_pada);
        $this->assertSame('aktif', $d['peserta'][1]->fresh()->status);
        $this->assertSame('alfa', $d['peserta'][1]->fresh()->status_kehadiran_ujian);
        $this->assertDatabaseCount('nilai_siswa', 0);
        $this->assertDatabaseCount('pengecualian_rapor_sts', 0);
    }

    public function test_cetak_nilai_kosong_tetap_memerlukan_periode_wali_kelas_dan_pemeriksaan_kehadiran(): void
    {
        $d = $this->fondasi();
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $cetak = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]);
        $this->actingAs($d['admin'])->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $this->simpanPeriode($d);
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $payload = $this->payload($d);
        $payload['siswa'][$d['anggota'][1]->id]['diperiksa'] = 0;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][0]->id]))->assertOk();
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $d['kelas']->update(['wali_kelas_id' => null]);
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $d['kelas']->update(['wali_kelas_id' => $d['guru']->id]);
        $this->get($cetak)->assertOk();
        $this->simpanPeriode($d, ['tanggal_akhir_presensi' => '2026-09-28', 'tanggal_rapor' => '2026-09-30']);
        $payload = $this->payload($d);
        $payload['siswa'][$d['anggota'][0]->id]['alfa'] = 1;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
    }

    public function test_cetak_rapor_menggabungkan_final_cbt_dengan_praktik_sts_manual(): void
    {
        $d = $this->fondasi();
        $mapel = MataPelajaran::create(['nama' => 'Keminangkabauan', 'urutan' => 2, 'aktif' => true]);
        $penugasan = GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $komponen = KomponenNilai::create(['guru_mata_pelajaran_id' => $penugasan->id, 'semester' => 'ganjil', 'jenis_komponen' => 'sts', 'nama' => 'Ujian Praktik KMT tentang Adat Sopan Santun', 'aktif' => true]);
        foreach ([88.5, 90] as $i => $nilai) {
            NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][$i]->siswa_id, 'nilai' => $nilai]);
        }
        $service = app(StsManualService::class);
        $service->tetapkan($d['admin'], $komponen, $service->konteks($komponen)['sidik'], true);
        $this->actingAs($d['admin']);
        $this->simpanPeriode($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk()
            ->assertSeeText('Keminangkabauan')->assertSee('88,50')->assertSee('94,25')
            ->assertDontSeeText('DRAF PRATINJAU')->assertViewHas('baris', fn ($baris) => $baris->every(fn ($r) => $r['siap']));
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(100.0, $laporan['baris'][0]['nilai'][0]['nilai']);
        $this->assertSame('cbt', $laporan['baris'][0]['nilai'][0]['sumber_nilai']);
        $this->assertSame('manual', $laporan['baris'][0]['nilai'][1]['sumber_nilai']);
        $this->assertSame(94.25, $laporan['baris'][0]['rata']);
        $this->assertSame(45.0, $laporan['baris'][1]['rata']);
    }

    public function test_input_nilai_tidak_dapat_menimpa_hasil_cbt_pada_rapor_dan_leger(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $jawabanAsli = $d['peserta']->map(fn ($p) => $p->jawabanPesertaUjianCbt()->get()->toArray())->all();
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru)->post(route('input-nilai.store'), [
            'komponen_nilai_id' => $komponen->id,
            'nilai' => [$d['anggota'][0]->siswa_id => '80,25', $d['anggota'][1]->siswa_id => '91,50'],
            'catatan' => [$d['anggota'][0]->siswa_id => 'Koreksi guru setelah ujian.'],
        ])->assertSessionHasErrors('nilai.'.$d['anggota'][0]->siswa_id)->assertRedirect();

        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, 0.0], $laporan['baris']->pluck('rata')->all());
        $leger = app(LegerStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame($d['anggota'][0]->id, $leger['baris']->first()['anggota']->id);
        $this->assertSame(50.0, $leger['ringkasan']['rata_kelas']);
        $this->assertSame($jawabanAsli, $d['peserta']->map(fn ($p) => $p->jawabanPesertaUjianCbt()->get()->toArray())->all());
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 0);
    }

    public function test_nilai_pengganti_cbt_dikunci_sebelum_jadwal_lewat_dan_selama_menunggu_susulan(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $id = $d['anggota'][1]->siswa_id;
        $query = ['komponen_nilai_id' => $komponen->id];
        $masukan = [...$query, 'nilai' => [$id => 85], 'catatan' => [$id => 'Nilai tugas pengganti.']];
        $this->actingAs($guru)->withToken($guru->createToken('Android uji', ['mobile'])->plainTextToken);

        foreach (['06:59:59', '07:30:00', '08:00:00'] as $jam) {
            Carbon::setTestNow('2026-09-15 '.$jam);
            $respons = $this->get(route('input-nilai.index', $query))->assertOk()->assertSeeText('Jadwal CBT belum berakhir.')
                ->assertDontSee('name="nilai['.$id.']"', false)->assertDontSeeText('Simpan nilai pengganti');
            if ($jam === '07:30:00') {
                $this->captureInputNilaiCbt('exam-locked', $respons->getContent());
            }
            $this->getJson(route('api.v1.input-nilai.index', $query))->assertOk()
                ->assertJsonPath('data.hak_akses.dapat_input', false)
                ->assertJsonPath('data.hak_akses.dapat_input_nilai_pengganti', false)
                ->assertJsonPath('data.siswa.1.dapat_input_nilai', false);
            $this->post(route('input-nilai.store'), $masukan)->assertSessionHasErrors('nilai.'.$id);
            $this->postJson(route('api.v1.input-nilai.store'), $masukan)->assertUnprocessable()->assertJsonValidationErrors('nilai.'.$id);
        }

        Carbon::setTestNow('2026-09-15 08:01:00');
        foreach (['menunggu_jadwal', 'dijadwalkan', 'dibatalkan'] as $status) {
            $d['peserta'][1]->update(['status_susulan' => $status]);
            $this->postJson(route('api.v1.input-nilai.store'), $masukan)->assertUnprocessable()->assertJsonValidationErrors('nilai.'.$id);
        }
        $this->assertDatabaseCount('nilai_siswa', 0);
    }

    public function test_panitia_memutuskan_tanpa_susulan_dan_android_hanya_mengisi_siswa_yang_memenuhi_syarat(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $d['peserta'][1]->update(['status_susulan' => 'menunggu_jadwal']);
        $jadwal = $d['ujian']->jadwalUjianCbt()->firstOrFail();
        $url = route('ujian-terpusat.susulan.tanpa-cbt', [$d['kegiatan'], $jadwal]);
        $keputusan = ['peserta_tanpa_susulan_id' => $d['peserta'][1]->id, 'alasan_tanpa_susulan' => 'Penilaian pengganti disetujui panitia.'];
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru)->post($url, $keputusan)->assertForbidden();
        $this->actingAs($d['admin'])->get(route('ujian-terpusat.pelaksanaan-nilai.index', $d['kegiatan']))
            ->assertOk()->assertSeeText('Tetapkan tanpa susulan CBT');
        $this->post($url, [...$keputusan, 'peserta_tanpa_susulan_id' => $d['peserta'][0]->id])
            ->assertSessionHasErrors('peserta_tanpa_susulan_id');
        $this->post($url, $keputusan)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('peserta_ujian_cbt', [
            'id' => $d['peserta'][1]->id, 'status_susulan' => PesertaUjianCbt::TANPA_SUSULAN_CBT,
            'status_kehadiran_ujian' => 'sakit', 'susulan_ditetapkan_oleh_pengguna_id' => $d['admin']->id,
        ]);

        $id = $d['anggota'][1]->siswa_id;
        $idIkut = $d['anggota'][0]->siswa_id;
        $query = ['komponen_nilai_id' => $komponen->id];
        $this->actingAs($guru)->withToken($guru->createToken('Android uji', ['mobile'])->plainTextToken);
        $respons = $this->get(route('input-nilai.index', $query))->assertOk()->assertSeeText('Simpan nilai pengganti')
            ->assertSee('name="nilai['.$id.']"', false)->assertDontSee('name="nilai['.$idIkut.']"', false);
        $this->captureInputNilaiCbt('exam-replacement', $respons->getContent());
        $this->getJson(route('api.v1.input-nilai.index', $query))->assertOk()
            ->assertJsonPath('data.hak_akses.dapat_input', false)
            ->assertJsonPath('data.hak_akses.dapat_input_nilai_pengganti', true)
            ->assertJsonPath('data.siswa.0.dapat_input_nilai', false)
            ->assertJsonPath('data.siswa.1.dapat_input_nilai', true);

        $simpan = route('api.v1.input-nilai.store');
        $this->postJson($simpan, [...$query, 'nilai' => [$id => 0]])
            ->assertUnprocessable()->assertJsonValidationErrors('catatan.'.$id);
        $masukan = [...$query, 'nilai' => [$id => 0], 'catatan' => [$id => 'Ujian pengganti di kelas.']];
        $this->postJson($simpan, [...$masukan, 'nilai' => [$id => 0, $idIkut => 90]])
            ->assertUnprocessable()->assertJsonValidationErrors('nilai.'.$idIkut);
        $this->assertDatabaseCount('nilai_siswa', 0);
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 0);
        $this->postJson($simpan, $masukan)->assertOk();
        $this->postJson($simpan, $masukan)->assertOk();
        $this->assertDatabaseCount('nilai_siswa', 1);
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 1);
        $this->assertDatabaseHas('nilai_siswa', ['siswa_id' => $id, 'nilai' => 0]);
    }

    public function test_nilai_pengganti_ditolak_jika_ada_bukti_pengerjaan_meski_status_absen(): void
    {
        $d = $this->fondasi();
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $id = $d['anggota'][1]->siswa_id;
        $d['peserta'][1]->update(['status' => 'aktif', 'status_kehadiran_ujian' => 'sakit']);
        $masukan = ['komponen_nilai_id' => $komponen->id, 'nilai' => [$id => 80], 'catatan' => [$id => 'Tugas pengganti.']];
        $this->actingAs($d['admin'])->post(route('input-nilai.store'), $masukan)->assertSessionHasErrors('nilai.'.$id);
        $d['peserta'][1]->jawabanPesertaUjianCbt()->delete();
        $d['peserta'][1]->update(['waktu_mulai' => '2026-09-15 07:05:00']);
        $this->post(route('input-nilai.store'), $masukan)->assertSessionHasErrors('nilai.'.$id);
        $this->assertDatabaseCount('nilai_siswa', 0);
    }

    private function captureInputNilaiCbt(string $nama, string $html): void
    {
        if (getenv('NUSA_CAPTURE_NILAI_UI')) {
            $dir = storage_path('framework/testing/input-nilai');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/'.$nama.'.html', $html);
        }
    }

    public function test_remedial_sts_tanpa_batas_kkm_digunakan_di_rapor_leger_dan_rekap_tanpa_mengubah_cbt(): void
    {
        $d = $this->fondasi();
        $d['ujian']->update(['kkm' => 75]);
        $komponen = $this->terapkanNilaiFondasi($d);
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru);
        $siswa = $d['anggota'][1];
        $nilaiAsli = $d['peserta'][1]->fresh()->nilaiSiswa;
        $jawabanAsli = $d['peserta'][1]->jawabanPesertaUjianCbt()->get()->toArray();
        $publikasi = PublikasiNilaiSiswa::create([
            'guru_mata_pelajaran_id' => $komponen->guru_mata_pelajaran_id, 'semester' => 'ganjil',
            'dipublikasikan' => true, 'dipublikasikan_pada' => now(),
        ]);

        $input = $this->get(route('input-nilai.index', ['komponen_nilai_id' => $komponen->id]))
            ->assertOk()->assertSeeText('Catat Remedial STS');
        $this->captureInputNilaiCbt('remedial-input', $input->getContent());
        $daftar = $this->get(route('input-nilai.remedial-sts.index', $komponen))->assertOk()->assertSeeText('Bima Contoh');
        $this->captureInputNilaiCbt('remedial-daftar', $daftar->getContent());
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $siswa->id]);
        $formulir = $this->get($url)->assertOk()->assertSeeText('Catat remedial: Bima Contoh');
        $this->captureInputNilaiCbt('remedial-formulir', $formulir->getContent());
        $masukan = $this->dataRemedial($formulir->viewData('sidik'), '86,50');
        $this->from($url)->post(route('input-nilai.remedial-sts.store', [$komponen, $siswa->id]), $masukan)
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $respons = $this->get($url)->assertOk()->assertSeeText('Nilai STS yang dipakai: 86,50')
            ->assertSeeText('Riwayat remedial')->assertSeeText($masukan['alasan']);
        $this->captureInputNilaiCbt('remedial-tersimpan', $respons->getContent());
        $this->assertSame('0.00', $nilaiAsli->fresh()->nilai);
        $this->assertSame('86.50', $nilaiAsli->fresh()->nilaiAkademik());
        $this->assertTrue($nilaiAsli->updated_at->equalTo($nilaiAsli->fresh()->updated_at));
        $this->assertSame($jawabanAsli, $d['peserta'][1]->jawabanPesertaUjianCbt()->get()->toArray());
        $this->assertFalse($publikasi->fresh()->dipublikasikan);
        $this->assertDatabaseHas('riwayat_remedial_sts', [
            'siswa_id' => $siswa->siswa_id, 'komponen_nilai_id' => $komponen->id, 'nilai_siswa_id' => $nilaiAsli->id,
            'peserta_ujian_cbt_id' => $d['peserta'][1]->id, 'dicatat_oleh_pengguna_id' => $guru->id,
            'nilai_awal' => 0, 'sumber_nilai_awal' => 'cbt', 'nilai_remedial_sebelum' => null, 'nilai_remedial' => 86.5, 'nilai_dipakai' => 86.5,
            'alasan' => $masukan['alasan'],
        ]);
        $this->assertSame($masukan['tanggal_remedial'], RiwayatRemedialSts::firstOrFail()->tanggal_remedial->toDateString());

        $rapor = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, 86.5], $rapor['baris']->pluck('rata')->all());
        $this->assertSame('Final - Remedial STS', $rapor['baris'][1]['nilai'][0]['status']);
        $this->assertSame(93.25, app(LegerStsService::class)->bangun($d['kegiatan'], $d['kelas'])['ringkasan']['rata_kelas']);
        $rekap = app(RekapNilaiRaporService::class)->untukPenugasan($komponen->guruMataPelajaran, 'ganjil');
        $this->assertSame(1, $rekap['jumlahKomponen']['sts']);
        $this->assertSame(86.5, $rekap['rekapNilai'][1]['kategori']['sts']['rata']);
        $cbt = app(RekapHasilUjianCbtService::class)->bangun($d['ujian'], $d['ujian']->kelasUjianCbt()->get());
        $this->assertSame(0.0, $cbt['rekapHasil'][1]['nilai']);
        app(TerapkanNilaiCbtService::class)->terapkan($d['ujian'], $d['admin']->id);
        $this->assertSame('86.50', $nilaiAsli->fresh()->nilaiAkademik());
        $this->assertSame('0.00', $nilaiAsli->fresh()->nilai);
    }

    public function test_remedial_lebih_rendah_tidak_menurunkan_nilai_dan_tidak_membatalkan_publikasi(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $siswa = $d['anggota'][0];
        $publikasi = PublikasiNilaiSiswa::create(['guru_mata_pelajaran_id' => $komponen->guru_mata_pelajaran_id,
            'semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);
        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $siswa->id]);
        $sidik = $this->get($url)->assertOk()->viewData('sidik');
        $this->post(route('input-nilai.remedial-sts.store', [$komponen, $siswa->id]), $this->dataRemedial($sidik, '71'))
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertTrue($publikasi->fresh()->dipublikasikan);
        $this->assertSame('100.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilaiAkademik());
        $this->assertDatabaseHas('riwayat_remedial_sts', ['siswa_id' => $siswa->siswa_id, 'nilai_remedial' => 71, 'nilai_dipakai' => 100]);
    }

    public function test_perbarui_dan_batalkan_remedial_memakai_riwayat_dan_menolak_form_lama(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru);
        $siswa = $d['anggota'][1];
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $siswa->id]);
        $simpan = route('input-nilai.remedial-sts.store', [$komponen, $siswa->id]);
        $mula = $this->get($url)->assertOk()->viewData('sidik');
        $this->post($simpan, $this->dataRemedial($mula, '92'))->assertSessionHasNoErrors();
        $this->post($simpan, $this->dataRemedial($mula, '95'))->assertSessionHasErrors('remedial');
        $this->assertDatabaseCount('riwayat_remedial_sts', 1);
        $sidik = $this->get($url)->assertOk()->viewData('sidik');
        $this->post($simpan, $this->dataRemedial($sidik, '81.25'))->assertSessionHasNoErrors();
        $this->assertSame('81.25', $d['peserta'][1]->fresh()->nilaiSiswa->nilaiAkademik());

        $jadwal = $d['ujian']->jadwalUjianCbt()->firstOrFail();
        $susulan = route('ujian-terpusat.susulan.buka', [$d['kegiatan'], $jadwal]);
        $dataSusulan = ['peserta_buka_id' => $d['peserta'][1]->id, 'alasan' => 'Jadwal penilaian alternatif.', 'konfirmasi' => '1'];
        $this->actingAs($d['admin'])->post($susulan, $dataSusulan)
            ->assertSessionHasErrors(['susulan' => 'Siswa memiliki remedial STS aktif. Batalkan remedial di Input Nilai terlebih dahulu sebelum membuka susulan CBT.']);
        $this->actingAs($guru);
        $sidik = $this->get($url)->assertOk()->viewData('sidik');
        $this->post($simpan, ['aksi' => 'batalkan', 'sidik' => $sidik, 'alasan' => 'Catatan remedial dibatalkan setelah diperiksa.'])
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame('0.00', $d['peserta'][1]->fresh()->nilaiSiswa->nilaiAkademik());
        $this->assertDatabaseCount('riwayat_remedial_sts', 3);
        $this->assertDatabaseHas('riwayat_remedial_sts', ['nilai_remedial' => null, 'nilai_remedial_sebelum' => 81.25, 'nilai_dipakai' => 0]);
        $this->actingAs($d['admin'])->post($susulan, $dataSusulan)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('riwayat_remedial_sts', 3);
    }

    public function test_remedial_memeriksa_jadwal_hasil_diterapkan_validasi_nilai_dan_izin_guru(): void
    {
        $d = $this->fondasi();
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $anggota = $d['anggota'][1];
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $anggota->id]);
        $simpan = route('input-nilai.remedial-sts.store', [$komponen, $anggota->id]);
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $data = $this->dataRemedial(str_repeat('a', 64), '82');
        $this->actingAs($guru);
        Carbon::setTestNow('2026-09-15 07:30:00');
        $this->get($url)->assertOk()->assertSeeText('Jadwal STS CBT belum berakhir')->assertDontSeeText('Simpan remedial');
        $this->post($simpan, [...$data, 'tanggal_remedial' => '2026-09-15'])->assertSessionHasErrors('remedial');
        Carbon::setTestNow('2026-09-26 12:00:00');
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $this->post($simpan, $data)->assertSessionHasErrors(['remedial' => 'Finalisasikan hasil STS CBT terlebih dahulu.']);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $this->post($simpan, $data)->assertSessionHasErrors('remedial');
        $this->get($url)->assertOk()->assertSeeText('Nilai STS belum tersedia.')->assertDontSeeText('Simpan remedial');

        app(TerapkanNilaiCbtService::class)->terapkan($d['ujian'], $d['admin']->id);
        $sidik = $this->get($url)->assertOk()->viewData('sidik');
        $valid = $this->dataRemedial($sidik, '82');
        $this->post($simpan, [...$valid, 'nilai_remedial' => '101'])->assertSessionHasErrors('nilai_remedial');
        $this->post($simpan, [...$valid, 'tanggal_remedial' => '2026-09-14'])->assertSessionHasErrors('tanggal_remedial');
        $this->post($simpan, [...$valid, 'alasan' => ''])->assertSessionHasErrors('alasan');
        $guru->update(['username' => 'guru-pemilik-sts']);
        $asing = $this->akunGuru(Pegawai::create(['nama_lengkap' => 'Guru lain', 'aktif' => true]), 'guru_mapel');
        $this->actingAs($asing)->get($url)->assertNotFound();
        $this->post($simpan, $valid)->assertNotFound();
        $this->assertDatabaseCount('riwayat_remedial_sts', 0);
    }

    private function dataRemedial(string $sidik, string $nilai): array
    {
        return ['sidik' => $sidik, 'aksi' => 'simpan', 'nilai_remedial' => $nilai,
            'tanggal_remedial' => '2026-09-22', 'alasan' => 'Siswa mengikuti remedial tertulis di kelas.'];
    }

    public function test_remedial_menerima_cbt_yang_diubah_metadata_saja_dan_tetap_cocok_dengan_skor(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $anggota = $d['anggota'][1];
        Carbon::setTestNow('2026-09-27 08:00:00');
        $peserta = $d['peserta'][1]->fresh();
        $nilai = $peserta->nilaiSiswa;
        $nilai->update(['catatan' => 'Catatan diperiksa setelah penerapan.']);
        $this->assertTrue($nilai->updated_at->gt($peserta->nilai_diterapkan_pada));
        $jawaban = $peserta->jawabanPesertaUjianCbt()->get()->toArray();

        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $anggota->id]);
        $single = $this->get($url)->assertOk()->assertSeeText('Catat remedial: Bima Contoh')->assertSeeText('0,00');
        $batch = $this->get(route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']))
            ->assertOk()->assertSee('id="nilai-remedial-'.$anggota->id.'"', false);
        $row = $batch->viewData('baris')->firstWhere('anggota.id', $anggota->id);
        $this->assertSame('cbt', $row['sumber']);
        $this->assertSame($single->viewData('sidik'), $row['sidik']);

        $this->post(route('input-nilai.remedial-sts.store', [$komponen, $anggota->id]), $this->dataRemedial($row['sidik'], '84'))
            ->assertSessionHasNoErrors();
        $this->assertSame('0.00', $nilai->fresh()->nilai);
        $this->assertSame('84.00', $nilai->fresh()->nilaiAkademik());
        $this->assertSame($jawaban, $peserta->jawabanPesertaUjianCbt()->get()->toArray());
    }

    public function test_remedial_menampilkan_nilai_yang_tidak_cocok_dengan_cbt_tanpa_membuka_penyimpanan(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $anggota = $d['anggota'][1];
        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $anggota->id]);
        $sidik = $this->get($url)->assertOk()->viewData('sidik');
        Carbon::setTestNow('2026-09-27 08:00:00');
        $nilai = $d['peserta'][1]->fresh()->nilaiSiswa;
        $nilai->update(['nilai' => 51.13]);

        $alasan = 'Nilai awal berbeda dari hasil CBT. Perlu verifikasi.';
        $this->get($url)->assertOk()->assertSeeText('51,13')->assertSeeText($alasan)->assertDontSeeText('Simpan remedial');
        $batch = $this->get(route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']))
            ->assertOk()->assertSeeText('51,13')->assertSeeText($alasan)->assertDontSee('id="nilai-remedial-'.$anggota->id.'"', false);
        $this->captureInputNilaiCbt('remedial-verifikasi-kolektif', $batch->getContent());
        $this->post(route('input-nilai.remedial-sts.store', [$komponen, $anggota->id]), $this->dataRemedial($sidik, '88'))
            ->assertSessionHasErrors(['remedial' => $alasan]);
        $this->assertSame('51.13', $nilai->fresh()->nilaiAkademik());
        $this->assertDatabaseCount('riwayat_remedial_sts', 0);
    }

    public function test_remedial_kolektif_bisa_mencatat_cbt_dan_nilai_pengganti_manual_yang_sah_bersamaan(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $this->assertSame(1, app(TerapkanNilaiCbtService::class)->terapkan($d['ujian'], $d['admin']->id)['ringkasan']['diterapkan']);
        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));
        [$a, $b] = $d['anggota'];
        $masukan = ['komponen_nilai_id' => $komponen->id, 'nilai' => [$b->siswa_id => '51,13'], 'catatan' => [$b->siswa_id => 'STS tertulis pengganti.']];
        $this->post(route('input-nilai.store'), $masukan)->assertSessionHasNoErrors();
        $pesertaAsli = $d['peserta'][1]->fresh()->toArray();
        $nilaiAsli = $komponen->nilaiSiswa()->where('siswa_id', $b->siswa_id)->firstOrFail();

        $url = route('input-nilai.remedial-sts.index', [$komponen, 'anggota_id' => $b->id]);
        $this->get($url)->assertOk()->assertSeeText('Catat remedial: Bima Contoh')->assertSeeText('51,13')->assertSeeText('Nilai pengganti manual');
        $batchUrl = route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']);
        $batch = $this->get($batchUrl)->assertOk()->assertSeeText('Nilai pengganti manual');
        $this->captureInputNilaiCbt('remedial-sumber-kolektif', $batch->getContent());
        $this->from($batchUrl)->post(route('input-nilai.remedial-sts.kolektif', $komponen), $this->dataRemedialKolektif($batch->viewData('baris'), [$a->id => '90', $b->id => '88,25']))
            ->assertSessionHasNoErrors()->assertRedirect($batchUrl);

        $nilaiBaru = $nilaiAsli->fresh();
        $this->assertSame('51.13', $nilaiBaru->nilai);
        $this->assertSame('88.25', $nilaiBaru->nilaiAkademik());
        $this->assertTrue($nilaiAsli->updated_at->equalTo($nilaiBaru->updated_at));
        $this->assertSame($pesertaAsli, $d['peserta'][1]->fresh()->toArray());
        $this->assertDatabaseHas('riwayat_remedial_sts', [
            'siswa_id' => $b->siswa_id, 'peserta_ujian_cbt_id' => $d['peserta'][1]->id,
            'nilai_awal' => 51.13, 'sumber_nilai_awal' => 'pengganti_manual', 'nilai_remedial' => 88.25,
        ]);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, 88.25], $laporan['baris']->pluck('rata')->all());

        $this->post(route('input-nilai.store'), [...$masukan, 'nilai' => [$b->siswa_id => '70']])
            ->assertSessionHasErrors(['nilai.'.$b->siswa_id => 'Batalkan remedial STS aktif sebelum mengubah nilai awal.']);
        $sidik = $this->get($url)->assertOk()->assertSeeText('Riwayat remedial')->viewData('sidik');
        $this->post(route('input-nilai.remedial-sts.store', [$komponen, $b->id]), [
            'sidik' => $sidik, 'aksi' => 'batalkan', 'alasan' => 'Pencatatan remedial dibatalkan.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('51.13', $nilaiAsli->fresh()->nilaiAkademik());
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 1);
    }

    public function test_remedial_kolektif_menampilkan_nilai_lama_meski_tidak_ada_baris_yang_bisa_disimpan(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $b = $d['anggota'][1];
        NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $b->siswa_id, 'nilai' => 72]);
        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));

        $batchUrl = route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']);
        $this->get($batchUrl)->assertOk()->assertSeeText('72,00')->assertSeeText('Nilai pengganti manual')
            ->assertSeeText('Nilai pengganti atau status ujian perlu diverifikasi.')->assertDontSeeText('Simpan kolektif');
        $this->post(route('input-nilai.remedial-sts.store', [$komponen, $b->id]), $this->dataRemedial(str_repeat('a', 64), '85'))
            ->assertSessionHasErrors(['remedial' => 'Nilai pengganti atau status ujian perlu diverifikasi.']);

        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $this->get($batchUrl)->assertOk()->assertSeeText('72,00')->assertSeeText('Finalisasikan hasil STS CBT terlebih dahulu.')
            ->assertDontSeeText('Simpan kolektif');
        $this->assertDatabaseCount('riwayat_remedial_sts', 0);
    }

    public function test_remedial_kolektif_mencatat_dua_siswa_memakai_nilai_tertinggi_dan_satu_alasan(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru);
        $publikasi = PublikasiNilaiSiswa::create(['guru_mata_pelajaran_id' => $komponen->guru_mata_pelajaran_id,
            'semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']);
        $formulir = $this->get($url)->assertOk()->assertSeeText('Catat kolektif')->assertSeeText('Simpan kolektif');
        $this->captureInputNilaiCbt('remedial-kolektif', $formulir->getContent());
        [$a, $b] = $d['anggota']->pluck('id')->all();
        $data = $this->dataRemedialKolektif($formulir->viewData('baris'), [$a => '0', $b => '86,50']);

        $this->from($url)->post(route('input-nilai.remedial-sts.kolektif', $komponen), $data)
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $simpan = $this->get($url)->assertOk()->assertSeeText('Remedial dicatat untuk 2 siswa. 1 nilai STS berubah.');
        $this->captureInputNilaiCbt('remedial-kolektif-tersimpan', $simpan->getContent());
        $this->assertFalse($publikasi->fresh()->dipublikasikan);
        $this->assertSame('100.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilai);
        $this->assertSame('100.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilaiAkademik());
        $this->assertSame('0.00', $d['peserta'][1]->fresh()->nilaiSiswa->nilai);
        $this->assertSame('86.50', $d['peserta'][1]->fresh()->nilaiSiswa->nilaiAkademik());

        $riwayat = RiwayatRemedialSts::query()->orderBy('siswa_id')->get();
        $this->assertSame(['0.00', '86.50'], $riwayat->pluck('nilai_remedial')->all());
        $this->assertSame([$data['alasan'], $data['alasan']], $riwayat->pluck('alasan')->all());
        $this->assertTrue($riwayat->every(fn ($item) => $item->tanggal_remedial->toDateString() === $data['tanggal_remedial']
            && (int) $item->dicatat_oleh_pengguna_id === $guru->id));
    }

    public function test_baris_kosong_di_remedial_kolektif_tidak_menghapus_catatan_lama(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));
        [$a, $b] = $d['anggota']->pluck('id')->all();
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']);
        $simpan = route('input-nilai.remedial-sts.kolektif', $komponen);
        $baris = $this->get($url)->assertOk()->viewData('baris');
        $this->post($simpan, $this->dataRemedialKolektif($baris, [$a => null, $b => '90']))->assertSessionHasNoErrors();
        $baris = $this->get($url)->assertOk()->viewData('baris');
        $this->post($simpan, $this->dataRemedialKolektif($baris, [$a => '77', $b => '']))->assertSessionHasNoErrors();
        $baris = $this->get($url)->assertOk()->viewData('baris');
        $this->post($simpan, $this->dataRemedialKolektif($baris, [$a => '', $b => null]))->assertSessionHasErrors('remedial');

        $this->assertSame('90.00', $d['peserta'][1]->fresh()->nilaiSiswa->nilai_remedial_sts);
        $this->assertSame('77.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilai_remedial_sts);
        $this->assertDatabaseCount('riwayat_remedial_sts', 2);
    }

    public function test_remedial_kolektif_menolak_seluruh_batch_ketika_nilai_salah_satu_siswa_berubah(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $this->actingAs($this->akunGuru($d['guru'], 'guru_mapel'));
        [$a, $b] = $d['anggota']->pluck('id')->all();
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']);
        $simpan = route('input-nilai.remedial-sts.kolektif', $komponen);
        $baris = $this->get($url)->assertOk()->viewData('baris');
        $data = $this->dataRemedialKolektif($baris, [$a => '78', $b => '82']);
        $this->post(route('input-nilai.remedial-sts.store', [$komponen, $b]), $this->dataRemedial($data['siswa'][$b]['sidik'], '93'))
            ->assertSessionHasNoErrors();
        $gagal = $this->from($url)->post($simpan, $data)->assertRedirect($url)
            ->assertSessionHasErrors(["siswa.{$b}.nilai_remedial" => 'Nilai atau remedial sudah berubah. Muat ulang halaman sebelum menyimpan.'])
            ->assertSessionHasInput("siswa.{$a}.nilai_remedial", '78');
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $gagal->getCookie($cookie)->getValue())->get($url)->assertOk()->assertSeeText('Nilai atau remedial sudah berubah.')
            ->assertSee('value="78"', false)->assertSeeText('Muat ulang tabel');
        $this->assertNull($d['peserta'][0]->fresh()->nilaiSiswa->nilai_remedial_sts);
        $this->assertSame('93.00', $d['peserta'][1]->fresh()->nilaiSiswa->nilai_remedial_sts);
        $this->assertDatabaseCount('riwayat_remedial_sts', 1);
    }

    public function test_remedial_kolektif_memeriksa_siswa_tidak_siap_nilai_dan_izin_sebelum_menyimpan(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru);
        [$a, $b] = $d['anggota']->pluck('id')->all();
        $url = route('input-nilai.remedial-sts.index', [$komponen, 'mode' => 'kolektif']);
        $simpan = route('input-nilai.remedial-sts.kolektif', $komponen);
        $baris = $this->get($url)->assertOk()->viewData('baris');
        $this->post($simpan, $this->dataRemedialKolektif($baris, [$a => '80', $b => '101']))->assertSessionHasErrors("siswa.{$b}.nilai_remedial");
        $this->post($simpan, $this->dataRemedialKolektif($baris, [$a => '80', $b => '91'], '2026-09-14'))
            ->assertSessionHasErrors(["siswa.{$a}.nilai_remedial", "siswa.{$b}.nilai_remedial"]);
        $data = $this->dataRemedialKolektif($baris, [$a => '80', $b => '91']);
        $d['peserta'][1]->update(['status_susulan' => 'menunggu_jadwal']);
        $this->post($simpan, $data)->assertSessionHasErrors("siswa.{$b}.nilai_remedial");
        $this->get($url)->assertOk()->assertSeeText('Menunggu penyelesaian susulan CBT.')->assertDontSee('id="nilai-remedial-'.$b.'"', false);
        $this->post($simpan, [...$data, 'siswa' => [$a => $data['siswa'][$a], 9999 => $data['siswa'][$b]]])->assertNotFound();

        $guru->update(['username' => 'guru-pemilik-sts']);
        $asing = $this->akunGuru(Pegawai::create(['nama_lengkap' => 'Guru lain', 'aktif' => true]), 'guru_mapel');
        $this->actingAs($asing)->get($url)->assertNotFound();
        $this->post($simpan, $data)->assertNotFound();
        $this->assertDatabaseCount('riwayat_remedial_sts', 0);
    }

    private function dataRemedialKolektif($baris, array $nilai, string $tanggal = '2026-09-22'): array
    {
        $baris = $baris->keyBy('anggota.id');
        $siswa = [];
        foreach ($nilai as $id => $masukan) {
            $siswa[$id] = ['nilai_remedial' => $masukan, 'sidik' => $baris[$id]['sidik']];
        }

        return ['siswa' => $siswa, 'tanggal_remedial' => $tanggal, 'alasan' => 'Siswa mengikuti remedial tertulis pada sesi yang sama.'];
    }

    public function test_nilai_input_manual_siswa_tidak_ikut_cbt_muncul_di_rapor_cetak_dan_leger(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $diterapkan = app(TerapkanNilaiCbtService::class)->terapkan($d['ujian'], $d['admin']->id);
        $this->assertSame(1, $diterapkan['ringkasan']['diterapkan']);
        $this->assertSame(1, $diterapkan['ringkasan']['belum_selesai']);
        $pesertaAsli = $d['peserta'][1]->fresh()->toArray();
        $jawabanAsli = $d['peserta']->map(fn ($p) => $p->jawabanPesertaUjianCbt()->get()->toArray())->all();
        $guru = $this->akunGuru($d['guru'], 'guru_mapel');
        $this->actingAs($guru)->post(route('input-nilai.store'), [
            'komponen_nilai_id' => $komponen->id,
            'nilai' => [$d['anggota'][1]->siswa_id => '91,50'],
            'catatan' => [$d['anggota'][1]->siswa_id => 'Nilai tugas pengganti STS.'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, 91.5], $r['baris']->pluck('rata')->all());
        $this->assertFalse($r['baris'][1]['nilai'][0]['dapat_dikecualikan']);
        $this->assertSame('Sangat Baik', $r['baris'][1]['nilai'][0]['keterangan']);
        $leger = app(LegerStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame($d['anggota'][0]->id, $leger['baris']->first()['anggota']->id);
        $this->assertSame(1, $leger['baris']->first()['ranking']);
        $this->assertSame(95.75, $leger['ringkasan']['rata_kelas']);
        $this->assertSame(95.75, $leger['statistik_mapel'][0]['rata']);
        $tingkat = app(LegerStsService::class)->bangunTingkat($d['kegiatan'], collect([$d['kelas']]), 9);
        $this->assertSame([100.0, 91.5], $tingkat['baris']->pluck('rata_leger')->all());
        $this->assertDatabaseHas('riwayat_nilai_pengganti_cbt', [
            'komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][1]->siswa_id,
            'peserta_ujian_cbt_id' => $d['peserta'][1]->id, 'dicatat_oleh_pengguna_id' => $guru->id,
            'nilai_sebelum' => null, 'nilai_sesudah' => 91.5, 'alasan' => 'Nilai tugas pengganti STS.',
        ]);
        $this->assertSame($pesertaAsli, $d['peserta'][1]->fresh()->toArray());
        $this->assertSame($jawabanAsli, $d['peserta']->map(fn ($p) => $p->jawabanPesertaUjianCbt()->get()->toArray())->all());
        $this->assertNull($d['peserta'][1]->fresh()->nilai_diterapkan_pada);
        $this->assertNull($d['peserta'][1]->fresh()->nilai_siswa_id);
        $this->assertFalse($d['ujian']->fresh()->tampilkan_hasil);

        $this->simpanPeriode($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->get(route('rapor-sts.index', ['kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $d['kelas']->id]))
            ->assertOk()->assertViewHas('laporan', fn ($r) => $r['baris']->pluck('rata')->all() === [100.0, 91.5]);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]))
            ->assertOk()->assertSee('91,50')->assertDontSeeText('Tidak mengikuti STS')
            ->assertDontSeeText('DRAF PRATINJAU');
    }

    public function test_nilai_manual_siswa_tidak_ikut_cbt_menerima_nol_dan_tidak_menganggap_kosong_sebagai_nol(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        foreach ([['0', 0.0], ['', null], ['87,65', 87.65], ['', null]] as [$input, $hasil]) {
            $this->actingAs($d['admin'])->post(route('input-nilai.store'), [
                'komponen_nilai_id' => $komponen->id,
                'nilai' => [$d['anggota'][1]->siswa_id => $input],
                'catatan' => [$d['anggota'][1]->siswa_id => 'Catatan penilaian manual.'],
            ])->assertSessionHasNoErrors();
            $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
            $this->assertSame($hasil, $r['baris'][1]['rata']);
            $this->assertSame($hasil, $r['baris'][1]['nilai'][0]['nilai']);
            $this->assertSame($hasil === null ? 'Belum tersedia' : ($hasil === 0.0 ? 'Perlu Bimbingan' : 'Baik'), $r['baris'][1]['nilai'][0]['keterangan']);
        }
        $this->assertSame('aktif', $d['peserta'][1]->fresh()->status);
        $this->assertNull($d['peserta'][1]->fresh()->nilai_diterapkan_pada);
        $this->assertDatabaseCount('jawaban_peserta_ujian_cbt', 1);
    }

    public function test_nilai_manual_di_komponen_cbt_tetap_terbaca_tanpa_baris_peserta_ujian(): void
    {
        $d = $this->fondasi();
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $d['peserta'][1]->jawabanPesertaUjianCbt()->delete();
        $d['peserta'][1]->delete();
        NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][1]->siswa_id, 'nilai' => 88.5]);
        $this->actingAs($d['admin'])->post(route('input-nilai.store'), [
            'komponen_nilai_id' => $komponen->id, 'nilai' => [$d['anggota'][1]->siswa_id => '95'],
            'catatan' => [$d['anggota'][1]->siswa_id => 'Perubahan tanpa data peserta.'],
        ])->assertSessionHasErrors('nilai.'.$d['anggota'][1]->siswa_id);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(88.5, $r['baris'][1]['rata']);
        $this->assertSame('Baik', $r['baris'][1]['nilai'][0]['keterangan']);
        $this->assertNull($r['baris'][1]['nilai'][0]['peserta_id']);
        $this->assertFalse($r['baris'][1]['nilai'][0]['dapat_dikecualikan']);
        $this->assertSame(100.0, $r['baris'][0]['rata']);
        $d['ujian']->kelasUjianCbt()->update(['komponen_nilai_id' => null]);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($r['baris'][1]['rata']);
        $this->assertDatabaseCount('peserta_ujian_cbt', 1);
    }

    public function test_nilai_manual_siswa_tidak_ikut_cbt_tetap_memeriksa_finalisasi_dan_cakupan(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][1]->siswa_id, 'nilai' => 89.25]);
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($r['baris'][1]['rata']);
        $this->assertSame('Belum difinalisasi guru mapel', $r['baris'][1]['nilai'][0]['status']);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $d['peserta'][1]->update(['status' => 'sedang_mengerjakan']);
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][1]['rata']);
        $d['peserta'][1]->update(['status' => 'nonaktif']);
        $this->assertSame(89.25, app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][1]['rata']);
        $guru = $komponen->guruMataPelajaran;
        $kelasLain = Kelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'nama' => 'IX.B', 'tingkat' => 9, 'aktif' => true]);
        $tahunLain = TahunPelajaran::create(['nama' => '2027/2028', 'aktif' => false]);
        $mapelLain = MataPelajaran::create(['kode' => 'MANUAL-IPA', 'nama' => 'IPA', 'aktif' => true]);
        foreach ([
            [$komponen, 'semester', 'genap'], [$komponen, 'jenis_komponen', 'sas_saj'], [$komponen, 'aktif', false],
            [$guru, 'kelas_id', $kelasLain->id], [$guru, 'tahun_pelajaran_id', $tahunLain->id],
            [$guru, 'mata_pelajaran_id', $mapelLain->id], [$guru, 'aktif', false],
            [$d['peserta'][1]->kelasUjianCbt, 'kelas_id', $kelasLain->id],
        ] as [$model, $kolom, $nilai]) {
            $asli = $model->getAttribute($kolom);
            $model->update([$kolom => $nilai]);
            $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
            $hasil = $r['baris'][1]['nilai']->firstWhere('mapel.id', $d['mapel']->id);
            $this->assertNull($hasil['nilai'], 'Nilai tidak boleh melewati batas '.$kolom);
            $this->assertSame('Komponen nilai STS tujuan perlu diperiksa', $hasil['status']);
            $model->update([$kolom => $asli]);
        }
        $komponen->nilaiSiswa()->where('siswa_id', $d['anggota'][1]->siswa_id)->update(['nilai' => 101]);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($r['baris'][1]['rata']);
        $this->assertSame('Nilai STS pada Input Nilai perlu diperiksa', $r['baris'][1]['nilai'][0]['status']);
    }

    public function test_nilai_manual_menggantikan_tampilan_pengecualian_tidak_mengikuti_sts(): void
    {
        $d = $this->fondasi();
        $this->tidakMengikuti($d);
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $this->simpanPeriode($d);
        $url = route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]);
        $this->put($url, $this->payloadPengecualian($d))->assertSessionHasNoErrors();
        $pengecualianAsli = PengecualianRaporSts::firstOrFail()->toArray();
        $this->post(route('input-nilai.store'), [
            'komponen_nilai_id' => $komponen->id, 'nilai' => [$d['anggota'][1]->siswa_id => '75,50'],
            'catatan' => [$d['anggota'][1]->siswa_id => 'Hasil tugas pengganti.'],
        ])->assertSessionHasNoErrors();
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(75.5, $r['baris'][1]['rata']);
        $this->assertSame(0, $r['baris'][1]['jumlah_pengecualian']);
        $this->assertSame('Cukup', $r['baris'][1]['nilai'][0]['keterangan']);
        $this->assertFalse($r['baris'][1]['nilai'][0]['dikecualikan']);
        $mid = $d['mapel']->id;
        $this->put($url, $this->payloadPengecualian($d))->assertSessionHasErrors("pengecualian.$mid.tidak_mengikuti");
        $this->assertSame($pengecualianAsli, PengecualianRaporSts::firstOrFail()->toArray());
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]))
            ->assertOk()->assertSee('75,50')->assertDontSeeText('Tidak mengikuti STS');
    }

    public function test_nilai_diterapkan_yang_dikosongkan_sebelum_penguncian_tidak_kembali_ke_skor_asli(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $this->actingAs($d['admin']);
        $komponen->nilaiSiswa()->where('siswa_id', $d['anggota'][0]->siswa_id)->update(['nilai' => 0]);
        $komponen->nilaiSiswa()->where('siswa_id', $d['anggota'][1]->siswa_id)->delete();
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(0.0, $laporan['baris'][0]['rata']);
        $this->assertNull($laporan['baris'][1]['rata']);
        $this->assertSame('Nilai STS pada Input Nilai belum tersedia', $laporan['baris'][1]['nilai'][0]['status']);
        $this->assertNull($d['peserta'][1]->fresh()->nilai_siswa_id);
        $this->assertNotNull($d['peserta'][1]->fresh()->nilai_diterapkan_pada);

        $this->simpanPeriode($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]))
            ->assertOk()->assertSeeText('Belum tersedia')->assertDontSee('0,00')
            ->assertViewHas('baris', fn ($baris) => $baris[0]['siap'] && $baris[0]['nilai'][0]['nilai'] === null);

        $this->post(route('input-nilai.store'), [
            'komponen_nilai_id' => $komponen->id,
            'nilai' => [$d['anggota'][1]->siswa_id => '87,65'],
        ])->assertSessionHasErrors('nilai.'.$d['anggota'][1]->siswa_id);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([0.0, null], $laporan['baris']->pluck('rata')->all());
        $this->assertNull($d['peserta'][1]->fresh()->nilai_siswa_id);
        $komponen->update(['aktif' => false]);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertTrue($laporan['baris']->every(fn ($r) => $r['rata'] === null));
    }

    public function test_nilai_komponen_cbt_tetap_memerlukan_finalisasi_dan_cakupan_sts_yang_sesuai(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($laporan['baris'][0]['rata']);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $d['peserta'][0]->update(['status' => 'sedang_mengerjakan']);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($laporan['baris'][0]['rata']);
        $this->assertSame(0.0, $laporan['baris'][1]['rata']);
        $d['peserta'][0]->update(['status' => 'selesai']);
        $komponen->update(['semester' => 'genap']);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertTrue($laporan['baris']->every(fn ($r) => $r['rata'] === null));
    }

    public function test_sumber_nilai_diterapkan_tidak_tertukar_dengan_siswa_atau_cakupan_lain(): void
    {
        $d = $this->fondasi();
        $komponen = $this->terapkanNilaiFondasi($d);
        $d['peserta'][0]->update(['nilai_siswa_id' => $d['peserta'][1]->fresh()->nilai_siswa_id]);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, 0.0], $laporan['baris']->pluck('rata')->all());
        $guru = $komponen->guruMataPelajaran;
        $tahunLain = TahunPelajaran::create(['nama' => '2027/2028', 'aktif' => false]);
        $kelasLain = Kelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'nama' => 'IX.B', 'tingkat' => 9, 'aktif' => true]);
        $mapelLain = MataPelajaran::create(['kode' => 'IPA-UJI', 'nama' => 'IPA', 'aktif' => true]);
        foreach ([
            [$komponen, 'jenis_komponen', 'sas_saj'], [$komponen, 'aktif', false],
            [$guru, 'kelas_id', $kelasLain->id], [$guru, 'tahun_pelajaran_id', $tahunLain->id],
            [$guru, 'mata_pelajaran_id', $mapelLain->id], [$guru, 'aktif', false],
        ] as [$model, $kolom, $nilai]) {
            $asli = $model->getAttribute($kolom);
            $model->update([$kolom => $nilai]);
            $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
            $hasil = $laporan['baris'][0]['nilai']->firstWhere('mapel.id', $d['mapel']->id);
            $this->assertNull($hasil['nilai'], 'Cakupan '.$kolom.' tidak boleh mengambil skor CBT lama.');
            $this->assertSame('Komponen nilai STS tujuan perlu diperiksa', $hasil['status']);
            $model->update([$kolom => $asli]);
        }
        $komponen->nilaiSiswa()->where('siswa_id', $d['anggota'][0]->siswa_id)->update(['nilai' => 101]);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($laporan['baris'][0]['rata']);
        $this->assertSame('Nilai STS pada Input Nilai perlu diperiksa', $laporan['baris'][0]['nilai'][0]['status']);
    }

    public function test_leger_kelas_menghitung_ranking_ringkasan_dan_statistik_mapel(): void
    {
        $d = $this->fondasi();
        $response = $this->actingAs($d['admin'])->get(route('leger-sts.index'))
            ->assertOk()
            ->assertSeeText('Leger STS')
            ->assertSeeText('Per Kelas')
            ->assertSeeText('Ranking kelas IX.A')
            ->assertSeeText('Mapel tertinggi')
            ->assertSeeText('Matematika')
            ->assertSeeText('Masuk ranking')
            ->assertSeeText('Nilai tersedia')
            ->assertSeeText('1 siswa')
            ->assertViewHas('leger');

        $leger = $response->viewData('leger');
        $this->assertSame([1, 2], $leger['baris']->pluck('ranking')->all());
        $this->assertSame([100.0, 0.0], $leger['baris']->pluck('rata_leger')->all());
        $this->assertSame(2, $leger['ringkasan']['masuk_ranking']);
        $this->assertSame(50.0, $leger['ringkasan']['rata_kelas']);
        $this->assertSame(100.0, $leger['ringkasan']['rata_tertinggi']);
        $this->assertSame(0.0, $leger['ringkasan']['rata_terendah']);
        $this->assertSame($d['mapel']->id, $leger['mapel_tertinggi']['mapel']->id);
        $this->assertSame(50.0, $leger['mapel_tertinggi']['rata']);
        $this->assertSame([1, 0, 0, 1], $leger['distribusi']->pluck('jumlah')->all());
    }

    public function test_leger_memberi_ranking_sama_dan_tidak_meranking_siswa_tanpa_nilai(): void
    {
        $d = $this->fondasi();
        $d['peserta'][1]->jawabanPesertaUjianCbt()->update(['skor' => 2]);

        $leger = app(LegerStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([1, 1], $leger['baris']->pluck('ranking')->all());
        $this->assertSame(100.0, $leger['ringkasan']['rata_kelas']);

        $d['peserta'][0]->jawabanPesertaUjianCbt()->update(['skor' => null]);
        $leger = app(LegerStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $belumLengkap = $leger['baris']->firstWhere('anggota.id', $d['anggota'][0]->id);
        $lengkap = $leger['baris']->firstWhere('anggota.id', $d['anggota'][1]->id);

        $this->assertNull($belumLengkap['ranking']);
        $this->assertNull($belumLengkap['rata_leger']);
        $this->assertSame('Belum ada nilai', $belumLengkap['status_ranking']);
        $this->assertSame(1, $lengkap['ranking']);
        $this->assertSame(1, $leger['ringkasan']['masuk_ranking']);
        $this->assertSame(1, $leger['ringkasan']['belum_masuk_ranking']);
    }

    public function test_leger_sementara_membagi_delapan_nilai_dengan_sebelas_mapel_tanpa_mengisi_nilai_kosong(): void
    {
        $d = $this->fondasi();
        $d['peserta'][0]->jawabanPesertaUjianCbt()->update(['skor' => 1.6]);
        $d['peserta'][1]->jawabanPesertaUjianCbt()->update(['skor' => null]);
        foreach (range(1, 10) as $i) {
            $mapel = MataPelajaran::create(['nama' => 'Mapel STS '.$i, 'kode' => 'MS-'.$i, 'aktif' => true]);
            $komponen = $this->komponenManualLeger($d, $mapel);
            if ($i <= 7) {
                NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][0]->siswa_id, 'nilai' => 80]);
                $service = app(StsManualService::class);
                $service->tetapkan($d['admin'], $komponen, $service->konteks($komponen)['sidik'], true);
            }
        }
        $asli = NilaiSiswa::orderBy('id')->get()->toArray();
        $jawabanAsli = JawabanPesertaUjianCbt::orderBy('id')->get()->toArray();
        $response = $this->actingAs($d['admin'])->get(route('leger-sts.index'))->assertOk()
            ->assertSeeText('Ranking sementara kelas IX.A')->assertSeeText('dibagi 11 mapel')
            ->assertSeeText('8/11 mapel')->assertSeeText('58,18');
        $leger = $response->viewData('leger');
        $a = $leger['baris']->firstWhere('anggota.id', $d['anggota'][0]->id);
        $b = $leger['baris']->firstWhere('anggota.id', $d['anggota'][1]->id);
        $this->assertSame(640.0, $a['jumlah_leger']);
        $this->assertSame(58.18, $a['rata_leger']);
        $this->assertSame(1, $a['ranking']);
        $this->assertSame(8, $a['jumlah_nilai_final']);
        $this->assertSame(3, $a['nilai']->whereNull('nilai')->count());
        $this->assertNull($b['jumlah_leger']);
        $this->assertNull($b['rata_leger']);
        $this->assertNull($b['ranking']);
        $this->assertTrue($leger['ranking_sementara']);
        $this->assertSame(58.18, $leger['ringkasan']['rata_kelas']);
        $this->assertSame(0, $leger['ringkasan']['lengkap_final']);
        $this->assertCount(0, app(LegerStsService::class)->kandidatPenghargaan($leger, 'keseluruhan', null, 10)['kandidat']);
        $rapor = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($rapor['baris'][0]['rata']);
        $this->assertSame($asli, NilaiSiswa::orderBy('id')->get()->toArray());
        $this->assertSame($jawabanAsli, JawabanPesertaUjianCbt::orderBy('id')->get()->toArray());
        $cetak = $this->get(route('leger-sts.cetak', ['mode' => 'kelas', 'kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $d['kelas']->id]))
            ->assertOk()->assertSeeText('Ranking sementara.')->assertSeeText('58,18')->assertSeeText('8/11 mapel');
        $this->fixtureLegerSementara('kelas', $response->getContent());
        $this->fixtureLegerSementara('kelascetak', $cetak->getContent());
    }

    public function test_ranking_sementara_paralel_memakai_pembagi_yang_sama_dan_penghargaan_hanya_nilai_final(): void
    {
        $d = $this->fondasi();
        $mapel = MataPelajaran::create(['nama' => 'Keminangkabauan', 'kode' => 'KMT', 'aktif' => true]);
        $komponen = $this->komponenManualLeger($d, $mapel);
        $nilaiA = NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][0]->siswa_id, 'nilai' => 80]);
        $kelasB = Kelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'nama' => 'IX.B', 'tingkat' => 9, 'aktif' => true]);
        GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $kelasB->id, 'mata_pelajaran_id' => $d['mapel']->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $d['kegiatan']->jadwalUjianCbt()->first()->kelas()->attach($kelasB);
        $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $d['ujian']->id, 'kelas_id' => $kelasB->id]);
        $relasi = $d['ujian']->soalUjianCbt()->first();
        foreach (['Citra Paralel', 'Dedi Paralel', 'Eka Belum Ujian'] as $i => $nama) {
            $siswa = Siswa::create(['nama_lengkap' => $nama, 'nisn' => '334567890'.$i, 'jenis_kelamin' => 'P', 'aktif' => true]);
            $anggota = AnggotaKelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $kelasB->id, 'siswa_id' => $siswa->id, 'nomor_absen' => $i + 1, 'status_keanggotaan' => 'aktif']);
            $peserta = PesertaUjianCbt::create(['ujian_cbt_id' => $d['ujian']->id, 'kelas_ujian_cbt_id' => $kelasUjian->id, 'anggota_kelas_id' => $anggota->id, 'nomor_peserta' => 'SEMENTARA-'.$i, 'status' => $i < 2 ? 'selesai' : 'aktif']);
            if ($i < 2) {
                $peserta->jawabanPesertaUjianCbt()->create(['soal_ujian_cbt_id' => $relasi->id, 'soal_cbt_id' => $relasi->soal_cbt_id, 'jawaban' => ['A'], 'skor' => 2]);
            }
        }
        $response = $this->actingAs($d['admin'])->get(route('leger-sts.index', ['mode' => 'tingkat', 'tingkat' => 9]))
            ->assertOk()->assertSeeText('Ranking sementara paralel tingkat 9')->assertSeeText('dibagi 2 mapel')
            ->assertSeeText('untuk seluruh siswa paralel')->assertSeeText('Draf');
        $leger = $response->viewData('legerTingkat');
        $this->assertSame([1, 2, 2, 4, null], $leger['baris']->pluck('ranking')->all());
        $this->assertSame([90.0, 50.0, 50.0, 0.0, null], $leger['baris']->pluck('rata_leger')->all());
        $this->assertTrue($leger['baris']->every(fn ($b) => $b['jumlah_mapel'] === 2));
        $this->assertSame(47.5, $leger['ringkasan']['rata_tingkat']);
        $this->assertSame([50.0, 45.0], $leger['statistik_kelas']->pluck('rata')->all());
        $this->assertSame([0.0, 0.0], $leger['statistik_kelas']->pluck('kelengkapan')->all());
        $service = app(LegerStsService::class);
        $this->assertSame(100.0, $service->bangun($d['kegiatan'], $kelasB)['baris']->first()['rata_leger']);
        $this->assertCount(0, $service->kandidatPenghargaan($leger, 'keseluruhan', null, 10)['kandidat']);
        $this->assertCount(0, $service->kandidatPenghargaan($leger, 'mapel', $mapel->id, 10)['kandidat']);
        $cetak = $this->get(route('leger-sts.cetak', ['mode' => 'tingkat', 'kegiatan_id' => $d['kegiatan']->id, 'tingkat' => 9]))
            ->assertOk()->assertSeeText('Ranking sementara.')->assertSeeText('Draf')->assertSeeText('90,00');
        $this->fixtureLegerSementara('tingkat', $response->getContent());
        $this->fixtureLegerSementara('tingkatcetak', $cetak->getContent());

        $nilaiA->update(['nilai' => 10]);
        $d['peserta'][0]->jawabanPesertaUjianCbt()->update(['skor' => 0.2]);
        $manual = app(StsManualService::class);
        $manual->tetapkan($d['admin'], $komponen, $manual->konteks($komponen)['sidik'], true);
        $leger = $service->bangunTingkat($d['kegiatan'], collect([$d['kelas'], $kelasB]), 9);
        $this->assertSame([1, 1, 3, 4, null], $leger['baris']->pluck('ranking')->all());
        $this->assertSame(10.0, $leger['baris']->firstWhere('anggota.id', $d['anggota'][0]->id)['rata_leger']);
        $kandidat = $service->kandidatPenghargaan($leger, 'keseluruhan', null, 10)['kandidat'];
        $this->assertCount(1, $kandidat);
        $this->assertSame($d['anggota'][0]->id, $kandidat[0]['anggota']->id);
        $this->assertSame(1, $kandidat[0]['ranking']);
        $this->assertSame(10.0, $kandidat[0]['nilai']);
        $this->assertTrue($leger['ranking_sementara']);
    }

    public function test_leger_memakai_draf_cbt_selesai_tetapi_bukan_pengerjaan_berjalan_atau_koreksi_belum_lengkap(): void
    {
        $d = $this->fondasi();
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $d['peserta'][1]->update(['status' => 'mengerjakan']);
        $asli = $d['ujian']->fresh()->toArray();
        $jawabanAsli = JawabanPesertaUjianCbt::orderBy('id')->get()->toArray();
        $service = app(LegerStsService::class);
        $leger = $service->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, null], $leger['baris']->pluck('rata_leger')->all());
        $this->assertSame(1, $leger['baris'][0]['jumlah_nilai_draf']);
        $this->assertSame(0, $leger['baris'][0]['jumlah_nilai_final']);
        $this->assertTrue($leger['ranking_sementara']);
        $this->assertSame(1, $leger['statistik_mapel'][0]['jumlah_draf']);
        $this->assertTrue(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris']->every(fn ($b) => $b['nilai'][0]['nilai'] === null));
        $this->assertCount(0, $service->kandidatPenghargaan($leger, 'mapel', $d['mapel']->id, 10)['kandidat']);
        $this->assertSame($asli, $d['ujian']->fresh()->toArray());
        $this->assertSame($jawabanAsli, JawabanPesertaUjianCbt::orderBy('id')->get()->toArray());

        foreach ([null, 3] as $skor) {
            $d['peserta'][0]->jawabanPesertaUjianCbt()->update(['skor' => $skor]);
            $this->assertSame(0, $service->bangun($d['kegiatan'], $d['kelas'])['ringkasan']['masuk_ranking']);
        }
        $d['peserta'][0]->jawabanPesertaUjianCbt()->update(['skor' => 1]);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $leger = $service->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(50.0, $leger['baris'][0]['rata_leger']);
        $this->assertSame(1, $leger['baris'][0]['jumlah_nilai_final']);
        $this->assertSame(0, $leger['baris'][0]['jumlah_nilai_draf']);
        $this->assertCount(1, $service->kandidatPenghargaan($leger, 'keseluruhan', null, 10)['kandidat']);
    }

    public function test_leger_draf_memakai_input_nilai_cbt_terhubung_dan_mempertahankan_validasi_komponen(): void
    {
        $d = $this->fondasi();
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        foreach ([42.5, 0] as $i => $nilai) {
            NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][$i]->siswa_id, 'nilai' => $nilai]);
        }
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $asli = NilaiSiswa::orderBy('id')->get()->toArray();
        $service = app(LegerStsService::class);
        $leger = $service->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([42.5, 0.0], $leger['baris']->pluck('rata_leger')->all());
        $this->assertTrue($leger['baris']->every(fn ($b) => $b['jumlah_nilai_draf'] === 1 && $b['jumlah_nilai_final'] === 0));
        $this->assertSame($asli, NilaiSiswa::orderBy('id')->get()->toArray());
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][0]['rata']);
        $komponen->update(['aktif' => false]);
        $this->assertSame(0, $service->bangun($d['kegiatan'], $d['kelas'])['ringkasan']['masuk_ranking']);
    }

    public function test_leger_draf_manual_diperbarui_setelah_koreksi_dan_finalisasi_tanpa_mempublikasikan_nilai(): void
    {
        $d = $this->fondasi();
        $mapel = MataPelajaran::create(['nama' => 'Praktik STS', 'aktif' => true]);
        $komponen = $this->komponenManualLeger($d, $mapel);
        $nilai = NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][0]->siswa_id, 'nilai' => 50]);
        NilaiSiswa::create(['komponen_nilai_id' => $komponen->id, 'siswa_id' => $d['anggota'][1]->siswa_id, 'nilai' => 100]);
        $service = app(LegerStsService::class);
        $leger = $service->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([75.0, 50.0], $leger['baris']->pluck('rata_leger')->all());
        $this->assertTrue($leger['ranking_sementara']);
        $manual = app(StsManualService::class);
        $manual->tetapkan($d['admin'], $komponen, $manual->konteks($komponen)['sidik'], true);
        $this->assertFalse($service->bangun($d['kegiatan'], $d['kelas'])['ranking_sementara']);
        $nilai->update(['nilai' => 0]);
        $leger = $service->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([1, 1], $leger['baris']->pluck('ranking')->all());
        $this->assertSame([50.0, 50.0], $leger['baris']->pluck('rata_leger')->all());
        $this->assertTrue($leger['baris']->every(fn ($b) => $b['jumlah_nilai_draf'] === 1));
        $this->assertTrue($leger['ranking_sementara']);
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][0]['rata']);
        $manual->tetapkan($d['admin'], $komponen, $manual->konteks($komponen)['sidik'], true);
        $this->assertFalse($service->bangun($d['kegiatan'], $d['kelas'])['ranking_sementara']);
        $this->assertFalse($d['ujian']->fresh()->tampilkan_hasil);
    }

    public function test_leger_tanpa_mapel_atau_dengan_komponen_manual_ambigu_tidak_menghasilkan_nilai_palsu(): void
    {
        $d = $this->fondasi();
        $kelasKosong = Kelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'nama' => 'IX.C', 'tingkat' => 9, 'aktif' => true]);
        $siswa = Siswa::create(['nama_lengkap' => 'Siswa Kelas Tanpa Mapel', 'nisn' => '4412345678', 'jenis_kelamin' => 'L', 'aktif' => true]);
        AnggotaKelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $kelasKosong->id, 'siswa_id' => $siswa->id, 'status_keanggotaan' => 'aktif']);
        $service = app(LegerStsService::class);
        $leger = $service->bangun($d['kegiatan'], $kelasKosong);
        $this->assertCount(0, $leger['mapel']);
        $this->assertNull($leger['baris'][0]['rata_leger']);
        $this->assertNull($leger['baris'][0]['ranking']);
        $mapel = MataPelajaran::create(['nama' => 'Komponen Ganda', 'aktif' => true]);
        $komponen = $this->komponenManualLeger($d, $mapel);
        $ganda = $komponen->replicate();
        $ganda->nama = 'Komponen STS lain';
        $ganda->save();
        foreach ([$komponen, $ganda] as $c) {
            NilaiSiswa::create(['komponen_nilai_id' => $c->id, 'siswa_id' => $d['anggota'][0]->siswa_id, 'nilai' => 99]);
        }
        $leger = $service->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(50.0, $leger['baris'][0]['rata_leger']);
        $this->assertNull($leger['baris'][0]['nilai']->firstWhere('mapel.id', $mapel->id)['nilai']);
    }

    public function test_leger_kelas_dapat_dicetak_dengan_format_landscape(): void
    {
        $d = $this->fondasi();
        $response = $this->actingAs($d['admin'])->get(route('leger-sts.cetak', [
            'mode' => 'kelas',
            'kegiatan_id' => $d['kegiatan']->id,
            'kelas_id' => $d['kelas']->id,
        ]))->assertOk()
            ->assertSeeText('LEGER NILAI SUMATIF TENGAH SEMESTER I')
            ->assertSeeText('IX.A')
            ->assertSeeText('Alya Contoh')
            ->assertSeeText('Cetak / Simpan PDF')
            ->assertSee('size:A4 landscape', false)
            ->assertSeeText('MTK-STS = Matematika');

        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(2, $response->viewData('leger')['baris']->count());
    }

    public function test_kandidat_penghargaan_kelas_mendukung_keseluruhan_mapel_dan_nilai_seri(): void
    {
        $d = $this->fondasi();
        $keseluruhan = $this->actingAs($d['admin'])->get(route('leger-sts.penghargaan', [
            'cakupan' => 'kelas',
            'kegiatan_id' => $d['kegiatan']->id,
            'kelas_id' => $d['kelas']->id,
            'kategori' => 'keseluruhan',
            'batas' => 10,
        ]))->assertOk()
            ->assertSeeText('Kandidat Penghargaan STS')
            ->assertSeeText('Siswa terbaik setiap mata pelajaran')
            ->assertSeeText('Juara Umum')
            ->assertSeeText('Matematika')
            ->assertViewHas('penghargaan');
        $this->assertSame([1, 2], $keseluruhan->viewData('penghargaan')['kandidat']->pluck('ranking')->all());
        $this->assertSame('Alya Contoh', $keseluruhan->viewData('penghargaan')['ringkasan_mapel'][0]['juara'][0]['anggota']->siswa->nama_lengkap);

        $d['peserta'][1]->jawabanPesertaUjianCbt()->update(['skor' => 2]);
        $mapel = $this->get(route('leger-sts.penghargaan', [
            'cakupan' => 'kelas',
            'kegiatan_id' => $d['kegiatan']->id,
            'kelas_id' => $d['kelas']->id,
            'kategori' => 'mapel',
            'mapel_id' => $d['mapel']->id,
            'batas' => 1,
        ]))->assertOk()->assertSeeText('Terbaik Mata Pelajaran');
        $this->assertSame([1, 1], $mapel->viewData('penghargaan')['kandidat']->pluck('ranking')->all());
        $this->assertSame(2, $mapel->viewData('penghargaan')['ringkasan']['jumlah_kandidat']);
        $this->get(route('leger-sts.penghargaan', [
            'cakupan' => 'kelas', 'kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $d['kelas']->id,
            'kategori' => 'mapel', 'mapel_id' => 999999,
        ]))->assertNotFound();
    }

    public function test_leger_tingkat_membandingkan_kelas_dan_menghitung_ranking_paralel(): void
    {
        $d = $this->fondasi();
        $kelasB = Kelas::create([
            'tahun_pelajaran_id' => $d['tahun']->id,
            'nama' => 'IX.B',
            'tingkat' => 9,
            'aktif' => true,
        ]);
        GuruMataPelajaran::create([
            'tahun_pelajaran_id' => $d['tahun']->id,
            'kelas_id' => $kelasB->id,
            'mata_pelajaran_id' => $d['mapel']->id,
            'pegawai_id' => $d['guru']->id,
            'jenis_penugasan' => 'pengampu',
            'aktif' => true,
        ]);
        $d['kegiatan']->jadwalUjianCbt()->first()->kelas()->attach($kelasB);
        $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $d['ujian']->id, 'kelas_id' => $kelasB->id]);
        $relasi = $d['ujian']->soalUjianCbt()->first();
        foreach ([['Citra Paralel', 2], ['Dedi Paralel', 1]] as $index => [$nama, $skor]) {
            $siswa = Siswa::create([
                'nama_lengkap' => $nama,
                'nis' => 'PB00'.$index,
                'nisn' => '223456789'.$index,
                'jenis_kelamin' => $index ? 'L' : 'P',
                'aktif' => true,
            ]);
            $anggota = AnggotaKelas::create([
                'tahun_pelajaran_id' => $d['tahun']->id,
                'kelas_id' => $kelasB->id,
                'siswa_id' => $siswa->id,
                'nomor_absen' => $index + 1,
                'status_keanggotaan' => 'aktif',
            ]);
            $peserta = PesertaUjianCbt::create([
                'ujian_cbt_id' => $d['ujian']->id,
                'kelas_ujian_cbt_id' => $kelasUjian->id,
                'anggota_kelas_id' => $anggota->id,
                'nomor_peserta' => 'PARALEL-'.$index,
                'status' => 'selesai',
            ]);
            $peserta->jawabanPesertaUjianCbt()->create([
                'soal_ujian_cbt_id' => $relasi->id,
                'soal_cbt_id' => $relasi->soal_cbt_id,
                'jawaban' => ['A'],
                'skor' => $skor,
            ]);
        }

        $response = $this->actingAs($d['admin'])->get(route('leger-sts.index', ['mode' => 'tingkat', 'tingkat' => 9]))
            ->assertOk()
            ->assertSeeText('Per Tingkat')
            ->assertSeeText('Perbandingan kelas')
            ->assertSeeText('Ranking paralel tingkat 9')
            ->assertSeeText('Citra Paralel')
            ->assertViewHas('legerTingkat');
        $leger = $response->viewData('legerTingkat');

        $this->assertSame(2, $leger['ringkasan']['jumlah_kelas']);
        $this->assertSame(4, $leger['ringkasan']['jumlah_siswa']);
        $this->assertSame(4, $leger['ringkasan']['masuk_ranking']);
        $this->assertSame(62.5, $leger['ringkasan']['rata_tingkat']);
        $this->assertSame([1, 1, 3, 4], $leger['baris']->pluck('ranking')->all());
        $this->assertSame('IX.B', $leger['statistik_kelas'][0]['kelas']->nama);
        $this->assertSame(1, $leger['statistik_kelas'][0]['ranking']);
        $this->assertSame(75.0, $leger['statistik_kelas'][0]['rata']);
        $this->assertSame('IX.A', $leger['statistik_kelas'][1]['kelas']->nama);
        $this->assertSame(2, $leger['statistik_kelas'][1]['ranking']);
        $this->assertSame([50.0, 75.0], $leger['statistik_mapel'][0]['per_kelas']->pluck('rata')->all());

        $cetak = $this->get(route('leger-sts.cetak', [
            'mode' => 'tingkat',
            'kegiatan_id' => $d['kegiatan']->id,
            'tingkat' => 9,
        ]))->assertOk()
            ->assertSeeText('Tingkat 9')
            ->assertSeeText('Citra Paralel')
            ->assertSeeText('IX.B')
            ->assertSeeText('A4 landscape');
        $penghargaan = $this->get(route('leger-sts.penghargaan', [
            'cakupan' => 'tingkat',
            'kegiatan_id' => $d['kegiatan']->id,
            'tingkat' => 9,
            'kategori' => 'mapel',
            'mapel_id' => $d['mapel']->id,
            'batas' => 3,
        ]))->assertOk()->assertSeeText('Tiga Besar Mata Pelajaran');
        $this->assertSame([1, 1, 3], $penghargaan->viewData('penghargaan')['kandidat']->pluck('ranking')->all());
        if (getenv('LEGER_PENGHARGAAN_FIXTURE')) {
            file_put_contents(storage_path('logs/leger-penghargaan-preview.html'), $penghargaan->getContent());
        }

        if (getenv('LEGER_TINGKAT_FIXTURE')) {
            file_put_contents(storage_path('logs/leger-tingkat-preview.html'), $response->getContent());
        }
        if (getenv('LEGER_CETAK_FIXTURE')) {
            file_put_contents(storage_path('logs/leger-tingkat-cetak-preview.html'), $cetak->getContent());
        }
    }

    public function test_koreksi_memerlukan_alasan_angka_valid_dan_mencegah_tabrakan_perubahan(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $payload = $this->payload($d);
        $id = $d['anggota'][0]->id;
        $payload['siswa'][$id]['sakit'] = 2;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasErrors("siswa.$id.catatan_koreksi");
        $payload['siswa'][$id]['catatan_koreksi'] = 'Koreksi';
        $payload['siswa'][$id]['izin'] = -1;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasErrors("siswa.$id.izin");
        $payload['siswa'][$id]['izin'] = 100;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasErrors("siswa.$id.sakit");
        $payload = $this->payload($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasErrors('versi');
        $this->assertDatabaseCount('kehadiran_rapor_sts', 2);
    }

    public function test_rincian_sebelas_mapel_terpisah_dari_baris_koreksi_kehadiran(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        foreach ([
            'Pendidikan Agama Islam', 'Pendidikan Pancasila', 'Bahasa Indonesia',
            'Bahasa Inggris', 'Ilmu Pengetahuan Alam (IPA)', 'Ilmu Pengetahuan Sosial (IPS)',
            'Pendidikan Jasmani, Olahraga, dan Kesehatan (PJOK)', 'Informatika',
            'Seni Budaya', 'Keminangkabauan',
        ] as $index => $nama) {
            $mapel = MataPelajaran::create(['kode' => 'UI-STS-'.$index, 'nama' => $nama, 'aktif' => true]);
            GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        }
        $id = $d['anggota'][0]->id;
        $d['anggota'][1]->siswa->update(['nama_lengkap' => 'Bima Contoh Nama Siswa yang Lebih Panjang']);
        $payload = $this->payload($d);
        $payload['siswa'][$id]['sakit'] = 2;
        $payload['siswa'][$id]['catatan_koreksi'] = 'Surat sakit diterima dari orang tua.';
        $payload['siswa'][$d['anggota'][1]->id]['diperiksa'] = 0;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $response = $this->get(route('rapor-sts.index'))->assertOk()
            ->assertSee('data-sts-grades="sts-nilai-'.$id.'"', false)
            ->assertSee('<dialog id="sts-grade-dialog"', false)
            ->assertSee('<template id="sts-nilai-'.$id.'">', false)
            ->assertSee('name="siswa['.$id.'][sidik_sumber]"', false)
            ->assertSee('name="siswa['.$id.'][catatan_koreksi]"', false)
            ->assertSee('aria-controls="sts-grade-dialog"', false)
            ->assertSeeText('1/11 mapel final')
            ->assertSeeText('Belum ada paket STS')
            ->assertSee('100,00')->assertSee('0,00')
            ->assertDontSee('<details class="sts-detail"', false)
            ->assertViewHas('laporan', fn ($laporan) => $laporan['mapel']->count() === 11);

        if (getenv('RAPOR_STS_FIXTURE')) {
            $pratinjau = $this->get(route('rapor-sts.cetak', [
                $d['kegiatan'], $d['kelas'], 'anggota_id' => $id, 'pratinjau' => 1,
            ]))->assertOk();
            file_put_contents(storage_path('logs/rapor-sts-preview.html'), $pratinjau->getContent());
        }
        if (getenv('LEGER_STS_FIXTURE')) {
            $leger = $this->get(route('leger-sts.index'))->assertOk();
            file_put_contents(storage_path('logs/leger-sts-preview.html'), $leger->getContent());
        }
        if (getenv('LEGER_CETAK_KELAS_FIXTURE')) {
            $cetakLeger = $this->get(route('leger-sts.cetak', [
                'mode' => 'kelas', 'kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $d['kelas']->id,
            ]))->assertOk();
            file_put_contents(storage_path('logs/leger-kelas-cetak-preview.html'), $cetakLeger->getContent());
        }

        preg_match('/<table class="sts-table">(.*?)<\/table>/s', $response->getContent(), $table);
        $this->assertStringNotContainsString('Pendidikan Jasmani', $table[1]);
        $this->assertStringNotContainsString('<template', $table[1]);
        $this->assertSame(2, substr_count($table[1], 'data-sts-row'));
        $this->assertSame(6, substr_count($table[1], 'data-sts-original='));

    }

    public function test_perubahan_sumber_dan_periode_memerlukan_pemeriksaan_ulang(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $lama = $this->payload($d);
        AbsensiSiswa::where('status_kehadiran', 'sakit')->update(['status_kehadiran' => 'izin']);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $lama)->assertSessionHasErrors('kehadiran');
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->simpanPeriode($d, ['tanggal_akhir_presensi' => '2026-09-21']);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertTrue($laporan['baris'][0]['sumber_berubah']);
        $this->assertFalse($laporan['baris'][0]['siap']);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertRedirect()->assertSessionHasErrors('cetak');
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'pratinjau' => 1]))->assertOk()->assertSeeText('DRAF PRATINJAU');
    }

    public function test_nilai_belum_final_tidak_hadir_dan_mapel_tanpa_paket_tidak_dianggap_nol(): void
    {
        $d = $this->fondasi();
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][0]['rata']);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $d['peserta'][1]->update(['status' => 'aktif', 'status_kehadiran_ujian' => 'sakit']);
        $rapor = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($rapor['baris'][1]['nilai'][0]['nilai']);
        $this->assertNull($rapor['baris'][1]['jumlah']);
        $mapel = MataPelajaran::create(['kode' => 'IPA-STS', 'nama' => 'Ilmu Pengetahuan Alam', 'aktif' => true]);
        GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $rapor = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertCount(2, $rapor['mapel']);
        $this->assertNull($rapor['baris'][0]['jumlah']);
        $this->assertFalse($rapor['baris'][0]['nilai_lengkap']);
    }

    public function test_hanya_wali_kelas_sendiri_dan_admin_kurikulum_boleh_mengakses(): void
    {
        $d = $this->fondasi();
        $wali = $this->akunGuru($d['guru'], 'wali_kelas');
        $asing = Kelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'nama' => 'IX.B', 'tingkat' => 9, 'aktif' => true]);
        $this->actingAs($wali)->get(route('rapor-sts.index'))->assertOk()->assertSeeText('Rapor STS');
        $this->get(route('leger-sts.index'))->assertOk()->assertSeeText('Leger STS');
        $this->get(route('leger-sts.index', ['mode' => 'tingkat', 'tingkat' => 9]))->assertOk()
            ->assertViewHas('legerTingkat', fn ($leger) => $leger['ringkasan']['jumlah_kelas'] === 1);
        $this->get(route('leger-sts.penghargaan', ['cakupan' => 'tingkat', 'tingkat' => 9]))->assertOk()
            ->assertViewHas('leger', fn ($leger) => $leger['ringkasan']['jumlah_kelas'] === 1);
        $this->get(route('leger-sts.index', ['mode' => 'tingkat', 'tingkat' => 8]))->assertNotFound();
        $this->get(route('leger-sts.cetak', ['mode' => 'tingkat', 'kegiatan_id' => $d['kegiatan']->id, 'tingkat' => 8]))->assertNotFound();
        $this->get(route('leger-sts.penghargaan', ['cakupan' => 'tingkat', 'tingkat' => 8]))->assertNotFound();
        $this->get(route('rapor-sts.index', ['kelas_id' => $asing->id]))->assertNotFound();
        $this->get(route('leger-sts.index', ['kelas_id' => $asing->id]))->assertNotFound();
        $this->get(route('leger-sts.cetak', ['mode' => 'kelas', 'kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $asing->id]))->assertNotFound();
        $this->get(route('leger-sts.penghargaan', ['cakupan' => 'kelas', 'kelas_id' => $asing->id]))->assertNotFound();
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $asing, 'pratinjau' => 1]))->assertForbidden();
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $asing]), [])->assertForbidden();
        $this->put(route('rapor-sts.pengaturan', [$d['kegiatan'], $asing]), [])->assertForbidden();
        $wali->daftarPeran()->sync([Peran::where('kode', 'guru_mapel')->value('id')]);
        $this->actingAs($wali->fresh())->get(route('rapor-sts.index'))->assertForbidden();
        $this->get(route('leger-sts.index'))->assertForbidden();
        $this->get(route('leger-sts.penghargaan'))->assertForbidden();
        $wali->daftarPeran()->sync([Peran::where('kode', 'wakil_pimpinan_kurikulum')->value('id')]);
        $this->actingAs($wali->fresh())->get(route('rapor-sts.index', ['kelas_id' => $asing->id]))->assertOk();
        $this->get(route('leger-sts.index', ['kelas_id' => $asing->id]))->assertOk();
    }

    public function test_batas_tahun_jenis_ujian_dan_siswa_luar_kelas_ditolak(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => 99999, 'pratinjau' => 1]))->assertNotFound();
        $payload = $this->payload($d);
        $payload['siswa'][99999] = array_values($payload['siswa'])[0];
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertNotFound();
        $this->assertDatabaseCount('kehadiran_rapor_sts', 0);
        $this->put(route('rapor-sts.pengaturan', [$d['kegiatan'], $d['kelas']]), [
            'versi' => 1, 'tanggal_awal_presensi' => '2025-07-01', 'tanggal_akhir_presensi' => '2026-09-20', 'tanggal_rapor' => '2026-09-26',
        ])->assertSessionHasErrors('tanggal_awal_presensi');
        $d['kegiatan']->update(['jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'SAS')->value('id')]);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'pratinjau' => 1]))->assertNotFound();
    }

    public function test_nilai_mengikuti_soal_yang_disajikan_dan_tidak_mencampur_kegiatan(): void
    {
        $d = $this->fondasi();
        $kedua = $d['ujian']->soalUjianCbt()->first()->replicate();
        $soal = $d['ujian']->soalUjianCbt()->first()->soalCbt->replicate();
        $soal->kode = 'STS-Q-2';
        $soal->save();
        $kedua->soal_cbt_id = $soal->id;
        $kedua->nomor_urut = 2;
        $kedua->bobot = 4;
        $kedua->save();
        $d['ujian']->update(['acak_soal' => true, 'jumlah_soal' => 1]);
        foreach ($d['peserta'] as $peserta) {
            $terpilih = app(PengacakPenyajianCbt::class)->urutkanSoal($d['ujian'], $peserta, $d['ujian']->soalUjianCbt()->get())->first();
            $peserta->jawabanPesertaUjianCbt()->updateOrCreate(['soal_ujian_cbt_id' => $terpilih->id], ['soal_cbt_id' => $terpilih->soal_cbt_id, 'jawaban' => ['A'], 'skor' => $terpilih->bobot]);
        }
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame([100.0, 100.0], $laporan['baris']->pluck('rata')->all());
        $kegiatanLain = $d['kegiatan']->replicate();
        $kegiatanLain->kode = 'STS-LAIN';
        $kegiatanLain->save();
        $this->assertNull(app(RaporStsService::class)->bangun($kegiatanLain, $d['kelas'])['baris'][0]['rata']);
        $d['ujian']->pesertaUjianCbt()->first()->jawabanPesertaUjianCbt()->update(['skor' => null]);
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][0]['rata']);
    }

    public function test_pemeriksaan_bisa_dibatalkan_dan_periode_mendatang_tidak_bisa_cetak_final(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $payload = $this->payload($d);
        $id = $d['anggota'][0]->id;
        $payload['siswa'][$id]['diperiksa'] = 0;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->assertNull(KehadiranRaporSts::where('anggota_kelas_id', $id)->first()->diperiksa_pada);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $id]))->assertRedirect()->assertSessionHasErrors('cetak');
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]))->assertOk();
        $this->simpanPeriode($d, ['tanggal_akhir_presensi' => '2026-09-28', 'tanggal_rapor' => '2026-09-30']);
        $payload = $this->payload($d);
        $payload['siswa'][$id]['alfa'] = 0;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasErrors("siswa.$id.catatan_koreksi");
        $payload['siswa'][$id]['alfa'] = 1;
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertRedirect()->assertSessionHasErrors('cetak');
    }

    public function test_sumber_nilai_ganda_dan_skor_tidak_valid_menahan_rapor_final(): void
    {
        $d = $this->fondasi();
        $d['peserta'][0]->jawabanPesertaUjianCbt()->update(['skor' => 3]);
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][0]['rata']);
        $jadwal = $d['kegiatan']->jadwalUjianCbt()->first()->replicate();
        $jadwal->waktu_mulai = '09:00';
        $jadwal->waktu_selesai = '10:00';
        $jadwal->save();
        $jadwal->kelas()->attach($d['kelas']);
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertNull($r['baris'][1]['rata']);
        $this->assertSame('Ada beberapa jadwal STS; periksa sumber nilai', $r['baris'][1]['nilai'][0]['status']);
    }

    public function test_tidak_mengikuti_sts_memerlukan_alasan_dan_dapat_dicetak_tanpa_nilai_nol(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->tidakMengikuti($d);
        app(KoreksiOtomatisCbtService::class)->koreksiUjian($d['ujian']);
        $this->assertNull($d['peserta'][1]->jawabanPesertaUjianCbt()->first());
        $url = route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]);
        $payload = $this->payloadPengecualian($d);
        $mid = $d['mapel']->id;
        $payload['pengecualian'][$mid]['alasan'] = '   ';
        $this->put($url, $payload)->assertSessionHasErrors("pengecualian.$mid.alasan");
        $payload = $this->payloadPengecualian($d);
        $this->put($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengecualian_rapor_sts', [
            'anggota_kelas_id' => $d['anggota'][1]->id, 'mata_pelajaran_id' => $mid,
            'aktif' => true, 'alasan' => 'Sakit berkepanjangan dan tidak mengikuti susulan.',
            'ditetapkan_oleh_pengguna_id' => $d['admin']->id,
        ]);
        $cetak = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]);
        $this->get($cetak)->assertRedirect()->assertSessionHasErrors('cetak');
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->get($cetak)->assertOk()->assertSeeText('Tidak mengikuti STS')
            ->assertDontSeeText('Sakit berkepanjangan dan tidak mengikuti susulan.')
            ->assertDontSeeText('DRAF PRATINJAU')
            ->assertViewHas('baris', fn ($b) => $b->count() === 1 && $b[0]['siap'] && $b[0]['rata'] === null && $b[0]['jumlah'] === null);
        $this->get(route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas']]))->assertOk();
        $this->assertSame('aktif', $d['peserta'][1]->fresh()->status);
        $this->assertSame('sakit', $d['peserta'][1]->fresh()->status_kehadiran_ujian);
        $this->assertFalse($d['ujian']->fresh()->tampilkan_hasil);
    }

    public function test_rata_rata_hanya_dari_mapel_bernilai_termasuk_nol_dan_menunggu_mapel_lain_yang_belum_final(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $soal = $d['ujian']->soalUjianCbt()->first();
        $tambahan = [];
        foreach ([2, 0] as $i => $skor) {
            $mapel = MataPelajaran::create(['kode' => 'RAPOR-TAMBAH-'.$i, 'nama' => 'Mapel tambahan '.$i, 'aktif' => true]);
            $ujian = $d['ujian']->replicate();
            $ujian->fill(['kode' => 'PAKET-TAMBAH-'.$i, 'mata_pelajaran_id' => $mapel->id])->save();
            $jadwal = $d['kegiatan']->jadwalUjianCbt()->first()->replicate();
            $jadwal->fill(['ujian_cbt_id' => $ujian->id, 'mata_pelajaran_id' => $mapel->id, 'waktu_mulai' => sprintf('%02d:00', 9 + $i), 'waktu_selesai' => sprintf('%02d:00', 10 + $i)])->save();
            $jadwal->kelas()->attach($d['kelas']);
            $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'kelas_id' => $d['kelas']->id]);
            $relasi = $ujian->soalUjianCbt()->create(['soal_cbt_id' => $soal->soal_cbt_id, 'nomor_urut' => 1, 'bobot' => 2]);
            $peserta = $d['peserta'][1]->replicate();
            $peserta->fill(['ujian_cbt_id' => $ujian->id, 'kelas_ujian_cbt_id' => $kelasUjian->id, 'nomor_peserta' => 'TAMBAH-'.$i])->save();
            $peserta->jawabanPesertaUjianCbt()->create(['soal_ujian_cbt_id' => $relasi->id, 'soal_cbt_id' => $soal->soal_cbt_id, 'jawaban' => ['A'], 'skor' => $skor]);
            $tambahan[] = $ujian;
        }
        $this->tidakMengikuti($d);
        $this->put(route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]), $this->payloadPengecualian($d))->assertSessionHasNoErrors();
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $cetak = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]);
        $this->get($cetak)->assertOk()->assertSeeText('dihitung dari 2 mata pelajaran')
            ->assertViewHas('baris', fn ($b) => $b[0]['jumlah'] === 100.0 && $b[0]['rata'] === 50.0 && $b[0]['jumlah_pengecualian'] === 1);
        $tambahan[0]->update(['hasil_difinalisasi_pada' => null]);
        $this->get($cetak)->assertOk()->assertSeeText('1 mata pelajaran belum tersedia')
            ->assertSeeText('Jumlah dan rata-rata belum dihitung')->assertDontSeeText('dihitung dari 1 mata pelajaran');
        $this->assertNull(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][1]['rata']);
    }

    public function test_pengecualian_tidak_bisa_menggantikan_nilai_atau_susulan_yang_masih_berjalan(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->tidakMengikuti($d);
        $mid = $d['mapel']->id;
        $url = route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]);
        $payload = $this->payloadPengecualian($d);
        foreach ([
            ['status_kehadiran_ujian' => 'belum_absen'], ['status_kehadiran_ujian' => 'hadir'],
            ['status_susulan' => 'dijadwalkan'], ['status_susulan' => 'selesai'],
            ['status' => 'selesai'], ['status' => 'sedang_mengerjakan'],
            ['waktu_mulai' => now()],
        ] as $perubahan) {
            $this->tidakMengikuti($d);
            $d['peserta'][1]->update($perubahan);
            $this->put($url, $payload)->assertSessionHasErrors("pengecualian.$mid.tidak_mengikuti");
            $this->assertDatabaseCount('pengecualian_rapor_sts', 0);
        }
        $this->tidakMengikuti($d);
        $d['ujian']->update(['hasil_difinalisasi_pada' => null]);
        $this->put($url, $payload)->assertSessionHasErrors("pengecualian.$mid.tidak_mengikuti");
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $jadwal = $d['kegiatan']->jadwalUjianCbt()->first();
        $jadwal->update(['tanggal' => '2026-09-27']);
        $this->put($url, $payload)->assertSessionHasErrors("pengecualian.$mid.tidak_mengikuti");
        $jadwal->update(['tanggal' => '2026-09-15']);
        $soal = $d['ujian']->soalUjianCbt()->first();
        $d['peserta'][1]->jawabanPesertaUjianCbt()->create(['soal_ujian_cbt_id' => $soal->id, 'soal_cbt_id' => $soal->soal_cbt_id, 'jawaban' => ['B'], 'skor' => 0]);
        $this->put($url, $payload)->assertSessionHasErrors("pengecualian.$mid.tidak_mengikuti");
        $this->assertDatabaseCount('pengecualian_rapor_sts', 0);
    }

    public function test_pengecualian_memeriksa_kewenangan_cakupan_dan_perubahan_data(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->tidakMengikuti($d);
        $mid = $d['mapel']->id;
        $url = route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]);
        $payload = $this->payloadPengecualian($d);
        $this->put($url, [...$payload, 'anggota_id' => 999999])->assertNotFound();
        $this->put($url, [...$payload, 'pengecualian' => [999999 => $payload['pengecualian'][$mid]]])->assertNotFound();
        $wali = $this->akunGuru($d['guru'], 'wali_kelas');
        $d['kelas']->update(['wali_kelas_id' => null]);
        $this->actingAs($wali)->put($url, $payload)->assertForbidden();
        $d['kelas']->update(['wali_kelas_id' => $d['guru']->id]);
        $wali->daftarPeran()->sync([Peran::where('kode', 'guru_mapel')->value('id')]);
        $this->actingAs($wali->fresh())->put($url, $payload)->assertForbidden();
        $wali->daftarPeran()->sync([Peran::where('kode', 'wali_kelas')->value('id')]);
        $this->actingAs($wali->fresh());
        $d['peserta'][1]->update(['status_kehadiran_ujian' => 'izin']);
        $this->put($url, $payload)->assertSessionHasErrors("pengecualian.$mid.tidak_mengikuti");
        $payload = $this->payloadPengecualian($d);
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->put($url, $payload)->assertSessionHasErrors('versi');
        $this->assertSame($wali->id, PengecualianRaporSts::first()->ditetapkan_oleh_pengguna_id);
    }

    public function test_pengecualian_bisa_dicabut_dan_tidak_berlaku_setelah_data_ujian_berubah(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->tidakMengikuti($d);
        $url = route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]);
        $this->put($url, $this->payloadPengecualian($d))->assertSessionHasNoErrors();
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $cetak = route('rapor-sts.cetak', [$d['kegiatan'], $d['kelas'], 'anggota_id' => $d['anggota'][1]->id]);
        $d['peserta'][1]->update(['status_susulan' => 'dijadwalkan']);
        $this->get($cetak)->assertOk()->assertSeeText('Belum tersedia')->assertDontSeeText('Tidak mengikuti STS');
        $d['peserta'][1]->update(['status_susulan' => null]);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()->addMinute()]);
        $this->get($cetak)->assertOk()->assertSeeText('Belum tersedia')->assertDontSeeText('Tidak mengikuti STS');
        $this->put($url, $this->payloadPengecualian($d))->assertSessionHasNoErrors();
        $this->get($cetak)->assertOk();
        $payload = $this->payloadPengecualian($d);
        $payload['pengecualian'][$d['mapel']->id]['tidak_mengikuti'] = 0;
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->get($cetak)->assertOk()->assertSeeText('Belum tersedia')->assertDontSeeText('Tidak mengikuti STS');
        $catatan = PengecualianRaporSts::first();
        $this->assertFalse($catatan->aktif);
        $this->assertNotNull($catatan->dibatalkan_pada);
        $this->assertSame($d['admin']->id, $catatan->dibatalkan_oleh_pengguna_id);
        $this->assertNotEmpty($catatan->alasan);
        $this->put($url, $this->payloadPengecualian($d))->assertSessionHasNoErrors();
        $d['peserta'][1]->update(['status' => 'selesai', 'waktu_mulai' => now()]);
        $soal = $d['ujian']->soalUjianCbt()->first();
        $d['peserta'][1]->jawabanPesertaUjianCbt()->create(['soal_ujian_cbt_id' => $soal->id, 'soal_cbt_id' => $soal->soal_cbt_id, 'jawaban' => ['A'], 'skor' => 2]);
        $this->get($cetak)->assertOk()->assertDontSeeText('Tidak mengikuti STS')
            ->assertViewHas('baris', fn ($b) => $b[0]['rata'] === 100.0 && $b[0]['jumlah_pengecualian'] === 0);
    }

    public function test_pengecualian_mapel_tanpa_paket_ditolak_dan_seluruh_perubahan_dibatalkan(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $this->tidakMengikuti($d);
        $mapel = MataPelajaran::create(['kode' => 'BELUM-STS', 'nama' => 'Belum ada paket', 'aktif' => true]);
        GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $payload = $this->payloadPengecualian($d);
        $payload['pengecualian'][$mapel->id] = ['tidak_mengikuti' => 1, 'alasan' => 'Tidak ikut', 'sidik_kondisi' => str_repeat('a', 64)];
        $this->put(route('rapor-sts.pengecualian', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasErrors('pengecualian.'.$mapel->id.'.tidak_mengikuti');
        $this->assertDatabaseCount('pengecualian_rapor_sts', 0);
        $this->assertSame($payload['versi'], RaporStsKelas::first()->versi);
    }

    private function komponenManualLeger(array $d, MataPelajaran $mapel): KomponenNilai
    {
        $guru = GuruMataPelajaran::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $d['guru']->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);

        return KomponenNilai::create(['guru_mata_pelajaran_id' => $guru->id, 'semester' => 'ganjil', 'jenis_komponen' => 'sts', 'nama' => 'STS Praktik '.$mapel->nama, 'aktif' => true]);
    }

    private function fixtureLegerSementara(string $nama, string $html): void
    {
        if (! getenv('NUSA_CAPTURE_LEGER_SEMENTARA')) {
            return;
        }
        $dir = storage_path('framework/testing/leger-sts-sementara');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.'/'.$nama.'.html', $html);
    }

    private function tidakMengikuti(array $d): void
    {
        $d['peserta'][1]->update(['status' => 'aktif', 'status_kehadiran_ujian' => 'sakit', 'status_susulan' => null, 'waktu_mulai' => null, 'waktu_selesai' => null]);
        $d['peserta'][1]->jawabanPesertaUjianCbt()->delete();
    }

    private function payloadPengecualian(array $d): array
    {
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $nilai = $laporan['baris'][1]['nilai']->firstWhere('mapel.id', $d['mapel']->id);

        return ['versi' => $laporan['pengaturan']->versi, 'anggota_id' => $d['anggota'][1]->id,
            'pengecualian' => [$d['mapel']->id => [
                'tidak_mengikuti' => 1, 'alasan' => 'Sakit berkepanjangan dan tidak mengikuti susulan.',
                'sidik_kondisi' => $nilai['sidik_kondisi'],
            ]],
        ];
    }

    public function test_rekap_lama_tanpa_koreksi_manual_mengikuti_periode_baru_dan_32_siswa_dapat_disimpan(): void
    {
        Carbon::setTestNow('2026-10-19 10:00');
        $d = $this->fondasi();
        $d['kelas']->update(['nama' => 'IX.A Bilingual']);
        for ($i = 3; $i <= 32; $i++) {
            $siswa = Siswa::create(['nama_lengkap' => 'Siswa Pemeriksaan '.$i, 'aktif' => true]);
            $d['anggota']->push(AnggotaKelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id,
                'siswa_id' => $siswa->id, 'nomor_absen' => $i, 'status_keanggotaan' => 'aktif']));
        }
        foreach ($d['anggota'] as $a) {
            foreach (['2026-08-31' => 'izin', '2026-10-08' => 'sakit'] as $tanggal => $status) {
                AbsensiSiswa::create(['tanggal' => $tanggal, 'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id,
                    'anggota_kelas_id' => $a->id, 'siswa_id' => $a->siswa_id, 'status_kehadiran' => $status]);
            }
        }
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-08-31', 'tanggal_akhir_presensi' => '2026-10-02', 'tanggal_rapor' => '2026-10-16']);
        $url = route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]);
        $this->put($url, $this->payload($d))->assertSessionHasNoErrors();
        $snapshot = KehadiranRaporSts::orderBy('id')->get()->toArray();
        $presensi = AbsensiSiswa::orderBy('id')->get()->toArray();
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-09-01', 'tanggal_akhir_presensi' => '2026-10-14', 'tanggal_rapor' => '2026-10-16']);
        $laporan = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertCount(32, $laporan['baris']);
        $this->assertSame(32, $laporan['baris']->where('rekap_diperbarui', true)->count());
        $this->assertSame(0, $laporan['baris']->where('diperiksa', true)->count());
        $this->assertTrue($laporan['baris']->every(fn ($b) => $b['kehadiran']['sakit'] === 1 && $b['kehadiran']['izin'] === 0));
        $index = route('rapor-sts.index', ['kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $d['kelas']->id]);
        $r = $this->get($index)->assertOk()->assertSeeText('rekap 32 siswa telah mengikuti sumber terbaru');
        $this->capturePemeriksaan('rekap-baru', $r->getContent());
        $this->assertSame($snapshot, KehadiranRaporSts::orderBy('id')->get()->toArray(), 'Loading a refreshed form must not write reviews.');
        $this->put($url, $this->payload($d))->assertSessionHasNoErrors()->assertSessionHas('berhasil');
        $baru = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $this->assertSame(32, $baru['baris']->where('diperiksa', true)->count());
        $this->assertSame(0, $baru['baris']->where('sumber_berubah', true)->count());
        $this->assertDatabaseCount('kehadiran_rapor_sts', 32);
        $this->assertSame($presensi, AbsensiSiswa::orderBy('id')->get()->toArray());
        $r = $this->get($index)->assertOk()->assertSeeText('Pemeriksaan kehadiran rapor disimpan.')->assertSeeText('32 dari 32 siswa sudah diperiksa');
        $this->capturePemeriksaan('tersimpan', $r->getContent());
    }

    public function test_koreksi_manual_beralasan_tetap_dipertahankan_saat_periode_berubah(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $id = $d['anggota'][0]->id;
        $payload = $this->payload($d);
        $payload['siswa'][$id]['sakit'] = 3;
        $payload['siswa'][$id]['catatan_koreksi'] = 'Koreksi sesuai surat sakit yang diverifikasi wali kelas.';
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertSessionHasNoErrors();
        $this->simpanPeriode($d, ['tanggal_awal_presensi' => '2026-08-01']);
        $baru = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);
        $b = $baru['baris']->firstWhere('anggota.id', $id);
        $this->assertSame(0, $b['sumber']['sakit']);
        $this->assertSame(3, $b['kehadiran']['sakit']);
        $this->assertSame($payload['siswa'][$id]['catatan_koreksi'], $b['koreksi']->catatan_koreksi);
        $this->assertFalse($b['rekap_diperbarui']);
        $this->assertTrue($b['sumber_berubah']);
        $this->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $this->payload($d))->assertSessionHasNoErrors();
        $this->assertTrue(app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas'])['baris'][0]['diperiksa']);
        $this->assertDatabaseHas('kehadiran_rapor_sts', ['anggota_kelas_id' => $id, 'sakit' => 3]);
    }

    public function test_gagal_simpan_menampilkan_pesan_dan_field_koreksi_tanpa_menghilangkan_isian(): void
    {
        $d = $this->fondasi();
        $this->simpanPeriode($d);
        $id = $d['anggota'][0]->id;
        $payload = $this->payload($d);
        $payload['siswa'][$id]['sakit'] = 2;
        $payload['siswa'][$id]['catatan_koreksi'] = '';
        $index = route('rapor-sts.index', ['kegiatan_id' => $d['kegiatan']->id, 'kelas_id' => $d['kelas']->id]);
        $r = $this->followingRedirects()->from($index)->put(route('rapor-sts.kehadiran', [$d['kegiatan'], $d['kelas']]), $payload)->assertOk();
        $this->assertDatabaseCount('kehadiran_rapor_sts', 0);
        $this->capturePemeriksaan('gagal-simpan', $r->getContent());
        $r->assertSeeText('Perubahan rapor belum tersimpan.')
            ->assertSeeText('Isi alasan koreksi karena jumlah berbeda dari presensi sumber.')
            ->assertSee('id="sts-catatan-'.$id.'"', false)->assertSee('aria-invalid="true"', false)
            ->assertSee('class="sts-row-has-error"', false);
        $doc = new \DOMDocument;
        @$doc->loadHTML($r->getContent());
        $this->assertSame('2', $doc->getElementById('sts-sakit-'.$id)->getAttribute('value'));
        $this->capturePemeriksaan('gagal-simpan', $r->getContent());
    }

    private function capturePemeriksaan(string $nama, string $html): void
    {
        if (getenv('NUSA_CAPTURE_PEMERIKSAAN_STS')) {
            File::ensureDirectoryExists(storage_path('framework/testing/pemeriksaan-sts'));
            File::put(storage_path('framework/testing/pemeriksaan-sts/'.$nama.'.html'), $html);
        }
    }

    private function simpanPeriode(array $d, array $ganti = []): void
    {
        $versi = RaporStsKelas::where('kelas_id', $d['kelas']->id)->value('versi') ?? 0;
        $this->actingAs($d['admin'])->put(route('rapor-sts.pengaturan', [$d['kegiatan'], $d['kelas']]), [
            'versi' => $versi, 'tanggal_awal_presensi' => '2026-07-01', 'tanggal_akhir_presensi' => '2026-09-20', 'tanggal_rapor' => '2026-09-26', ...$ganti,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function payload(array $d): array
    {
        $r = app(RaporStsService::class)->bangun($d['kegiatan'], $d['kelas']);

        return ['versi' => $r['pengaturan']->versi, 'siswa' => $r['baris']->mapWithKeys(fn ($b) => [$b['anggota']->id => [
            ...$b['kehadiran'], 'sidik_sumber' => $b['sidik_sumber'], 'diperiksa' => 1, 'catatan_koreksi' => $b['koreksi']?->catatan_koreksi,
        ]])->all()];
    }

    private function akunGuru(Pegawai $guru, string $peran): Pengguna
    {
        $akun = Pengguna::create(['nama' => 'Wali Kelas Uji', 'username' => 'wali-sts', 'kata_sandi' => 'test-pass', 'peran' => 'pegawai', 'pegawai_id' => $guru->id, 'aktif' => true, 'wajib_ganti_kata_sandi' => false]);
        $akun->daftarPeran()->sync([Peran::where('kode', $peran)->value('id')]);

        return $akun;
    }

    private function terapkanNilaiFondasi(array $d): KomponenNilai
    {
        $komponen = $this->hubungkanKomponenStsFondasi($d);
        $hasil = app(TerapkanNilaiCbtService::class)->terapkan($d['ujian'], $d['admin']->id);
        $this->assertSame(2, $hasil['ringkasan']['diterapkan']);

        return $komponen;
    }

    private function hubungkanKomponenStsFondasi(array $d): KomponenNilai
    {
        $komponen = KomponenNilai::create([
            'guru_mata_pelajaran_id' => $d['kelas']->guruMataPelajaran()->firstOrFail()->id,
            'semester' => 'ganjil', 'jenis_komponen' => 'sts', 'nama' => $d['kegiatan']->nama, 'aktif' => true,
        ]);
        $d['ujian']->kelasUjianCbt()->update(['komponen_nilai_id' => $komponen->id]);

        return $komponen;
    }

    private function fondasi(): array
    {
        $admin = Pengguna::create(['nama' => 'Admin Rapor', 'username' => 'admin-rapor', 'kata_sandi' => 'test-pass', 'peran' => 'administrator', 'aktif' => true, 'wajib_ganti_kata_sandi' => false]);
        $tahun = TahunPelajaran::create(['nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2027-06-30', 'aktif' => true]);
        $guru = Pegawai::create(['nama_lengkap' => 'Guru Wali Kelas, S.Pd.', 'nip' => '198001012005012001', 'jenis_kelamin' => 'P', 'jenis_pegawai' => 'Guru', 'aktif' => true]);
        $kelas = Kelas::create(['tahun_pelajaran_id' => $tahun->id, 'nama' => 'IX.A', 'tingkat' => 9, 'wali_kelas_id' => $guru->id, 'aktif' => true]);
        $mapel = MataPelajaran::create(['kode' => 'MTK-STS', 'nama' => 'Matematika', 'urutan' => 1, 'aktif' => true]);
        GuruMataPelajaran::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $guru->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $jenis = JenisUjianCbt::where('kode', 'STS')->firstOrFail();
        $kegiatan = KegiatanUjianCbt::create(['jenis_ujian_cbt_id' => $jenis->id, 'tahun_pelajaran_id' => $tahun->id, 'kode' => 'STS-UJI', 'nama' => 'Sumatif Tengah Semester', 'semester' => 'ganjil', 'tanggal_mulai' => '2026-09-15', 'tanggal_selesai' => '2026-09-20', 'status' => 'selesai']);
        $ujian = UjianCbt::create(['jenis_ujian_cbt_id' => $jenis->id, 'tahun_pelajaran_id' => $tahun->id, 'mata_pelajaran_id' => $mapel->id, 'kode' => 'RAPOR-PAKET', 'nama' => 'Matematika STS', 'semester' => 'ganjil', 'tingkat' => 9, 'jumlah_soal' => 1, 'acak_soal' => false, 'alur' => 'terpusat', 'status' => 'selesai', 'hasil_difinalisasi_pada' => now(), 'tanggal_mulai' => '2026-09-15 07:00:00', 'tanggal_selesai' => '2026-09-15 08:00:00']);
        $jadwal = $kegiatan->jadwalUjianCbt()->create(['ujian_cbt_id' => $ujian->id, 'mata_pelajaran_id' => $mapel->id, 'tanggal' => '2026-09-15', 'waktu_mulai' => '07:00', 'waktu_selesai' => '08:00', 'tingkat' => 9, 'status' => 'selesai']);
        $jadwal->kelas()->attach($kelas);
        $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'kelas_id' => $kelas->id]);
        $soal = SoalCbt::create(['tahun_pelajaran_id' => $tahun->id, 'mata_pelajaran_id' => $mapel->id, 'tingkat' => 9, 'kode' => 'STS-Q', 'jenis_soal' => 'pilihan_ganda', 'tingkat_kesulitan' => 'sedang', 'pertanyaan' => 'Hasil 1+1?', 'opsi' => ['pilihan' => ['A' => '2', 'B' => '3']], 'kunci_jawaban' => ['jawaban' => 'A'], 'skor_maksimal' => 2, 'status' => 'siap', 'aktif' => true]);
        $relasi = $ujian->soalUjianCbt()->create(['soal_cbt_id' => $soal->id, 'nomor_urut' => 1, 'bobot' => 2]);
        $anggota = collect();
        $peserta = collect();
        foreach (['Alya Contoh', 'Bima Contoh'] as $i => $nama) {
            $siswa = Siswa::create(['nama_lengkap' => $nama, 'nis' => 'N00'.$i, 'nisn' => '123456789'.$i, 'jenis_kelamin' => $i ? 'L' : 'P', 'aktif' => true]);
            $a = AnggotaKelas::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'siswa_id' => $siswa->id, 'nomor_absen' => $i + 1, 'status_keanggotaan' => 'aktif']);
            $p = PesertaUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'kelas_ujian_cbt_id' => $kelasUjian->id, 'anggota_kelas_id' => $a->id, 'nomor_peserta' => 'RAPOR-'.$i, 'status' => 'selesai']);
            $p->jawabanPesertaUjianCbt()->create(['soal_ujian_cbt_id' => $relasi->id, 'soal_cbt_id' => $soal->id, 'jawaban' => [$i ? 'B' : 'A'], 'skor' => $i ? 0 : 2]);
            $anggota->push($a);
            $peserta->push($p);
        }
        foreach (['2026-07-02' => 'sakit', '2026-07-03' => 'izin', '2026-09-25' => 'alfa'] as $tanggal => $status) {
            AbsensiSiswa::create(['tanggal' => $tanggal, 'tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'anggota_kelas_id' => $anggota[0]->id, 'siswa_id' => $anggota[0]->siswa_id, 'status_kehadiran' => $status, 'sumber' => 'manual']);
        }

        return compact('admin', 'tahun', 'guru', 'kelas', 'mapel', 'kegiatan', 'ujian', 'anggota', 'peserta');
    }
}
