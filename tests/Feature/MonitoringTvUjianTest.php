<?php

namespace Tests\Feature;

use App\Models\AktivitasKeamananUjianCbt;
use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\JadwalUjianCbt;
use App\Models\JawabanPesertaUjianCbt;
use App\Models\JenisUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Models\Kelas;
use App\Models\KelasUjianCbt;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PerangkatMonitoring;
use App\Models\PesertaUjianCbt;
use App\Models\RuangUjianCbt;
use App\Models\SesiUjianCbt;
use App\Models\Siswa;
use App\Models\SoalCbt;
use App\Models\SoalUjianCbt;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use App\Services\Monitoring\AksesMonitorTv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringTvUjianTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(8, 30));
    }

    public function test_hanya_browser_dengan_aktivasi_ujian_dapat_membaca_bukan_login_admin_saja(): void
    {
        $this->get(route('monitoring-ujian-tv.index'))->assertUnauthorized();
        $this->actingAs($this->admin())->getJson(route('monitoring-ujian-tv.data'))->assertUnauthorized();
        $this->getJson(route('monitoring-ujian-tv.peringkat'))->assertUnauthorized();
        $token = Str::random(80);
        PerangkatMonitoring::create(['nama' => 'TV lama', 'token_hash' => hash('sha256', $token)]);
        $this->withCredentials()->withCookie(AksesMonitorTv::COOKIE, $token)->getJson(route('monitoring-ujian-tv.data'))->assertForbidden();
        $this->getJson(route('monitoring-siswa.data'))->assertOk();
    }

    public function test_aktivasi_memerlukan_kegiatan_yang_sah_dan_tetap_berjalan_setelah_logout(): void
    {
        $d = $this->fondasi();
        $this->actingAs($this->admin())->post(route('perangkat-monitoring.store'), ['nama' => 'TV ujian', 'cakupan' => 'ujian', 'konfirmasi' => 1])->assertSessionHasErrors('kegiatan_ujian_cbt_id');
        $r = $this->post(route('perangkat-monitoring.store'), ['nama' => 'TV ujian', 'cakupan' => 'ujian', 'kegiatan_ujian_cbt_id' => $d['kegiatan']->id, 'konfirmasi' => 1])->assertRedirect();
        $token = $r->getCookie(AksesMonitorTv::COOKIE)->getValue();
        $this->assertTrue($r->getCookie(AksesMonitorTv::COOKIE)->isHttpOnly());
        $this->assertSame('ujian', PerangkatMonitoring::first()->cakupan);
        $this->withCredentials()->withCookie(AksesMonitorTv::COOKIE, $token);
        $this->post(route('logout'))->assertRedirect(route('login'));
        Auth::forgetGuards();
        $this->getJson(route('monitoring-ujian-tv.data'))->assertOk()->assertJsonPath('ringkasan.total', 8)->assertCookieMissing(config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
        $this->assertFalse(request()->hasSession());
        $this->getJson(route('monitoring-siswa.data'))->assertForbidden();
        $this->get(route('perangkat-monitoring.index'))->assertRedirect(route('login'));
    }

    public function test_jadwal_sesi_dan_kegiatan_lain_tidak_bisa_dibaca_termasuk_snapshot_cache(): void
    {
        $d = $this->fondasi();
        $lain = $this->fondasi();
        $this->perangkat($d);
        $this->getJson(route('monitoring-ujian-tv.data'))->assertOk()->assertJsonCount(1, 'pilihan_jadwal')->assertJsonPath('ringkasan.total', 8);
        $this->getJson(route('monitoring-ujian-tv.data', ['jadwal_id' => $lain['jadwal']->id]))->assertStatus(422);
        $this->getJson(route('monitoring-ujian-tv.data', ['sesi_id' => $lain['sesi']->id]))->assertStatus(422);
        $d['jadwal']->update(['status' => 'dibatalkan']);
        $this->getJson(route('monitoring-ujian-tv.data', ['jadwal_id' => $d['jadwal']->id]))->assertStatus(422);
    }

    public function test_ringkasan_ruang_dan_perhatian_memakai_status_ujian_bukan_presensi_sekolah(): void
    {
        $d = $this->fondasi();
        $this->perangkat($d);
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $summary = $r->json('ringkasan');
        $this->assertSame(8, $summary['total']);
        $this->assertSame(2, $summary['mengerjakan']);
        $this->assertSame(1, $summary['selesai']);
        $this->assertSame(1, $summary['belum_hadir']);
        $this->assertSame(1, $summary['hadir_belum_mulai']);
        $this->assertSame(1, $summary['tidak_hadir']);
        $this->assertSame(1, $summary['terblokir']);
        $this->assertSame(1, $summary['nonaktif']);
        $this->assertSame(3, $summary['perlu_perhatian']);
        $this->assertSame(8, array_sum(array_column(array_column($r->json('ruang'), 'ringkasan'), 'total')));
        $this->assertStringContainsString('Pengawas Uji', $r->json('ruang.0.pengawas'));
    }

    public function test_jawaban_hanya_jumlah_tersimpan_tanpa_soal_kunci_nilai_token_atau_metadata_rahasia(): void
    {
        $d = $this->fondasi();
        foreach ($d['soal'] as $i => $soal) {
            JawabanPesertaUjianCbt::create(['peserta_ujian_cbt_id' => $d['peserta'][2]->id,
                'soal_ujian_cbt_id' => $soal->id, 'soal_cbt_id' => $soal->soal_cbt_id, 'jawaban' => $i === 2 ? null : ['jawaban' => 'JAWABAN-RAHASIA'], 'skor' => 99]);
        }
        AktivitasKeamananUjianCbt::create(['peserta_ujian_cbt_id' => $d['peserta'][2]->id, 'jenis' => 'keluar_aplikasi', 'mulai_pada' => now(), 'metadata' => ['rahasia' => 'METADATA-RAHASIA'], 'catatan' => 'CATATAN-RAHASIA', 'ip' => '10.99.88.77']);
        $this->perangkat($d);
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $row = collect($r->json('peserta'))->firstWhere('id', $d['peserta'][2]->id);
        $this->assertSame(2, $row['jawaban']);
        $this->assertSame(3, $row['jumlah_soal']);
        $this->assertSame(67, $row['persen']);
        foreach (['JAWABAN-RAHASIA', 'METADATA-RAHASIA', 'CATATAN-RAHASIA', 'PERTANYAAN-RAHASIA', 'KUNCI-RAHASIA', 'TOKEN-RAHASIA', '10.99.88.77', 'kata_sandi', '"skor"', '"benar"', 'nisn'] as $secret) {
            $r->assertDontSee($secret);
        }
        $this->assertSame('Aktivitas keluar aplikasi', $r->json('aktivitas.0.label'));
        $this->assertSame($d['peserta'][2]->id, $r->json('aktivitas.0.peserta_id'));
        $this->assertSame($d['peserta'][2]->ruang_ujian_cbt_id, $r->json('aktivitas.0.ruang_id'));
        $this->assertSame('VIII.A Bilingual', $r->json('aktivitas.0.kelas'));
        $this->assertSame('Sesi pagi', $r->json('aktivitas.0.sesi'));
    }

    public function test_waktu_tambahan_dihormati_dan_monitor_tidak_menutup_ujian_kedaluwarsa(): void
    {
        $d = $this->fondasi();
        $d['peserta'][2]->update(['waktu_mulai' => now()->subHours(2)]);
        $d['peserta'][7]->update(['waktu_mulai' => now()->subHours(2), 'waktu_tambahan_sampai' => now()->addMinutes(20)]);
        $sebelum = DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson();
        $this->perangkat($d);
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $rows = collect($r->json('peserta'))->keyBy('id');
        $this->assertContains('Waktu habis, menunggu penutupan sistem', $rows[$d['peserta'][2]->id]['peringatan']);
        $this->assertNotContains('Waktu habis, menunggu penutupan sistem', $rows[$d['peserta'][7]->id]['peringatan']);
        $this->assertSame(now()->addMinutes(20)->toIso8601String(), $rows[$d['peserta'][7]->id]['batas_waktu']);
        $this->assertSame($sebelum, DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
        $this->assertNull($d['ujian']->fresh()->hasil_difinalisasi_pada);
    }

    public function test_sesi_filter_dan_peserta_tanpa_ruang_tetap_terhitung(): void
    {
        config([
            'cache.default' => 'database',
            'cache.stores.database' => ['driver' => 'database', 'table' => 'cache'],
        ]);
        $d = $this->fondasi();
        $d['peserta'][0]->update(['ruang_ujian_cbt_id' => null]);
        $this->perangkat($d);
        $url = route('monitoring-ujian-tv.data');
        $this->getJson($url)->assertOk()->assertJsonPath('sesi_id', null);
        $this->getJson($url.'?sesi_id='.$d['sesi']->id)->assertOk()->assertJsonPath('ringkasan.total', 8)
            ->assertJsonPath('sesi_id', $d['sesi']->id)
            ->assertJsonFragment(['nama' => 'Belum ditempatkan']);
        $this->travel(5)->seconds();
        $this->getJson($url)->assertOk()->assertJsonPath('sesi_id', null)->assertJsonPath('diperbarui_pada', now()->toIso8601String());

        $prefix = Cache::store('database')->getStore()->getPrefix();
        $kunci = $prefix.'monitoring-tv:v3:ujian:'.$d['kegiatan']->id.':'.$d['jadwal']->id.':';
        $this->assertSame([$kunci.'0', $kunci.$d['sesi']->id], DB::table('cache')
            ->whereLike('key', $prefix.'monitoring-tv:%')->orderBy('key')->pluck('key')->all());
    }

    public function test_pencabutan_dan_kegiatan_nonaktif_menolak_sebelum_membaca_cache(): void
    {
        $d = $this->fondasi();
        $this->perangkat($d);
        $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $d['kegiatan']->update(['status' => 'nonaktif']);
        $this->getJson(route('monitoring-ujian-tv.data'))->assertNotFound();
        PerangkatMonitoring::query()->update(['dicabut_pada' => now()]);
        $this->getJson(route('monitoring-ujian-tv.data'))->assertUnauthorized();
    }

    public function test_hari_tanpa_jadwal_kosong_dan_pemilihan_eksplisit_tidak_mencampur_jadwal(): void
    {
        $d = $this->fondasi();
        $this->perangkat($d);
        $this->travel(1)->days();
        $this->getJson(route('monitoring-ujian-tv.data'))->assertOk()->assertJsonPath('jadwal', null)->assertJsonPath('ringkasan.total', 0);
        $this->getJson(route('monitoring-ujian-tv.data', ['jadwal_id' => $d['jadwal']->id]))->assertOk()->assertJsonPath('ringkasan.total', 8);
    }

    public function test_semua_ruang_aktif_menggabungkan_dua_tingkat_dan_hanya_mengirim_peserta_ruang_yang_diminta(): void
    {
        config(['cache.default' => 'database', 'cache.stores.database' => ['driver' => 'database', 'table' => 'cache']]);
        $delapan = $this->fondasi(115, namaMapel: 'Bahasa Indonesia');
        $sembilan = $this->fondasi(129, $delapan['kegiatan'], tingkat: 9, jumlahRuang: 7, namaMapel: 'Bahasa Indonesia');
        $this->perangkat($delapan);
        $url = route('monitoring-ujian-tv.data', ['mode' => 'aktif']);
        $sebelum = DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $ringkas = $this->getJson($url)->assertOk();
        $this->assertLessThanOrEqual(20, count(DB::getQueryLog()), 'Jumlah kueri tidak bertambah per paket, ruang, atau peserta.');
        DB::disableQueryLog();
        $ringkas->assertJsonCount(2, 'jadwal_aktif')->assertJsonPath('jadwal_aktif.0.jadwal.tingkat', 8)
            ->assertJsonPath('jadwal_aktif.1.jadwal.tingkat', 9)->assertJsonCount(6, 'jadwal_aktif.0.ruang')
            ->assertJsonCount(7, 'jadwal_aktif.1.ruang')->assertJsonPath('jadwal_aktif.0.peserta', 115)
            ->assertJsonPath('jadwal_aktif.1.peserta', 129)->assertJsonPath('ringkasan.ruang', 13)
            ->assertJsonPath('ringkasan.peserta', 244)->assertJsonPath('rincian', null)->assertDontSee('Siswa Uji Monitoring');

        $ruang = $sembilan['rooms'][0];
        $rincian = $this->getJson($url.'&ruang_id='.$ruang->id)->assertOk()->assertJsonCount(1, 'rincian.ruang')
            ->assertJsonPath('rincian.jadwal.id', $sembilan['jadwal']->id)->assertJsonPath('rincian.ruang.0.id', $ruang->id)
            ->assertJsonPath('rincian.peserta.0.kelas', 'IX.A')->assertJsonPath('rincian.peserta.0.meja', 1);
        $this->assertSame([$ruang->id], collect($rincian->json('rincian.peserta'))->pluck('ruang_id')->unique()->values()->all());
        foreach (['VIII.A Bilingual', 'TOKEN-RAHASIA', 'PERTANYAAN-RAHASIA', 'KUNCI-RAHASIA', '"jawaban"', '"skor"', '"nilai"'] as $privat) {
            $rincian->assertDontSee($privat);
        }
        $this->assertSame($sebelum, DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);

        if (getenv('NUSA_CAPTURE_EXAM_TV')) {
            $folder = storage_path('framework/testing/exam-tv');
            File::ensureDirectoryExists($folder);
            File::put($folder.'/aktif.json', $ringkas->getContent());
            $fixtures = collect([$delapan['rooms'][0], $ruang])->mapWithKeys(fn ($r) => [$r->id => $this->getJson($url.'&ruang_id='.$r->id)->assertOk()->json('rincian')]);
            File::put($folder.'/aktif-rincian.json', $fixtures->toJson());
        }

        $p = $sembilan['peserta'][0];
        $p->update(['status' => 'selesai', 'waktu_selesai' => now()]);
        $this->travel(5)->seconds();
        $this->getJson($url.'&ruang_id='.$ruang->id)->assertOk()->assertJsonPath('rincian.peserta.0.status', 'selesai')
            ->assertJsonPath('ringkasan.selesai', $ringkas->json('ringkasan.selesai') + 1);
        $prefix = Cache::store('database')->getStore()->getPrefix();
        $this->assertSame([$prefix.'monitoring-tv:v3:ujian:aktif:'.$delapan['kegiatan']->id], DB::table('cache')
            ->whereLike('key', $prefix.'monitoring-tv:%')->pluck('key')->all());
    }

    public function test_semua_ruang_aktif_tidak_membaca_kegiatan_lain_jadwal_mendatang_atau_yang_sudah_berakhir(): void
    {
        $d = $this->fondasi();
        $berikutnya = $this->fondasi(8, $d['kegiatan'], tingkat: 9);
        $dibatalkan = $this->fondasi(2, $d['kegiatan'], tingkat: 7);
        $lain = $this->fondasi();
        $d['jadwal']->update(['waktu_selesai' => '08:45:00']);
        $berikutnya['jadwal']->update(['waktu_mulai' => '08:45:00', 'waktu_selesai' => '10:00:00']);
        $berikutnya['sesi']->update(['waktu_mulai' => now()->setTime(8, 45), 'waktu_selesai' => now()->setTime(10, 0)]);
        $dibatalkan['jadwal']->update(['status' => 'dibatalkan']);
        $url = route('monitoring-ujian-tv.data', ['mode' => 'aktif']);

        $this->getJson($url)->assertUnauthorized();
        $this->perangkat($lain);
        $this->getJson($url.'&ruang_id='.$lain['rooms'][0]->id)->assertOk()->assertJsonPath('rincian.jadwal.id', $lain['jadwal']->id);
        $this->perangkat($d);
        $this->getJson($url.'&ruang_id='.$lain['rooms'][0]->id)->assertOk()->assertJsonPath('rincian', null)
            ->assertJsonCount(1, 'jadwal_aktif')->assertJsonPath('jadwal_aktif.0.jadwal.id', $d['jadwal']->id);
        $this->getJson($url.'&jadwal_id='.$berikutnya['jadwal']->id)->assertUnprocessable();

        $this->travelTo(now()->setTime(8, 45));
        $this->getJson($url.'&ruang_id='.$d['rooms'][0]->id)->assertOk()->assertJsonPath('rincian', null)
            ->assertJsonCount(1, 'jadwal_aktif')->assertJsonPath('jadwal_aktif.0.jadwal.id', $berikutnya['jadwal']->id);
        $this->travelTo(now()->setTime(10, 0));
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'jadwal_aktif')->assertJsonPath('ringkasan.ruang', 0);

        $d['kegiatan']->update(['status' => 'nonaktif']);
        $this->getJson($url)->assertNotFound();
        PerangkatMonitoring::where('kegiatan_ujian_cbt_id', $d['kegiatan']->id)->update(['dicabut_pada' => now()]);
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_ruang_aktif_mengikuti_jam_sesi_dan_mengecualikan_ruang_nonaktif(): void
    {
        $d = $this->fondasi();
        $sesi = SesiUjianCbt::create(['ujian_cbt_id' => $d['ujian']->id, 'kode' => 'S02', 'nama' => 'Sesi kedua', 'status' => 'aktif',
            'waktu_mulai' => now()->setTime(8, 45), 'waktu_selesai' => now()->setTime(9, 0)]);
        $d['rooms'][0]->update(['sesi_ujian_cbt_id' => $sesi->id]);
        $d['rooms'][1]->update(['status' => 'nonaktif']);
        foreach ([$d['peserta'][0], $d['peserta'][6]] as $peserta) {
            $peserta->update(['sesi_ujian_cbt_id' => $sesi->id]);
        }
        $this->perangkat($d);
        $url = route('monitoring-ujian-tv.data', ['mode' => 'aktif', 'ruang_id' => $d['rooms'][0]->id]);
        $this->getJson($url)->assertOk()->assertJsonPath('rincian', null)->assertJsonPath('ringkasan.ruang', 4);
        $this->travelTo(now()->setTime(8, 45));
        $this->getJson($url)->assertOk()->assertJsonPath('rincian.sesi_id', $sesi->id)->assertJsonPath('ringkasan.ruang', 5)
            ->assertJsonCount(2, 'rincian.peserta');
    }

    public function test_statistik_hanya_setelah_slot_berakhir_dan_menghitung_nilai_siap_per_tingkat_dan_kelas(): void
    {
        config(['cache.default' => 'database', 'cache.stores.database' => ['driver' => 'database', 'table' => 'cache']]);
        $d = $this->fondasi(11, namaMapel: 'Bahasa Indonesia');
        $ix = $this->fondasi(20, $d['kegiatan'], tingkat: 9, namaMapel: 'Bahasa Indonesia');
        $ix['ujian']->update(['status' => 'selesai', 'hasil_difinalisasi_pada' => now()]);
        $d['ujian']->update(['kkm' => 75]);
        $d['soal'][2]->soalCbt->update(['jenis_soal' => 'uraian']);
        $kelasB = $this->pindahKelasStatistik($d, 'VIII.B', [2, 3, 4]);
        foreach ([0, 60, 75, 85, 95, 100, 100, 70, 90] as $i => $nilai) {
            $this->beriNilaiStatistik($d, $i, $nilai, $i === 7);
        }
        foreach (['IX.B', 'IX.C', 'IX.D', 'IX.E'] as $i => $nama) {
            $this->pindahKelasStatistik($ix, $nama, range(($i + 1) * 4, ($i + 2) * 4 - 1));
        }
        foreach ([55, 65, 75, 85, 95, 100, 99, 92, 60, 64, 70, 86, 56, 77, 89, 100, 78, 80, 84, 91] as $i => $nilai) {
            $this->beriNilaiStatistik($ix, $i, $nilai);
        }
        $d['peserta'][8]->update(['status_susulan' => 'menunggu_jadwal']);
        $d['peserta'][9]->update(['status' => 'sedang_mengerjakan', 'waktu_mulai' => now()->subHour(), 'waktu_tambahan_sampai' => now()->setTime(9, 20)]);
        $d['peserta'][10]->update(['status' => 'nonaktif']);
        $this->perangkat($d);
        $url = route('monitoring-ujian-tv.data', ['mode' => 'statistik']);
        $paket = route('ujian-cbt.hasil.index', $d['ujian']);

        $this->getJson($url)->assertOk()->assertJsonPath('ujian', null)->assertJsonCount(0, 'tingkat');
        $this->get($paket)->assertRedirect(route('login'));
        $this->travelTo(now()->setTime(9, 0));
        $sebelum = DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $res = $this->getJson($url)->assertOk();
        $this->assertLessThanOrEqual(23, count(DB::getQueryLog()), 'Statistik tidak boleh menjalankan kueri per siswa.');
        DB::disableQueryLog();
        $res->assertJsonCount(1, 'pilihan_ujian')->assertJsonCount(2, 'tingkat')
            ->assertJsonPath('ujian.nama', 'Bahasa Indonesia')
            ->assertJsonPath('tingkat.0.tingkat', 8)->assertJsonPath('tingkat.0.final', false)
            ->assertJsonPath('tingkat.1.tingkat', 9)->assertJsonPath('tingkat.1.final', true)
            ->assertJsonCount(5, 'tingkat.1.kelas')
            ->assertJsonPath('tingkat.0.ringkasan.peserta', 10)
            ->assertJsonPath('tingkat.0.ringkasan.nilai_siap', 7)
            ->assertJsonPath('tingkat.0.ringkasan.menunggu_koreksi', 1)
            ->assertJsonPath('tingkat.0.ringkasan.menunggu_susulan', 1)
            ->assertJsonPath('tingkat.0.ringkasan.belum_ada_nilai', 1)
            ->assertJsonPath('tingkat.0.ringkasan.rata_rata', 73.57)
            ->assertJsonPath('tingkat.0.ringkasan.tertinggi', 100)
            ->assertJsonPath('tingkat.0.ringkasan.terendah', 0)
            ->assertJsonPath('tingkat.0.ringkasan.tuntas', 5)
            ->assertJsonPath('tingkat.0.ringkasan.sebaran', ['bawah60' => 1, 'bawah75' => 1, 'bawah85' => 1, 'bawah95' => 1, 'hingga100' => 3])
            ->assertJsonPath('tingkat.0.kelas.1.id', $kelasB->id)->assertJsonPath('tingkat.0.kelas.1.ringkasan.rata_rata', 85);
        foreach (['Siswa Uji Monitoring', 'PERTANYAAN-RAHASIA', 'TOKEN-RAHASIA', 'JAWABAN-NILAI-RAHASIA', '"skor_total"', '"peserta_id"', '"nisn"'] as $privat) {
            $res->assertDontSee($privat);
        }
        $this->assertSame($sebelum, DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson());

        if (getenv('NUSA_CAPTURE_EXAM_TV')) {
            $folder = storage_path('framework/testing/exam-tv');
            File::ensureDirectoryExists($folder);
            File::put($folder.'/statistik.json', $res->getContent());
            $html = $this->actingAs($this->admin())->get($paket)->assertOk();
            File::put($folder.'/hasil-statistik.html', $html->getContent());
            $peringkat = ['ujian_nilai' => $res->json('ujian.id'), 'jadwal_id' => $ix['jadwal']->id];
            File::put($folder.'/peringkat-tingkat.json', $this->getJson(route('monitoring-ujian-tv.peringkat', $peringkat))->assertOk()->getContent());
            $peringkat['jadwal_id'] = $d['jadwal']->id;
            $peringkat['kelas_id'] = $kelasB->id;
            File::put($folder.'/peringkat-kelas.json', $this->getJson(route('monitoring-ujian-tv.peringkat', $peringkat))->assertOk()->getContent());
        }

        JawabanPesertaUjianCbt::where('peserta_ujian_cbt_id', $d['peserta'][7]->id)->whereNull('skor')->update(['skor' => .7]);
        $d['ujian']->update(['hasil_difinalisasi_pada' => now()]);
        $this->travel(5)->seconds();
        $this->getJson($url.'&ujian_nilai='.$res->json('ujian.id'))->assertOk()
            ->assertJsonPath('tingkat.0.ringkasan.nilai_siap', 8)->assertJsonPath('tingkat.0.final', true);
        $prefix = Cache::store('database')->getStore()->getPrefix();
        $this->assertSame(1, DB::table('cache')->whereLike('key', $prefix.'monitoring-tv:v3:ujian:nilai:%')->count());
    }

    public function test_statistik_memisahkan_slot_kegiatan_dan_menahan_nilai_kelompok_sangat_kecil_di_tv(): void
    {
        $d = $this->fondasi(2);
        $berikutnya = $this->fondasi(3, $d['kegiatan'], tingkat: 9);
        $lain = $this->fondasi(3, namaMapel: 'Bahasa Indonesia');
        $berikutnya['jadwal']->update(['waktu_mulai' => '09:00:00', 'waktu_selesai' => '10:00:00']);
        foreach ([0, 1] as $i) {
            $this->beriNilaiStatistik($d, $i, 100);
        }
        $this->travelTo(now()->setTime(9, 0));
        $url = route('monitoring-ujian-tv.data', ['mode' => 'statistik']);
        $this->perangkat($lain);
        $lainId = $this->getJson($url)->assertOk()->json('ujian.id');

        $this->perangkat($d);
        $res = $this->getJson($url)->assertOk()->assertJsonCount(1, 'pilihan_ujian')
            ->assertJsonPath('tingkat.0.ringkasan.nilai_siap', 2)->assertJsonPath('tingkat.0.ringkasan.tertinggi', null)
            ->assertJsonPath('tingkat.0.ringkasan.sebaran', null)->assertJsonPath('tingkat.0.kelas.0.ringkasan.rata_rata', null);
        $this->getJson($url.'&ujian_nilai='.$lainId)->assertUnprocessable();
        $this->getJson($url.'&ruang_id='.$d['rooms'][0]->id)->assertUnprocessable();
        $this->travelTo(now()->setTime(10, 0));
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'pilihan_ujian')->assertJsonPath('tingkat.0.tingkat', 9);
        $this->getJson($url.'&ujian_nilai='.$res->json('ujian.id'))->assertOk()->assertJsonPath('tingkat.0.tingkat', 8);
        $d['kegiatan']->update(['status' => 'nonaktif']);
        $this->getJson($url)->assertNotFound();
    }

    public function test_rincian_nilai_web_hanya_memuat_kelas_diampu_dan_semua_siswa_yang_seri(): void
    {
        $d = $this->fondasi(4);
        $kelasGuru = $d['peserta'][0]->kelasUjianCbt->kelas;
        $kelasLain = $this->pindahKelasStatistik($d, 'VIII.B', [2, 3]);
        $d['jadwal']->kelas()->sync([$kelasGuru->id, $kelasLain->id]);
        foreach ([100, 100, 100, 0] as $i => $nilai) {
            $this->beriNilaiStatistik($d, $i, $nilai);
        }
        $guru = Pegawai::create(['nama_lengkap' => 'Guru Statistik Uji', 'aktif' => true]);
        $akun = Pengguna::create(['pegawai_id' => $guru->id, 'nama' => $guru->nama_lengkap, 'username' => 'guru.statistik', 'kata_sandi' => 'ujian-statistik-123',
            'wajib_ganti_kata_sandi' => false, 'peran' => 'pegawai', 'aktif' => true]);
        $akun->daftarPeran()->sync([Peran::where('kode', 'guru_mapel')->value('id')]);
        GuruMataPelajaran::create(['pegawai_id' => $guru->id, 'kelas_id' => $kelasGuru->id, 'tahun_pelajaran_id' => $kelasGuru->tahun_pelajaran_id,
            'mata_pelajaran_id' => $d['ujian']->mata_pelajaran_id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $url = route('ujian-cbt.hasil.index', $d['ujian']);
        $this->actingAs($akun)->get($url)->assertOk()->assertDontSee('id="hasil-nilai-data"', false);
        $this->travelTo(now()->setTime(9, 0));
        $res = $this->get($url)->assertOk()->assertSee('id="hasil-nilai-data"', false)
            ->assertSee('data-nilai-detail="tertinggi"', false)->assertDontSee('Siswa Uji Monitoring 3')->assertDontSee('Siswa Uji Monitoring 4');
        $this->assertSame(['Siswa Uji Monitoring 1', 'Siswa Uji Monitoring 2'], array_column($res->viewData('statistikNilai')['peserta'], 'nama'));
        $this->assertSame([100.0, 100.0], array_column($res->viewData('statistikNilai')['peserta'], 'nilai'));
        $this->get($url.'?kelas_id='.$kelasLain->id)->assertForbidden();
    }

    public function test_peringkat_tv_baca_saja_mengambil_lima_teratas_dan_tiga_terbawah_dengan_urutan_asli(): void
    {
        config(['cache.default' => 'database', 'cache.stores.database' => ['driver' => 'database', 'table' => 'cache']]);
        $d = $this->fondasi(16);
        $kelasB = $this->pindahKelasStatistik($d, 'VIII.B', range(9, 15));
        $d['soal'][2]->soalCbt->update(['jenis_soal' => 'uraian']);
        foreach ([0, 60, 66, 95, 100, 94, 99, 95, 75, 80, 81, 94, 100, 100, 100] as $i => $nilai) {
            $this->beriNilaiStatistik($d, $i, $nilai, $i === 12);
        }
        $d['peserta'][13]->update(['status_susulan' => 'menunggu_jadwal']);
        $d['peserta'][14]->update(['status' => 'nonaktif']);
        $this->perangkat($d);
        $arg = ['ujian_nilai' => $this->kodeSlot($d['jadwal']), 'jadwal_id' => $d['jadwal']->id];
        $url = route('monitoring-ujian-tv.peringkat', $arg);
        $this->getJson($url)->assertUnauthorized()->assertDontSee('Siswa Uji Monitoring');
        $this->actingAs($this->admin())->getJson($url)->assertUnprocessable()->assertDontSee('Siswa Uji Monitoring');
        $this->travelTo(now()->setTime(9, 0));

        $agregat = route('monitoring-ujian-tv.data', ['mode' => 'statistik']);
        $this->getJson($agregat)->assertOk()->assertJsonPath('tingkat.0.ringkasan.nilai_siap', 12)
            ->assertDontSee('Siswa Uji Monitoring')->assertJsonMissingPath('tingkat.0.teratas');
        $cacheKey = Cache::store('database')->getStore()->getPrefix().'monitoring-tv:v3:ujian:nilai:%';
        $snapshotCache = DB::table('cache')->whereLike('key', $cacheKey)->get()->toJson();
        $pesertaSebelum = DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson();
        $jawabanSebelum = DB::table('jawaban_peserta_ujian_cbt')->orderBy('id')->get()->toJson();
        $res = $this->getJson($url)->assertOk()
            ->assertHeaderContains('Cache-Control', 'private')->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('nilai_siap', 12)->assertJsonPath('dilewati', 4)
            ->assertJsonPath('menunggu_koreksi', 1)->assertJsonPath('menunggu_susulan', 1)
            ->assertJsonCount(5, 'teratas')->assertJsonCount(3, 'terbawah')
            ->assertJsonPath('teratas.0.nama', 'Siswa Uji Monitoring 5')
            ->assertJsonPath('teratas.2.seri', true)->assertJsonPath('teratas.3.seri', true)
            ->assertJsonPath('teratas.4.seri', true)->assertJsonPath('terbawah.2.nilai', 0)
            ->assertDontSee('JAWABAN-NILAI-RAHASIA')->assertDontSee('TOKEN-RAHASIA');
        $this->assertSame([1, 2, 3, 4, 5], array_column($res->json('teratas'), 'urutan'));
        $this->assertSame([10, 11, 12], array_column($res->json('terbawah'), 'urutan'));
        $this->assertSame(['urutan', 'nama', 'kelas', 'nilai', 'seri'], array_keys($res->json('teratas.0')));
        $this->assertSame($pesertaSebelum, DB::table('peserta_ujian_cbt')->orderBy('id')->get()->toJson());
        $this->assertSame($jawabanSebelum, DB::table('jawaban_peserta_ujian_cbt')->orderBy('id')->get()->toJson());

        $urlKelas = route('monitoring-ujian-tv.peringkat', $arg + ['kelas_id' => $kelasB->id]);
        $this->getJson($urlKelas)->assertOk()->assertJsonPath('kelas', 'VIII.B')
            ->assertJsonCount(3, 'teratas')->assertJsonCount(0, 'terbawah')->assertJsonPath('dilewati', 0);
        $d['peserta'][9]->update(['status' => 'nonaktif']);
        $this->getJson($urlKelas)->assertOk()->assertJsonPath('nilai_siap', 2)
            ->assertJsonCount(0, 'teratas')->assertJsonCount(0, 'terbawah')->assertDontSee('Siswa Uji Monitoring');
        $this->assertSame($snapshotCache, DB::table('cache')->whereLike('key', $cacheKey)->get()->toJson());
        $this->getJson($agregat)->assertOk()->assertDontSee('Siswa Uji Monitoring');
    }

    public function test_peringkat_tv_memeriksa_paket_kegiatan_dan_izin_kelas_sebelum_mengembalikan_nama(): void
    {
        $d = $this->fondasi(6);
        $lain = $this->fondasi(3);
        $kelasGuru = $d['peserta'][0]->kelasUjianCbt->kelas;
        $kelasLain = $this->pindahKelasStatistik($d, 'VIII.B', [3, 4, 5]);
        $d['jadwal']->kelas()->sync([$kelasGuru->id, $kelasLain->id]);
        foreach ([70, 80, 90, 100, 95, 96] as $i => $nilai) {
            $this->beriNilaiStatistik($d, $i, $nilai);
        }
        $pegawai = Pegawai::create(['nama_lengkap' => 'Guru Peringkat Uji', 'aktif' => true]);
        $guru = Pengguna::create(['pegawai_id' => $pegawai->id, 'nama' => $pegawai->nama_lengkap, 'username' => 'guru.peringkat',
            'kata_sandi' => 'uji-peringkat-tv', 'wajib_ganti_kata_sandi' => false, 'peran' => 'pegawai', 'aktif' => true]);
        $guru->daftarPeran()->attach(Peran::whereIn('kode', ['guru_mapel', 'panitia_ujian'])->pluck('id')->all());
        GuruMataPelajaran::create(['pegawai_id' => $pegawai->id, 'kelas_id' => $kelasGuru->id, 'tahun_pelajaran_id' => $kelasGuru->tahun_pelajaran_id,
            'mata_pelajaran_id' => $d['ujian']->mata_pelajaran_id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
        $lain['kegiatan']->panitiaUjianCbt()->create(['pegawai_id' => $pegawai->id, 'jabatan' => 'anggota', 'aktif' => true]);
        $this->perangkat($d);
        $this->travelTo(now()->setTime(9, 0));
        $arg = ['ujian_nilai' => $this->kodeSlot($d['jadwal']), 'jadwal_id' => $d['jadwal']->id];
        $url = route('monitoring-ujian-tv.peringkat', $arg);
        $this->actingAs($guru)->getJson($url)->assertForbidden()->assertDontSee('Siswa Uji Monitoring');
        $this->getJson(route('monitoring-ujian-tv.peringkat', $arg + ['kelas_id' => $kelasLain->id]))->assertForbidden();
        $this->getJson(route('monitoring-ujian-tv.peringkat', $arg + ['kelas_id' => $kelasGuru->id]))
            ->assertOk()->assertJsonCount(3, 'teratas')->assertJsonPath('teratas.0.nama', 'Siswa Uji Monitoring 3')
            ->assertDontSee('Siswa Uji Monitoring 4');
        $d['kegiatan']->panitiaUjianCbt()->create(['pegawai_id' => $pegawai->id, 'jabatan' => 'anggota', 'aktif' => true]);
        $this->getJson($url)->assertOk()->assertJsonPath('nilai_siap', 6);
        $d['kegiatan']->panitiaUjianCbt()->update(['aktif' => false]);
        $this->getJson($url)->assertForbidden();

        $this->actingAs($this->admin())->getJson(route('monitoring-ujian-tv.peringkat', [
            'ujian_nilai' => $this->kodeSlot($lain['jadwal']), 'jadwal_id' => $lain['jadwal']->id,
        ]))->assertNotFound();
        $this->getJson(route('monitoring-ujian-tv.peringkat', [...$arg, 'ujian_nilai' => str_repeat('a', 64)]))->assertUnprocessable();
        PerangkatMonitoring::query()->update(['dicabut_pada' => now()]);
        $this->getJson($url)->assertUnauthorized()->assertDontSee('Siswa Uji Monitoring');
    }

    public function test_query_tetap_dan_tampilan_baca_saja_dengan_fixture_tv_sintetis(): void
    {
        $d = $this->fondasi(getenv('NUSA_CAPTURE_EXAM_TV') ? 48 : 8);
        $this->perangkat($d);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $this->assertLessThanOrEqual(22, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $html = $this->get(route('monitoring-ujian-tv.index'))->assertOk()->assertSee('monitoring-ujian-tv.js')->assertDontSee('app-sidebar')->assertDontSee('csrf-token');
        $html->assertSee('id="exam-detail-dialog"', false)->assertSee('monitoring-ujian-tv-rincian.js')
            ->assertSee('id="exam-detail-room-filter"', false)->assertSee('id="exam-detail-status"', false);
        $this->assertStringContainsString('const REFRESH_MS = 5000', File::get(public_path('js/monitoring-ujian-tv.js')));
        if (getenv('NUSA_CAPTURE_EXAM_TV')) {
            $folder = storage_path('framework/testing/exam-tv');
            File::ensureDirectoryExists($folder);
            File::put($folder.'/index.html', $html->getContent());
            File::put($folder.'/data.json', $r->getContent());
        }
    }

    public function test_hadir_sebelum_jadwal_dan_heartbeat_tepat_120_detik_tidak_diperingatkan(): void
    {
        $d = $this->fondasi();
        $d['peserta'][2]->update(['heartbeat_terakhir_pada' => now()->subSeconds(120)]);
        $this->perangkat($d);
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $p = collect($r->json('peserta'))->firstWhere('id', $d['peserta'][2]->id);
        $this->assertNotContains('Komunikasi belum diperbarui > 2 menit', $p['peringatan']);
        $this->travel(5)->seconds();
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $p = collect($r->json('peserta'))->firstWhere('id', $d['peserta'][2]->id);
        $this->assertContains('Komunikasi belum diperbarui > 2 menit', $p['peringatan']);
        $this->travelTo(now()->setTime(7, 30));
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $p = collect($r->json('peserta'))->firstWhere('id', $d['peserta'][1]->id);
        $this->assertNotContains('Hadir tetapi belum mulai', $p['peringatan']);
    }

    public function test_cakupan_keduanya_dapat_memakai_dua_layar_tanpa_memperluas_perangkat_lain(): void
    {
        $d = $this->fondasi();
        $this->perangkat($d);
        PerangkatMonitoring::query()->update(['cakupan' => 'keduanya']);
        $this->getJson(route('monitoring-siswa.data'))->assertOk();
        $this->getJson(route('monitoring-ujian-tv.data'))->assertOk();
        $this->actingAs($this->admin())->get(route('pusat-cbt.index'))->assertOk()->assertSee('Monitoring TV ujian');
    }

    public function test_aktivitas_modal_tetap_terbatas_pada_peserta_jadwal_dan_sesi_diizinkan(): void
    {
        $d = $this->fondasi();
        $lain = $this->fondasi();
        $d['peserta'][2]->update(['ruang_ujian_cbt_id' => null]);
        foreach ([[$d['peserta'][2], 'keluar_aplikasi'], [$lain['peserta'][2], 'keluar_aplikasi'], [$d['peserta'][3], 'jenis_rahasia']] as [$peserta, $jenis]) {
            AktivitasKeamananUjianCbt::create(['peserta_ujian_cbt_id' => $peserta->id, 'jenis' => $jenis, 'mulai_pada' => now(), 'catatan' => 'CATATAN PRIVAT']);
        }
        $this->perangkat($d);
        $r = $this->getJson(route('monitoring-ujian-tv.data'))->assertOk()->assertDontSee('CATATAN PRIVAT')->assertDontSee('jenis_rahasia');
        $event = collect($r->json('aktivitas'))->firstWhere('label', 'Aktivitas keluar aplikasi');
        $this->assertSame($d['peserta'][2]->id, $event['peserta_id']);
        $this->assertSame(0, $event['ruang_id']);
        $this->assertSame('Belum ditempatkan', $event['ruang']);
        $this->assertFalse(collect($r->json('aktivitas'))->contains('peserta_id', $lain['peserta'][2]->id));
        $this->assertLessThanOrEqual(20, count($r->json('aktivitas')));
        $this->assertDatabaseCount('transaksi_poin_siswa', 0);
    }

    private function admin(): Pengguna
    {
        return Pengguna::where('username', 'administrator')->firstOrFail();
    }

    private function perangkat(array $d): void
    {
        $token = Str::random(80);
        PerangkatMonitoring::create(['nama' => 'TV ujian uji', 'token_hash' => hash('sha256', $token), 'cakupan' => 'ujian', 'kegiatan_ujian_cbt_id' => $d['kegiatan']->id]);
        $this->withCredentials()->withCookie(AksesMonitorTv::COOKIE, $token);
    }

    private function kodeSlot(JadwalUjianCbt $jadwal): string
    {
        return hash('sha256', implode('|', [$jadwal->tanggal->toDateString(), $jadwal->mata_pelajaran_id, $jadwal->waktu_mulai]));
    }

    private function beriNilaiStatistik(array $d, int $index, int $nilai, bool $menungguManual = false): void
    {
        $peserta = $d['peserta'][$index];
        $peserta->update(['status' => 'selesai', 'status_kehadiran_ujian' => 'hadir', 'waktu_mulai' => now()->setTime(8, 0), 'waktu_selesai' => now()->setTime(8, 20)]);
        foreach ($d['soal'] as $i => $soal) {
            JawabanPesertaUjianCbt::create(['peserta_ujian_cbt_id' => $peserta->id, 'soal_ujian_cbt_id' => $soal->id, 'soal_cbt_id' => $soal->soal_cbt_id,
                'jawaban' => ['jawaban' => 'JAWABAN-NILAI-RAHASIA'], 'skor' => $menungguManual && $i === 2 ? null : $nilai / 100]);
        }
    }

    private function pindahKelasStatistik(array $d, string $nama, array $indeks): Kelas
    {
        $kelas = Kelas::create(['nama' => $nama, 'tahun_pelajaran_id' => $d['kegiatan']->tahun_pelajaran_id, 'tingkat' => $d['jadwal']->tingkat, 'aktif' => true]);
        $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $d['ujian']->id, 'kelas_id' => $kelas->id]);
        foreach ($indeks as $i) {
            $d['peserta'][$i]->anggotaKelas()->update(['kelas_id' => $kelas->id]);
            $d['peserta'][$i]->update(['kelas_ujian_cbt_id' => $kelasUjian->id]);
        }

        return $kelas;
    }

    private function fondasi(int $jumlah = 8, ?KegiatanUjianCbt $kegiatan = null, int $tingkat = 8, int $jumlahRuang = 6, string $namaMapel = 'Matematika'): array
    {
        $suffix = Str::random(8);
        $tahun = $kegiatan?->tahunPelajaran ?? TahunPelajaran::create(['nama' => '2026/2027 '.$suffix, 'aktif' => true]);
        $jenis = JenisUjianCbt::where('kode', 'STS')->firstOrFail();
        $kegiatan ??= KegiatanUjianCbt::create(['nama' => 'Sumatif Tengah Semester 2026/2027', 'kode' => 'TV-'.$suffix, 'tahun_pelajaran_id' => $tahun->id, 'jenis_ujian_cbt_id' => $jenis->id, 'semester' => 'ganjil', 'status' => 'aktif']);
        $mapel = MataPelajaran::firstOrCreate(['nama' => $namaMapel], ['kode' => 'MAPEL-'.$suffix, 'aktif' => true]);
        $ujian = UjianCbt::create(['kode' => 'PAKET-'.$suffix, 'nama' => 'STS '.$namaMapel, 'alur' => 'terpusat', 'tahun_pelajaran_id' => $tahun->id, 'jenis_ujian_cbt_id' => $jenis->id, 'mata_pelajaran_id' => $mapel->id,
            'semester' => 'ganjil', 'tingkat' => $tingkat, 'status' => 'berlangsung', 'tanggal_mulai' => now()->setTime(8, 0), 'tanggal_selesai' => now()->setTime(9, 0), 'durasi_menit' => 60, 'jumlah_soal' => 3, 'token' => 'TOKEN-RAHASIA']);
        $jadwal = JadwalUjianCbt::create(['kegiatan_ujian_cbt_id' => $kegiatan->id, 'ujian_cbt_id' => $ujian->id, 'mata_pelajaran_id' => $mapel->id, 'tanggal' => now()->toDateString(), 'waktu_mulai' => '08:00:00', 'waktu_selesai' => '09:00:00', 'tingkat' => $tingkat, 'status' => 'siap']);
        $sesi = SesiUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'kode' => 'S01', 'nama' => 'Sesi pagi', 'waktu_mulai' => now()->setTime(8, 0), 'waktu_selesai' => now()->setTime(9, 0), 'status' => 'aktif']);
        $kelas = Kelas::firstOrCreate(['nama' => [7 => 'VII.A', 8 => 'VIII.A Bilingual', 9 => 'IX.A'][$tingkat], 'tahun_pelajaran_id' => $tahun->id], ['tingkat' => $tingkat, 'aktif' => true]);
        $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'kelas_id' => $kelas->id]);
        $guru = Pegawai::create(['nama_lengkap' => 'Pengawas Uji Akademik, S.Pd.', 'aktif' => true]);
        $rooms = collect(range(1, $jumlahRuang))->map(fn ($i) => RuangUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'sesi_ujian_cbt_id' => $sesi->id, 'jadwal_ujian_cbt_id' => $jadwal->id, 'kode' => 'R0'.$i, 'nama' => 'Ruang '.$i, 'pengawas_utama_pegawai_id' => $guru->id, 'status' => 'berlangsung']));
        $peserta = [];
        foreach (range(0, $jumlah - 1) as $i) {
            $siswa = Siswa::create(['nama_lengkap' => 'Siswa Uji Monitoring '.($i + 1), 'aktif' => true]);
            $a = AnggotaKelas::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'siswa_id' => $siswa->id, 'status_keanggotaan' => 'aktif', 'nomor_absen' => $i + 1]);
            $status = ['aktif', 'aktif', 'sedang_mengerjakan', 'selesai', 'aktif', 'terblokir', 'nonaktif', 'sedang_mengerjakan'][$i % 8];
            $presensi = ['belum_absen', 'hadir', 'hadir', 'hadir', 'izin', 'hadir', 'belum_absen', 'hadir'][$i % 8];
            $peserta[] = PesertaUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'sesi_ujian_cbt_id' => $sesi->id, 'kelas_ujian_cbt_id' => $kelasUjian->id, 'anggota_kelas_id' => $a->id,
                'ruang_ujian_cbt_id' => $rooms[$i % $jumlahRuang]->id, 'nomor_meja' => intdiv($i, $jumlahRuang) + 1, 'nomor_peserta' => 'TV-'.$suffix.'-'.$i, 'status' => $status, 'status_kehadiran_ujian' => $presensi,
                'waktu_mulai' => in_array($status, ['sedang_mengerjakan', 'selesai', 'terblokir']) ? now()->setTime(8, 0) : null,
                'waktu_selesai' => $status === 'selesai' ? now()->setTime(8, 20) : null,
                'heartbeat_terakhir_pada' => $i % 8 === 7 ? now()->subMinutes(3) : ($status === 'sedang_mengerjakan' ? now() : null)]);
        }
        $soal = [];
        foreach (range(1, 3) as $i) {
            $s = SoalCbt::create(['kode' => 'SOAL-'.$suffix.'-'.$i, 'mata_pelajaran_id' => $mapel->id, 'tingkat' => $tingkat, 'jenis_soal' => 'pilihan_ganda', 'pertanyaan' => 'PERTANYAAN-RAHASIA', 'kunci_jawaban' => ['jawaban' => 'KUNCI-RAHASIA'], 'aktif' => true]);
            $soal[] = SoalUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'soal_cbt_id' => $s->id, 'nomor_urut' => $i, 'bobot' => 1]);
        }

        return compact('kegiatan', 'jadwal', 'ujian', 'sesi', 'peserta', 'soal', 'rooms');
    }
}
