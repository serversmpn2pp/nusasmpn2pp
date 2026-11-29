<?php

namespace Tests\Feature;

use App\Models\AbsensiSiswa;
use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\JadwalPiketGuru;
use App\Models\JenisPelanggaranSiswa;
use App\Models\Kelas;
use App\Models\LaporanPembinaanSiswa;
use App\Models\MataPelajaran;
use App\Models\NotifikasiPengguna;
use App\Models\OrangTuaWali;
use App\Models\Pegawai;
use App\Models\PengaturanAbsensi;
use App\Models\PengaturanPoinKeterlambatan;
use App\Models\PengecualianPresensiSiswa;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\RiwayatPerubahanAbsensiSiswa;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Models\TransaksiPoinSiswa;
use App\Services\Absensi\KoreksiPresensiSiswaService;
use App\Services\Absensi\ProsesScanAbsensi;
use App\Services\Mobile\TujuanNotifikasiMobileService;
use App\Services\Notifikasi\IsiPushNotifikasiService;
use App\Services\Pembinaan\PoinPresensiOtomatisService;
use App\Services\Piket\CatatKehadiranSiswaPiketService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PresensiManualTanpaKartuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-05 06:55:00');
        Http::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_piket_mencatat_tepat_waktu_tanpa_jam_dan_memberi_poin_sekali_meski_scan_otomatis_nonaktif(): void
    {
        $d = $this->data();
        $this->aturPoinManual($d, 5);
        $service = app(CatatKehadiranSiswaPiketService::class);
        $a = $service->catat($d['guru'], $d['anggota'], 'hadir', null, 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        $this->assertNull($a->jam_masuk);
        $this->assertNull($a->catatan);
        $this->assertSame('tepat_waktu', $a->status_masuk);
        $this->assertSame(0, $a->menit_terlambat);
        $this->assertSame(0, $a->sanksi_manual_menit);
        $this->assertSame(5, $a->poin_keterlambatan_terhitung);
        $riwayat = RiwayatPerubahanAbsensiSiswa::firstOrFail();
        $this->assertStringContainsString('Hadir tepat waktu', $riwayat->catatan);
        $this->assertStringContainsString('5 poin', $riwayat->catatan);
        $this->assertSame($d['guru']->id, $riwayat->dibuat_oleh_pengguna_id);
        Carbon::setTestNow('2026-11-05 08:30:00');
        $service->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi petugas.', 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($a->fresh());
        $this->assertNull($a->fresh()->jam_masuk);
        $this->assertSame('tepat_waktu', $a->fresh()->status_masuk);
        $this->assertDatabaseCount('laporan_pembinaan_siswa', 1);
        $this->assertDatabaseHas('laporan_pembinaan_siswa', [
            'jenis_presensi_otomatis' => LaporanPembinaanSiswa::PRESENSI_TANPA_KARTU,
            'menit_terlambat_tercatat' => null, 'waktu_kejadian' => null, 'total_poin' => 5,
        ]);
        $this->assertSame(5, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertDatabaseCount('transaksi_poin_siswa', 1);
        $this->assertSame(2, NotifikasiPengguna::where('kunci_unik', 'like', 'presensi-manual-%')->count());
    }

    public function test_hadir_manual_terlambat_tanpa_durasi_memakai_setelan_terlambat_bukan_poin_kartu(): void
    {
        $d = $this->data();
        $this->aturPoinManual($d, 5, 18);
        Carbon::setTestNow('2026-11-05 07:18:01');
        $this->withToken($d['guru']->createToken('Tes piket', ['mobile'])->plainTextToken)
            ->patchJson(route('api.v1.piket-saya.kehadiran.update', $d['anggota']), [
                'status_kehadiran' => 'hadir', 'status_masuk_manual' => 'terlambat', 'alasan_hadir_manual' => 'kartu_hilang',
            ])->assertOk()->assertJsonPath('data.status_masuk', 'terlambat');
        $a = AbsensiSiswa::firstOrFail();
        $this->assertNull($a->jam_masuk);
        $this->assertSame('terlambat', $a->status_masuk);
        $this->assertSame(0, $a->menit_terlambat);
        $this->assertSame('Durasi tidak tercatat', $a->labelDurasiTerlambat());
        $this->assertSame(18, $a->poin_keterlambatan_terhitung);
        $this->assertStringContainsString('18 poin sesuai aturan keterlambatan', $a->catatanKehadiran());
        $this->assertStringContainsString('Kartu pelajar hilang', $a->catatanKehadiran());
        $this->assertSame(18, (int) TransaksiPoinSiswa::sum('poin'));

        $filter = ['tanggal' => '2026-11-05', 'status' => 'terlambat'];
        $this->app['auth']->forgetGuards();
        $this->withToken($d['admin']->createToken('Tes rekap', ['mobile'])->plainTextToken)
            ->getJson(route('api.v1.rekap-presensi-siswa.index', $filter))
            ->assertOk()->assertJsonPath('data.ringkasan.terlambat', 1)
            ->assertJsonPath('data.items.0.presensi.status_masuk', 'terlambat')
            ->assertJsonPath('data.items.0.presensi.hadir_manual_tanpa_jam', true);
        $this->actingAs($d['admin'], 'web')->get(route('rekap-absensi-harian.index', $filter))
            ->assertOk()->assertSee('Durasi tidak tercatat');
    }

    public function test_scan_masuk_terlambat_tetap_mencatat_jam_asli_dan_poin_scan(): void
    {
        $d = $this->data();
        $jenis = JenisPelanggaranSiswa::create(['kode' => 'KARTU_UJI', 'nama' => 'Aturan kartu', 'tingkat' => 'ringan', 'poin' => 5, 'aktif' => true]);
        $d['pengaturan']->update(['aktif' => true, 'otomatis_langsung' => true, 'berlaku_mulai' => '2026-11-05',
            'poin_terlambat' => 15, 'pelanggaran_hadir_manual_id' => $jenis->id]);
        Carbon::setTestNow('2026-11-05 07:05:00');
        $this->assertTrue(app(ProsesScanAbsensi::class)->proses($d['siswa']->nisn, now(), 'masuk')['berhasil']);
        $a = AbsensiSiswa::firstOrFail();
        $this->assertSame('07:05:00', $a->jam_masuk);
        $this->assertSame(5, $a->menit_terlambat);
        $this->assertFalse($a->hadirManualTanpaJam());
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertDatabaseHas('laporan_pembinaan_siswa', ['jenis_presensi_otomatis' => 'terlambat', 'total_poin' => 15]);
    }

    public function test_koreksi_admin_dari_api_dan_web_memakai_aturan_sama_tanpa_poin_ganda(): void
    {
        $d = $this->data();
        $this->aturPoinManual($d, 5);
        $d['pengaturan']->update(['aktif' => true, 'otomatis_langsung' => true, 'berlaku_mulai' => '2026-11-05']);
        $payload = $this->payloadManual('tepat_waktu') + ['alasan_hadir_manual' => 'kartu_hilang', 'sanksi_manual_menit' => 5, 'poin_keterlambatan_terhitung' => 0];
        unset($payload['catatan']);
        $this->withToken($d['admin']->createToken('Tes presensi')->plainTextToken)
            ->patchJson(route('api.v1.rekap-presensi-siswa.update', $d['anggota']), $payload)->assertOk();
        $this->assertSame(5, (int) TransaksiPoinSiswa::sum('poin'));
        $late = array_replace($payload, ['status_masuk_manual' => 'terlambat', 'catatan' => '']);
        $url = route('rekap-absensi-harian.koreksi.update', $d['anggota']);
        $this->actingAs($d['admin'], 'web')->put($url, $late)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->put($url, $late)->assertRedirect()->assertSessionHasNoErrors();
        $a = AbsensiSiswa::firstOrFail();
        $this->assertNull($a->jam_masuk);
        $this->assertNull($a->catatan);
        $this->assertSame('terlambat', $a->status_masuk);
        $this->assertSame(0, $a->menit_terlambat);
        $this->assertSame(15, $a->poin_keterlambatan_terhitung);
        $this->assertSame('kartu_hilang', $a->alasan_hadir_manual);
        $this->assertDatabaseCount('laporan_pembinaan_siswa', 1);
        $this->assertDatabaseCount('transaksi_poin_siswa', 2);
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $this->put($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(5, (int) TransaksiPoinSiswa::sum('poin'));
    }

    public function test_perubahan_menjadi_sakit_membatalkan_poin_dan_membersihkan_penanda_manual(): void
    {
        $d = $this->data();
        $service = app(CatatKehadiranSiswaPiketService::class);
        $a = $service->catat($d['guru'], $d['anggota'], 'hadir', 'Konfirmasi awal.', 'kartu_hilang', statusMasukManual: 'terlambat');
        $service->catat($d['guru'], $d['anggota'], 'sakit', 'Ternyata tidak hadir; surat sakit diterima.');
        $a->refresh();
        $this->assertNull($a->jam_masuk);
        $this->assertNull($a->alasan_hadir_manual);
        $this->assertSame(0, $a->sanksi_manual_menit);
        $this->assertSame(0, $a->poin_keterlambatan_terhitung);
        $this->assertSame(0, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertNull($a->keteranganSanksiManual());
    }

    public function test_koreksi_scan_asli_tidak_terkena_sanksi_manual_dan_riwayat_lama_tidak_diberi_poin_baru(): void
    {
        $d = $this->data();
        $hasil = app(ProsesScanAbsensi::class)->proses($d['siswa']->nisn, now(), 'masuk');
        $this->assertTrue($hasil['berhasil']);
        $service = app(KoreksiPresensiSiswaService::class);
        $service->koreksi($d['admin'], $d['anggota'], $this->payload());
        $service->koreksi($d['admin'], $d['anggota'], $this->payload());
        $a = AbsensiSiswa::firstOrFail();
        $this->assertSame(0, $a->sanksi_manual_menit);
        $this->assertSame(0, $a->menit_terlambat);
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
        $a->update(['sumber' => 'guru_piket', 'jam_masuk' => null, 'status_masuk' => 'manual']);
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($a->fresh());
        $this->assertSame(0, $a->fresh()->sanksi_manual_menit);
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
    }

    public function test_pengecualian_presensi_dan_poin_nol_tidak_mengaku_mendapat_lima_belas_poin(): void
    {
        $d = $this->data();
        PengecualianPresensiSiswa::create(['tahun_pelajaran_id' => $d['tahun']->id, 'tanggal_mulai' => '2026-11-05',
            'tanggal_selesai' => '2026-11-05', 'jenis' => 'pjj', 'alasan' => 'PJJ bencana asap', 'aktif' => true,
            'kunci_pratinjau' => (string) Str::uuid(), 'dampak_pratinjau' => []]);
        $a = app(CatatKehadiranSiswaPiketService::class)->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi.', 'kartu_hilang', statusMasukManual: 'tepat_waktu');
        $this->assertSame(0, $a->poin_keterlambatan_terhitung);
        $this->assertStringNotContainsString('mendapat 15 poin', $a->catatanKehadiran());
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
    }

    public function test_alasan_dan_poin_tampil_untuk_siswa_dan_orang_tua_terhubung_saja(): void
    {
        $d = $this->data();
        $a = app(CatatKehadiranSiswaPiketService::class)->catat($d['guru'], $d['anggota'], 'hadir', 'Catatan privat petugas.', 'kartu_hilang', statusMasukManual: 'terlambat');
        foreach ([$d['akunSiswa'], $d['orangTua']] as $akun) {
            $this->withToken($akun->createToken('Tes kehadiran')->plainTextToken)
                ->getJson(route('api.v1.kehadiran-saya', ['siswa_id' => $d['siswa']->id, 'bulan' => '2026-11']))
                ->assertOk()->assertJsonPath('data.hari_ini.menit_terlambat', 0)
                ->assertJsonPath('data.hari_ini.label_status', 'Hadir terlambat')
                ->assertJsonPath('data.hari_ini.jam_masuk', null)
                ->assertJsonPath('data.riwayat.0.poin_keterlambatan', 15)
                ->assertJsonPath('data.hari_ini.keterangan_sanksi_manual', $a->keteranganSanksiManual());
        }
        $this->actingAs($d['orangTua'])->get(route('presensi-anak.index', ['siswa_id' => $d['siswa']->id, 'bulan' => '2026-11']))
            ->assertOk()->assertSee('Kartu pelajar hilang')->assertSee('15 poin')->assertSee('hubungi admin sekolah');
        $items = NotifikasiPengguna::where('kunci_unik', 'like', 'presensi-manual-%')->get();
        $this->assertEqualsCanonicalizing([$d['akunSiswa']->id, $d['orangTua']->id], $items->pluck('pengguna_id')->all());
        foreach ($items as $n) {
            $this->assertStringContainsString('15 poin', $n->pesan);
            $this->assertStringContainsString('Kartu pelajar hilang', $n->pesan);
            $this->assertStringContainsString('hadir terlambat', $n->pesan);
            $this->assertStringNotContainsString('menit', $n->pesan);
            $this->assertStringNotContainsString('pukul', $n->pesan);
            $push = app(IsiPushNotifikasiService::class)->untuk($n);
            $this->assertStringContainsString('15 poin', $push['body']);
            $this->assertStringContainsString('hadir terlambat', $push['body']);
            $this->assertStringNotContainsString('menit', $push['body']);
            $this->assertStringNotContainsString('privat', $push['body']);
            $this->assertStringNotContainsString($d['siswa']->nama_lengkap, $push['body']);
            $this->assertStringStartsWith($n->pengguna_id === $d['orangTua']->id ? '/kehadiran-anak-saya?' : '/kehadiran-saya?', app(TujuanNotifikasiMobileService::class)->untuk($n));
        }
        Http::assertNothingSent();
    }

    public function test_scan_pulang_tidak_menghilangkan_sanksi_manual_dan_koreksi_izin_membatalkannya(): void
    {
        $d = $this->data();
        $a = app(CatatKehadiranSiswaPiketService::class)->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi.', 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        Carbon::setTestNow('2026-11-05 14:15:00');
        $scan = app(ProsesScanAbsensi::class)->proses($d['siswa']->nisn, now(), 'pulang');
        $this->assertTrue($scan['berhasil']);
        $this->assertSame('scan', $a->fresh()->sumber);
        $this->assertSame('tepat_waktu', $a->fresh()->status_masuk);
        $this->assertSame(0, $a->fresh()->menit_terlambat);
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $service = app(KoreksiPresensiSiswaService::class);
        $service->koreksi($d['admin'], $d['anggota'], $this->payloadManual('terlambat') + ['jam_pulang' => '14:15:00']);
        $this->assertNull($a->fresh()->jam_masuk);
        $this->assertSame('terlambat', $a->fresh()->status_masuk);
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $service->koreksi($d['admin'], $d['anggota'], ['tanggal' => '2026-11-05', 'status_kehadiran' => 'izin', 'catatan' => 'Koreksi setelah konfirmasi orang tua.']);
        $this->assertSame(0, $a->fresh()->poin_keterlambatan_terhitung);
        $this->assertSame(0, (int) TransaksiPoinSiswa::sum('poin'));
    }

    public function test_sumber_masuk_manual_dan_scan_pulang_dipisah_pada_web_dan_native(): void
    {
        $d = $this->data();
        $tanggal = '2026-11-05';
        $d['admin']->update(['nama' => 'Petugas Presensi Uji']);
        PengaturanAbsensi::where('hari', 'kamis')->update([
            'jam_scan_pulang_mulai' => '11:00', 'jam_pulang' => '11:20',
        ]);
        Carbon::setTestNow($tanggal.' 09:48:21');
        $absensi = app(KoreksiPresensiSiswaService::class)->koreksi($d['admin'], $d['anggota'],
            $this->payloadManual('tepat_waktu') + ['alasan_hadir_manual' => 'tidak_membawa_kartu']);
        Carbon::setTestNow($tanggal.' 11:25:03');
        $scan = app(ProsesScanAbsensi::class)->proses($d['siswa']->nisn, now(), 'pulang');
        $this->assertTrue($scan['berhasil']);
        $this->assertSame('scan', $absensi->refresh()->sumber);
        $sebelumDibaca = $absensi->getAttributes();
        $parameter = ['anggotaKelas' => $d['anggota'], 'tanggal' => $tanggal];
        $token = $d['admin']->createToken('Tes sumber presensi', ['mobile'])->plainTextToken;

        $this->withToken($token)->getJson(route('api.v1.rekap-presensi-siswa.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertJsonPath('data.items.0.presensi.sumber_masuk_label', 'Input manual')
            ->assertJsonPath('data.items.0.presensi.sumber_pulang_label', 'Scanner')
            ->assertJsonPath('data.items.0.presensi.ada_scan_masuk', false)
            ->assertJsonMissingPath('data.items.0.riwayat');

        $this->getJson(route('api.v1.rekap-presensi-siswa.show', $parameter))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('data.item.presensi.jam_masuk', null)
            ->assertJsonPath('data.item.presensi.status_masuk', 'tepat_waktu')
            ->assertJsonPath('data.item.presensi.sumber_masuk', 'manual')
            ->assertJsonPath('data.item.presensi.jam_pulang', '11:25')
            ->assertJsonPath('data.item.presensi.sumber_pulang', 'scan')
            ->assertJsonPath('data.riwayat.0.dibuat_oleh', 'Petugas Presensi Uji')
            ->assertJsonPath('data.riwayat.0.dibuat_pada', $tanggal.'T09:48:21+07:00')
            ->assertJsonPath('data.riwayat.0.dibuat_pada_label', '05 Nov 2026, 09:48:21 WIB');

        $rekap = $this->actingAs($d['admin'], 'web')->get(route('rekap-absensi-harian.index', ['tanggal' => $tanggal]))
            ->assertOk()->assertSee(route('rekap-absensi-harian.rincian', $parameter))
            ->assertSee('Tepat waktu')->assertSee('Input manual')->assertSee('11:25')->assertSee('Scanner');
        $rincian = $this->get(route('rekap-absensi-harian.rincian', $parameter))
            ->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee('Hadir tepat waktu')->assertSee('Input manual')->assertSee('11:25')->assertSee('Scanner')
            ->assertSee('Petugas Presensi Uji')->assertSee('05 Nov 2026, 09:48:21 WIB');
        $formKoreksi = $this->get(route('rekap-absensi-harian.koreksi.edit', $parameter))
            ->assertOk()->assertSee('Input manual')->assertSee('11:25 &middot; Scanner', false);
        $this->assertSame($sebelumDibaca, $absensi->fresh()->getAttributes());
        $this->assertSame(0, $absensi->menit_terlambat);
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertDatabaseCount('riwayat_perubahan_absensi_siswa', 1);

        if (getenv('NUSA_CAPTURE_REKAP_SUMBER')) {
            File::ensureDirectoryExists(storage_path('framework/testing/rekap-sumber'));
            File::put(storage_path('framework/testing/rekap-sumber/rekap.html'), $rekap->getContent());
            File::put(storage_path('framework/testing/rekap-sumber/rincian.html'), $rincian->getContent());
            File::put(storage_path('framework/testing/rekap-sumber/koreksi.html'), $formKoreksi->getContent());
        }
    }

    public function test_poin_nol_dihormati_dan_tanpa_pengaturan_memakai_nilai_bawaan_lima_belas(): void
    {
        $d = $this->data();
        $jenis = JenisPelanggaranSiswa::create(['kode' => 'KARTU_NOL', 'nama' => 'Pengecualian poin kartu', 'tingkat' => 'ringan', 'poin' => 0, 'aktif' => true]);
        $d['pengaturan']->update(['pelanggaran_hadir_manual_id' => $jenis->id]);
        $service = app(CatatKehadiranSiswaPiketService::class);
        $a = $service->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi.', 'kartu_hilang', statusMasukManual: 'tepat_waktu');
        $this->assertSame(0, $a->poin_keterlambatan_terhitung);
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
        $d['pengaturan']->delete();
        $a = $service->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi.', 'kartu_hilang', statusMasukManual: 'tepat_waktu');
        $this->assertSame(0, $a->poin_keterlambatan_terhitung);
        Carbon::setTestNow('2026-11-12 06:55:00');
        $a = $service->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi.', 'kartu_hilang', statusMasukManual: 'tepat_waktu');
        $this->assertSame(15, $a->poin_keterlambatan_terhitung);
    }

    public function test_aturan_dan_poin_manual_dibekukan_saat_kehadiran_dicatat(): void
    {
        $d = $this->data();
        $jenis = JenisPelanggaranSiswa::create(['kode' => 'KARTU_DINAMIS', 'nama' => 'Tidak membawa kartu', 'tingkat' => 'ringan', 'poin' => 10, 'aktif' => true]);
        $d['pengaturan']->update(['pelanggaran_hadir_manual_id' => $jenis->id, 'poin_terlambat' => 35]);
        $service = app(CatatKehadiranSiswaPiketService::class);
        $a = $service->catat($d['guru'], $d['anggota'], 'hadir', 'Dikonfirmasi petugas.', 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        $this->assertSame(10, $a->poin_keterlambatan_terhitung);
        $this->assertSame('Tidak membawa kartu', $a->aturan_poin_hadir_manual['nama']);
        $jenis->update(['poin' => 25, 'nama' => 'Kartu belum dipindai']);
        $d['pengaturan']->update(['poin_terlambat' => 42]);
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($a);
        $this->assertSame(10, $a->fresh()->poin_keterlambatan_terhitung);
        $this->assertStringContainsString('Tidak membawa kartu', $a->fresh()->keteranganSanksiManual());
        $this->assertDatabaseCount('transaksi_poin_siswa', 1);
        Carbon::setTestNow('2026-11-12 06:55:00');
        $baru = $service->catat($d['guru'], $d['anggota'], 'hadir', 'Dicatat petugas.', 'kartu_hilang', statusMasukManual: 'terlambat');
        $this->assertSame(42, $baru->poin_keterlambatan_terhitung);
        $this->assertSame('Kartu belum dipindai', $baru->aturan_poin_hadir_manual['nama']);
        $this->assertSame(35, $a->fresh()->aturan_poin_hadir_manual['poin_terlambat']);
        $this->assertSame(2, TransaksiPoinSiswa::count());
        $pesan = NotifikasiPengguna::where('kunci_unik', 'like', 'presensi-manual-%')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Kartu belum dipindai', $pesan->pesan);
        $this->assertStringContainsString('Kartu belum dipindai', app(IsiPushNotifikasiService::class)->untuk($pesan)['body']);
        $this->assertStringContainsString('42 poin sesuai aturan keterlambatan', app(IsiPushNotifikasiService::class)->untuk($pesan)['body']);
        Carbon::setTestNow('2026-11-19 06:55:00');
        $tepat = $service->catat($d['guru'], $d['anggota'], 'hadir', null, 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        $this->assertSame(25, $tepat->poin_keterlambatan_terhitung);
    }

    public function test_pemrosesan_ulang_riwayat_flat_tidak_mengubah_poin_lama(): void
    {
        $d = $this->data();
        $this->aturPoinManual($d, 5);
        $piket = app(CatatKehadiranSiswaPiketService::class);
        $a = $piket->catat($d['guru'], $d['anggota'], 'hadir', null, 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        $snapshotLama = $a->aturan_poin_hadir_manual;
        unset($snapshotLama['poin_terlambat']);
        $a->update(['status_masuk' => 'terlambat', 'aturan_poin_hadir_manual' => $snapshotLama]);

        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($a);
        $this->assertSame(5, $a->fresh()->poin_keterlambatan_terhitung);
        $this->assertArrayNotHasKey('poin_terlambat', $a->fresh()->aturan_poin_hadir_manual);
        $this->assertDatabaseCount('transaksi_poin_siswa', 1);
    }

    public function test_migrasi_membekukan_riwayat_manual_lama_tanpa_mengubah_transaksi(): void
    {
        $d = $this->data();
        $jenis = JenisPelanggaranSiswa::create(['kode' => 'KARTU_LAMA', 'nama' => 'Aturan kartu lama', 'tingkat' => 'ringan', 'poin' => 20, 'aktif' => true]);
        $d['pengaturan']->update(['pelanggaran_hadir_manual_id' => $jenis->id, 'poin_terlambat' => 20]);
        $a = $this->catatManualLama($d);
        $transaksi = TransaksiPoinSiswa::all()->toJson();
        $migration = require base_path('database/migrations/2026_11_09_000002_aturan_poin_presensi_manual.php');
        $migration->down();
        $migration->up();
        $a->refresh();
        $this->assertSame(20, $a->aturan_poin_hadir_manual['poin']);
        $this->assertSame('Aturan kartu lama', $a->aturan_poin_hadir_manual['nama']);
        $this->assertNull($a->aturan_poin_hadir_manual['kategori_pembinaan_siswa_id']);
        $this->assertSame($transaksi, TransaksiPoinSiswa::all()->toJson());
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($a);
        $this->assertSame(20, $a->fresh()->poin_keterlambatan_terhitung);
        $this->assertSame('06:55:00', $a->fresh()->jam_masuk);
        $this->assertSame(5, $a->fresh()->menit_terlambat);
    }

    public function test_migrasi_mempertahankan_poin_nol_yang_sudah_diproses(): void
    {
        $d = $this->data();
        $jenis = JenisPelanggaranSiswa::create(['kode' => 'KARTU_LAMA_NOL', 'nama' => 'Kartu tanpa poin', 'tingkat' => 'ringan', 'poin' => 0, 'aktif' => true]);
        $d['pengaturan']->update(['pelanggaran_hadir_manual_id' => $jenis->id, 'poin_terlambat' => 15]);
        $a = $this->catatManualLama($d);
        $migration = require base_path('database/migrations/2026_11_09_000002_aturan_poin_presensi_manual.php');
        $migration->down();
        $migration->up();
        $this->assertSame(0, $a->fresh()->aturan_poin_hadir_manual['poin']);
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($a);
        $this->assertSame(0, $a->fresh()->poin_keterlambatan_terhitung);
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
    }

    public function test_api_menolak_alasan_tidak_valid_dan_akun_siswa_atau_orang_tua_tidak_bisa_mencatat(): void
    {
        $d = $this->data();
        $this->aturPoinManual($d, 5);
        $this->withToken($d['guru']->createToken('Tes piket')->plainTextToken)
            ->getJson(route('api.v1.piket-saya.index'))->assertOk()
            ->assertJsonCount(3, 'data.aturan_hadir_manual.alasan')
            ->assertJsonPath('data.aturan_hadir_manual.pilih_status_masuk', true)
            ->assertJsonPath('data.aturan_hadir_manual.catatan_tanpa_kartu_opsional', true)
            ->assertJsonPath('data.aturan_hadir_manual.poin', 5)
            ->assertJsonPath('data.aturan_hadir_manual.poin_terlambat', 15)
            ->assertJsonPath('data.aturan_hadir_manual.alasan.0.kode', 'tidak_membawa_kartu')
            ->assertJsonPath('data.aturan_hadir_manual.alasan.1.kode', 'kartu_hilang');
        foreach (['bebas_sanksi', 'input_manual_petugas'] as $alasan) {
            $this->patchJson(route('api.v1.piket-saya.kehadiran.update', $d['anggota']), [
                'status_kehadiran' => 'hadir', 'catatan' => 'Dikonfirmasi.', 'alasan_hadir_manual' => $alasan,
            ])->assertUnprocessable()->assertJsonValidationErrors('alasan_hadir_manual');
        }
        $this->patchJson(route('api.v1.piket-saya.kehadiran.update', $d['anggota']), [
            'status_kehadiran' => 'hadir', 'catatan' => 'Dikonfirmasi.', 'alasan_hadir_manual' => 'tidak_membawa_kartu',
        ])->assertUnprocessable()->assertJsonValidationErrors('status_masuk_manual');
        $this->patchJson(route('api.v1.piket-saya.kehadiran.update', $d['anggota']), [
            'status_kehadiran' => 'sakit', 'status_masuk_manual' => 'tepat_waktu',
        ])->assertUnprocessable()->assertJsonValidationErrors('catatan');
        foreach ([$d['akunSiswa'], $d['orangTua']] as $akun) {
            $this->withToken($akun->createToken('Tes akses')->plainTextToken)
                ->patchJson(route('api.v1.rekap-presensi-siswa.update', $d['anggota']), $this->payload())->assertForbidden();
        }
        $this->assertDatabaseCount('absensi_siswa', 0);
    }

    public function test_scan_bermasalah_tetap_hadir_tanpa_poin_dan_hanya_verifikator_boleh_menetapkan_hasil(): void
    {
        $d = $this->data();
        $tanggal = '2026-11-05';
        $d['pengaturan']->update(['aktif' => true, 'otomatis_langsung' => true, 'berlaku_mulai' => $tanggal]);
        Carbon::setTestNow($tanggal.' 14:15:03');
        $this->assertTrue(app(ProsesScanAbsensi::class)->proses($d['siswa']->nisn, now(), 'pulang')['berhasil']);
        $data = ['status_kehadiran' => 'hadir', 'alasan_hadir_manual' => 'scan_bermasalah', 'catatan' => 'Kartu dibawa, mesin gagal.'];
        $piket = route('api.v1.piket-saya.kehadiran.update', $d['anggota']);
        $formPiket = $this->actingAs($d['guru'], 'web')->get(route('piket-kehadiran-siswa.index'))->assertOk()
            ->assertSee('Catat gangguan scan masuk')->assertSee('Scan bermasalah');
        $this->app['auth']->forgetGuards();
        $this->withToken($d['guru']->createToken('Tes piket', ['mobile'])->plainTextToken)
            ->patchJson($piket, $data)->assertUnprocessable()->assertJsonValidationErrors('jam_masuk');
        $this->patchJson($piket, array_replace($data, ['catatan' => '', 'jam_masuk' => '07:15']))
            ->assertUnprocessable()->assertJsonValidationErrors('catatan');
        $this->patchJson($piket, $data + ['jam_masuk' => '07:15'])->assertOk()->assertJsonPath('data.perlu_verifikasi_scan', true);
        $this->patchJson($piket, ['status_kehadiran' => 'hadir', 'catatan' => 'Mencoba menetapkan sanksi.'])->assertForbidden();
        $anggota = $d['anggota'];
        $absensi = AbsensiSiswa::firstOrFail();
        $this->assertSame('14:15:03', $absensi->jam_pulang);
        app(PoinPresensiOtomatisService::class)->sinkronkanAnggota($anggota->id, $tanggal);
        app(\App\Services\Pembinaan\ProsesPoinKeterlambatanService::class)->sinkronkanAbsensi($absensi);
        $this->assertSame(0, $absensi->fresh()->menit_terlambat);
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
        $this->assertDatabaseCount('laporan_pembinaan_siswa', 0);
        $this->assertFalse(NotifikasiPengguna::where('kunci_unik', 'like', 'presensi-manual-%')->exists());

        $d['kelas']->update(['wali_kelas_id' => $d['guru']->pegawai_id]);
        $d['guru']->daftarPeran()->attach(Peran::where('kode', 'wali_kelas')->firstOrFail());
        $parameter = ['anggotaKelas' => $anggota, 'tanggal' => $tanggal];
        $koreksi = route('api.v1.rekap-presensi-siswa.update', $anggota);
        $hasil = ['tanggal' => $tanggal, 'status_kehadiran' => 'hadir', 'jam_masuk' => '07:15', 'catatan' => 'Petugas membenarkan gangguan.'];
        $this->app['auth']->forgetGuards();
        $this->withToken($d['guru']->createToken('Tes wali', ['mobile'])->plainTextToken)->patchJson($koreksi, $hasil + ['hasil_verifikasi_scan' => 'kartu_hilang'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($d['admin']->createToken('Tes admin', ['mobile'])->plainTextToken)
            ->getJson(route('api.v1.rekap-presensi-siswa.index', ['tanggal' => $tanggal, 'status' => 'perlu_verifikasi']))
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.presensi.status', 'hadir');
        $this->getJson(route('api.v1.rekap-presensi-siswa.show', $parameter))->assertOk()
            ->assertJsonPath('data.item.presensi.sumber_masuk', 'manual')->assertJsonPath('data.item.presensi.sumber_pulang', 'scan')
            ->assertJsonPath('data.dapat_memverifikasi_scan', true);
        $this->patchJson($koreksi, $hasil)->assertUnprocessable()->assertJsonValidationErrors('hasil_verifikasi_scan');
        $this->patchJson($koreksi, $hasil + ['hasil_verifikasi_scan' => 'scan_ditemukan'])->assertUnprocessable();

        $formVerifikasi = $this->actingAs($d['admin'], 'web')->get(route('rekap-absensi-harian.koreksi.edit', $parameter))->assertOk()->assertSee('Simpan hasil verifikasi');
        $daftar = $this->get(route('rekap-absensi-harian.index', ['tanggal' => $tanggal, 'status' => 'perlu_verifikasi']))
            ->assertOk()->assertSee('Perlu verifikasi')->assertSee('Siswa Tanpa Kartu');
        if (getenv('NUSA_CAPTURE_REKAP_SUMBER')) {
            File::ensureDirectoryExists(storage_path('framework/testing/rekap-sumber'));
            File::put(storage_path('framework/testing/rekap-sumber/piket-gangguan.html'), $formPiket->getContent());
            File::put(storage_path('framework/testing/rekap-sumber/rekap-gangguan.html'), $daftar->getContent());
            File::put(storage_path('framework/testing/rekap-sumber/verifikasi.html'), $formVerifikasi->getContent());
        }
        $this->put(route('rekap-absensi-harian.koreksi.update', $anggota), $hasil + ['hasil_verifikasi_scan' => 'gangguan_terkonfirmasi'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $absensi->refresh();
        $this->assertSame('14:15:03', $absensi->jam_pulang);
        $this->assertSame(15, $absensi->menit_terlambat);
        $this->assertSame(0, $absensi->sanksi_manual_menit);
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertDatabaseHas('riwayat_perubahan_absensi_siswa', ['sumber' => 'verifikasi_scan', 'dibuat_oleh_pengguna_id' => $d['admin']->id]);
        $this->get(route('rekap-absensi-harian.rincian', $parameter))->assertOk()->assertSee('Gangguan scan terkonfirmasi');
    }

    public function test_scan_bermasalah_bisa_dikonfirmasi_kartu_hilang_dan_poin_hanya_sekali(): void
    {
        $d = $this->data();
        $service = app(KoreksiPresensiSiswaService::class);
        $absensi = $service->koreksi($d['admin'], $d['anggota'], $this->payload() + ['alasan_hadir_manual' => 'scan_bermasalah']);
        $this->assertTrue($absensi->menungguVerifikasiScan());
        $hasil = $this->payloadManual('tepat_waktu') + ['hasil_verifikasi_scan' => 'kartu_hilang'];
        $url = route('api.v1.rekap-presensi-siswa.update', $d['anggota']);
        $this->withToken($d['admin']->createToken('Tes verifikasi', ['mobile'])->plainTextToken)
            ->patchJson($url, array_replace($hasil, ['catatan' => '']))->assertUnprocessable()->assertJsonValidationErrors('catatan');
        $this->assertTrue($absensi->fresh()->menungguVerifikasiScan());
        $this->patchJson($url, $hasil)
            ->assertOk()->assertJsonPath('data.perlu_verifikasi_scan', false)
            ->assertJsonPath('data.menit_terlambat', 0)->assertJsonPath('data.status_masuk', 'tepat_waktu');
        $this->patchJson($url, $hasil)->assertUnprocessable();
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($absensi->fresh());
        $this->assertSame('kartu_hilang', $absensi->fresh()->alasan_hadir_manual);
        $this->assertNull($absensi->fresh()->jam_masuk);
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertDatabaseCount('transaksi_poin_siswa', 1);
    }

    public function test_scan_susulan_menjadi_bukti_tanpa_mengubah_jam_sebelum_verifikasi(): void
    {
        $d = $this->data();
        $service = app(KoreksiPresensiSiswaService::class);
        $absensi = $service->koreksi($d['admin'], $d['anggota'], $this->payload() + ['alasan_hadir_manual' => 'scan_bermasalah']);
        Carbon::setTestNow('2026-11-05 06:58:23');
        $this->assertTrue(app(ProsesScanAbsensi::class)->proses($d['siswa']->nisn, now(), 'masuk')['berhasil']);
        $this->assertSame('06:55:00', $absensi->fresh()->jam_masuk);
        $this->assertTrue($absensi->fresh()->menungguVerifikasiScan());
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
        $absensi = $service->koreksi($d['admin'], $d['anggota'], $this->payload() + ['hasil_verifikasi_scan' => 'scan_ditemukan']);
        $this->assertSame('06:58:23', $absensi->jam_masuk);
        $this->assertSame('scan', $absensi->sumber);
        $this->assertFalse($absensi->menungguVerifikasiScan());
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
    }

    public function test_wakil_kesiswaan_mengoreksi_sanksi_kartu_yang_sudah_tercatat_tanpa_pembatalan_ganda(): void
    {
        $d = $this->data();
        $absensi = app(CatatKehadiranSiswaPiketService::class)->catat($d['guru'], $d['anggota'], 'hadir', 'Catatan awal.', 'tidak_membawa_kartu', statusMasukManual: 'tepat_waktu');
        $this->assertSame(15, (int) TransaksiPoinSiswa::sum('poin'));
        $waka = $this->akun('waka-verifikasi', ['peran' => 'pegawai', 'pegawai_id' => Pegawai::create([
            'nama_lengkap' => 'Wakil Uji', 'aktif' => true,
        ])->id]);
        $waka->daftarPeran()->attach(Peran::where('kode', 'wakil_pimpinan_kesiswaan')->firstOrFail());
        $service = app(KoreksiPresensiSiswaService::class);
        $service->koreksi($waka, $d['anggota'], $this->payload() + ['alasan_hadir_manual' => 'scan_bermasalah']);
        $this->assertSame(0, (int) TransaksiPoinSiswa::sum('poin'));
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($absensi->fresh());
        $hasil = $service->koreksi($waka, $d['anggota'], $this->payload() + ['hasil_verifikasi_scan' => 'gangguan_terkonfirmasi']);
        $this->assertFalse($hasil->menungguVerifikasiScan());
        $this->assertSame(0, (int) TransaksiPoinSiswa::sum('poin'));
        $this->assertDatabaseCount('transaksi_poin_siswa', 2);
    }

    private function payload(): array
    {
        return ['tanggal' => '2026-11-05', 'status_kehadiran' => 'hadir', 'jam_masuk' => '06:55:00', 'catatan' => 'Dikonfirmasi petugas sekolah.'];
    }

    private function aturPoinManual(array $d, int $poinKartu, int $poinTerlambat = 15): void
    {
        $jenis = JenisPelanggaranSiswa::create(['kode' => 'KARTU_UJI', 'nama' => 'Aturan kartu uji', 'tingkat' => 'ringan', 'poin' => $poinKartu, 'aktif' => true]);
        $d['pengaturan']->update(['pelanggaran_hadir_manual_id' => $jenis->id, 'poin_terlambat' => $poinTerlambat]);
    }

    private function payloadManual(string $status): array
    {
        return array_replace($this->payload(), ['jam_masuk' => null, 'status_masuk_manual' => $status]);
    }

    private function catatManualLama(array $d): AbsensiSiswa
    {
        $absensi = AbsensiSiswa::create([
            'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id,
            'anggota_kelas_id' => $d['anggota']->id, 'siswa_id' => $d['siswa']->id,
            'tanggal' => '2026-11-05', 'jam_masuk' => '06:55:00', 'sumber' => 'guru_piket',
            'status_kehadiran' => 'hadir', 'status_masuk' => 'terlambat', 'menit_terlambat' => 5,
            'sanksi_manual_menit' => 5, 'alasan_hadir_manual' => 'kartu_hilang',
        ]);
        app(PoinPresensiOtomatisService::class)->sinkronkanAbsensi($absensi);

        return $absensi->refresh();
    }

    private function data(): array
    {
        $admin = Pengguna::where('username', 'administrator')->firstOrFail();
        $tahun = TahunPelajaran::create(['nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2027-06-30', 'aktif' => true]);
        $kelas = Kelas::create(['tahun_pelajaran_id' => $tahun->id, 'nama' => 'IX.D', 'tingkat' => 9, 'aktif' => true]);
        $siswa = Siswa::create(['nama_lengkap' => 'Siswa Tanpa Kartu', 'nisn' => '0099887766', 'aktif' => true]);
        $anggota = AnggotaKelas::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'siswa_id' => $siswa->id, 'status_keanggotaan' => 'aktif', 'tanggal_masuk' => '2026-07-01']);
        $pengaturan = PengaturanPoinKeterlambatan::create(['tahun_pelajaran_id' => $tahun->id, 'aktif' => false, 'otomatis_langsung' => false, 'poin_terlambat' => 15, 'poin_alfa' => 25]);
        PengaturanAbsensi::create(['hari' => 'kamis', 'urutan_hari' => 4, 'jam_scan_masuk_mulai' => '06:00', 'jam_masuk' => '07:00', 'jam_scan_masuk_selesai' => '09:00', 'jam_scan_pulang_mulai' => '14:00', 'jam_pulang' => '14:10', 'jam_scan_pulang_selesai' => '16:00', 'aktif' => true]);
        $pegawai = Pegawai::create(['nama_lengkap' => 'Guru Piket Uji', 'nip' => '19801111', 'jenis_pegawai' => 'Guru', 'aktif' => true]);
        $mapel = MataPelajaran::create(['kode' => 'UJI', 'nama' => 'Uji', 'kelompok' => 'Umum', 'aktif' => true]);
        GuruMataPelajaran::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'pegawai_id' => $pegawai->id, 'mata_pelajaran_id' => $mapel->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $guru = $this->akun('guru-manual', ['pegawai_id' => $pegawai->id, 'peran' => 'pegawai']);
        $guru->daftarPeran()->attach(Peran::whereIn('kode', ['pegawai', 'guru_mapel'])->pluck('id'));
        JadwalPiketGuru::create(['tahun_pelajaran_id' => $tahun->id, 'pegawai_id' => $pegawai->id, 'hari' => 'kamis', 'aktif' => true]);
        $akunSiswa = $this->akun('siswa-manual', ['siswa_id' => $siswa->id, 'peran' => 'siswa']);
        $orangTua = $this->akun('orang-tua-manual', ['peran' => 'orang_tua']);
        $profil = OrangTuaWali::create(['pengguna_id' => $orangTua->id, 'nama_lengkap' => 'Orang Tua Uji']);
        $profil->siswa()->attach($siswa->id, ['hubungan' => 'ayah', 'utama' => true]);
        $this->akun('orang-tua-tanpa-relasi', ['peran' => 'orang_tua']);

        return compact('admin', 'tahun', 'kelas', 'siswa', 'anggota', 'pengaturan', 'guru', 'akunSiswa', 'orangTua');
    }

    private function akun(string $username, array $data): Pengguna
    {
        return Pengguna::create($data + ['nama' => $username, 'username' => $username, 'kata_sandi' => 'Uji-Presensi-2026', 'aktif' => true, 'akun_sistem' => false, 'wajib_ganti_kata_sandi' => false]);
    }
}
