<?php

namespace Tests\Feature;

use App\Jobs\KirimPushNotification;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\KelompokTahfidz;
use App\Models\KelulusanTahfidz;
use App\Models\NotifikasiPengguna;
use App\Models\OrangTuaWali;
use App\Models\Pegawai;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PublikasiRaporTahfidz;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Models\TargetRaporTahfidz;
use App\Models\WisudaTahfidz;
use App\Services\Notifikasi\IsiPushNotifikasiService;
use App\Services\Tahfidz\AksesTahfidz;
use App\Services\Tahfidz\CapaianTahfidzService;
use App\Support\PenulisExcelLegerTahfidz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class TahfidzTest extends TestCase
{
    use RefreshDatabase;

    public function test_koordinator_membuat_kelompok_dan_memilih_siswa_lintas_tingkat(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Pembimbing Tahfidz');
        $koordinator = $this->akunPegawai('Koordinator Uji');
        $role = Peran::where('kode', 'koordinator_tahfidz')->sole();
        $this->actingAs($this->admin())->patch(route('akun-pegawai.peran.update', $koordinator), [
            'peran_ids' => [$role->id],
        ])->assertSessionHasNoErrors();
        $this->get(route('tahfidz.index'))->assertOk()->assertSee('data-sidebar-search-text="akademik penilaian tahfidz"', false);
        $this->assertTrue($koordinator->fresh()->memilikiIzin('tahfidz.kelola'));
        $this->actingAs($koordinator)->get(route('beranda'))->assertOk()->assertSee('data-sidebar-search-text="akademik penilaian tahfidz"', false);
        $this->capture('empty', $this->get(route('tahfidz.index'))->assertOk()->assertSeeText('Belum ada kelompok'));
        $this->capture('form', $this->get(route('tahfidz.create'))->assertOk()->assertSeeText('Pembimbing Tahfidz'));

        $this->post(route('tahfidz.store'), $this->isian($tahun, $guru))->assertSessionHasNoErrors();
        $kelompok = KelompokTahfidz::sole();
        $this->assertSame($guru->pegawai_id, $kelompok->pembimbing_pegawai_id);
        $this->assertSame($tahun->id, $kelompok->tahun_pelajaran_id);
        $this->get(route('tahfidz.anggota.edit', $kelompok))->assertOk()->assertSeeText('Tingkat 7')->assertSeeText('Tingkat 8')->assertSeeText('Tingkat 9');

        $this->putAnggota($kelompok, [$siswa[0]->id, $siswa[1]->id])->assertSessionHasNoErrors()->assertRedirect(route('tahfidz.show', $kelompok));
        $kelompok->refresh();
        $this->assertSame(2, $kelompok->versi);
        $this->assertSame([$siswa[0]->id, $siswa[1]->id], $kelompok->anggotaAktif()->orderBy('siswa_id')->pluck('siswa_id')->all());
        $this->capture('detail', $this->get(route('tahfidz.show', $kelompok))->assertOk()
            ->assertSeeText('Peserta Tujuh')->assertSeeText('Peserta Delapan')->assertDontSeeText('Peserta Sembilan')->assertSeeText('Atur anggota'));

        $lain = $this->kelompok($tahun, $guru, 'Kelompok An-Nas');
        $this->putAnggota($lain, [$siswa[2]->id])->assertSessionHasNoErrors();
        $this->capture('anggota', $this->get(route('tahfidz.anggota.edit', $kelompok))->assertOk()->assertSeeText('Anggota Kelompok An-Nas'));
        $this->capture('index', $this->get(route('tahfidz.index'))->assertOk()->assertSeeText('Kelompok Al-Ikhlas')->assertSeeText('2 siswa'));
        $this->capture('surah', $this->get(route('tahfidz.surah'))->assertOk()->assertSeeText('37 surah')->assertSeeText('Al-Ikhlas'));
    }

    public function test_pembimbing_hanya_membaca_kelompok_sendiri_dan_akses_ikut_penugasan(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Pemilik');
        $guruLain = $this->akunPegawai('Guru Lain');
        $tanpaTugas = $this->akunPegawai('Guru Tanpa Tugas');
        $sendiri = $this->kelompok($tahun, $guru, 'Kelompok Sendiri');
        $lain = $this->kelompok($tahun, $guruLain, 'Kelompok Rahasia');
        $this->actingAs($this->koordinator());
        $this->putAnggota($sendiri, [$siswa[0]->id])->assertSessionHasNoErrors();
        $this->putAnggota($lain, [$siswa[1]->id])->assertSessionHasNoErrors();

        $this->actingAs($guru)->get(route('beranda'))->assertOk()->assertSee('data-sidebar-search-text="akademik penilaian tahfidz"', false);
        $this->get(route('tahfidz.index'))->assertOk()->assertSeeText('Kelompok Sendiri')->assertDontSeeText('Kelompok Rahasia')->assertDontSeeText('Tambah kelompok');
        $this->capture('pembimbing', $this->get(route('tahfidz.show', $sendiri))->assertOk()->assertSeeText('Peserta Tujuh')
            ->assertDontSeeText('Peserta Delapan')->assertDontSeeText('Atur anggota')->assertDontSeeText('Edit kelompok'));
        $this->get(route('tahfidz.show', $lain))->assertNotFound();
        $this->get(route('tahfidz.anggota.edit', $sendiri))->assertForbidden();
        $this->get(route('tahfidz.edit', $sendiri))->assertForbidden();
        $this->get(route('tahfidz.create'))->assertForbidden();
        $this->post(route('tahfidz.store'), $this->isian($tahun, $guru))->assertForbidden();
        $this->put(route('tahfidz.update', $sendiri), [])->assertForbidden();
        $this->putAnggota($sendiri->fresh(), [])->assertForbidden();
        $this->get(route('tahfidz.surah'))->assertOk();

        $this->actingAs($tanpaTugas)->get(route('beranda'))->assertOk()->assertDontSee(route('tahfidz.index'), false);
        $this->get(route('tahfidz.index'))->assertForbidden();
        $this->get(route('tahfidz.surah'))->assertForbidden();

        $this->actingAs($this->admin())->put(route('tahfidz.update', $sendiri), [
            'nama' => $sendiri->nama, 'pembimbing_pegawai_id' => $tanpaTugas->pegawai_id, 'aktif' => 1, 'versi' => $sendiri->fresh()->versi,
        ])->assertSessionHasNoErrors();
        $this->actingAs($guru)->get(route('tahfidz.show', $sendiri))->assertForbidden();
        $this->actingAs($tanpaTugas)->get(route('tahfidz.show', $sendiri))->assertOk()->assertSeeText('Peserta Tujuh');
        $this->assertDatabaseCount('anggota_tahfidz', 2);
    }

    public function test_validasi_kelompok_dan_anggota_menolak_data_di_luar_cakupan(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        [$tahunLain, $siswaLain] = $this->sekolah('2025/2026', false);
        $guru = $this->akunPegawai('Pembimbing Valid');
        $nonGuru = $this->akunPegawai('Pegawai Tata Usaha', 'TU');
        $nonaktif = $this->akunPegawai('Guru Nonaktif');
        $nonaktif->pegawai->update(['aktif' => false]);
        $kelompok = $this->kelompok($tahun, $guru);
        $this->actingAs($this->admin());
        foreach ([$nonGuru, $nonaktif] as $akun) {
            $this->post(route('tahfidz.store'), $this->isian($tahun, $akun))->assertSessionHasErrors('pembimbing_pegawai_id');
        }
        $this->post(route('tahfidz.store'), $this->isian($tahun, $guru))->assertSessionHasErrors('nama');
        $this->post(route('tahfidz.store'), $this->isian($tahunLain, $guru))->assertSessionHasNoErrors();
        $this->get(route('tahfidz.index', ['tahun' => $tahunLain->id]))->assertOk()->assertViewHas('kelompok', fn ($items) => $items->sole()->tahun_pelajaran_id === $tahunLain->id);
        $this->put(route('tahfidz.update', $kelompok), [...$this->isian($tahunLain, $guru), 'versi' => 1])->assertSessionHasErrors('tahun_pelajaran_id');

        $siswa[2]->update(['aktif' => false]);
        $this->get(route('tahfidz.anggota.edit', $kelompok))->assertOk()->assertDontSeeText('Peserta Sembilan');
        $this->putAnggota($kelompok, [$siswa[0]->id, $siswaLain[0]->id])->assertSessionHasErrors('siswa_ids');
        $this->putAnggota($kelompok, [$siswa[2]->id])->assertSessionHasErrors('siswa_ids');
        $this->putAnggota($kelompok, [$siswa[0]->id, $siswa[0]->id])->assertSessionHasErrors('siswa_ids.0');
        $this->assertDatabaseCount('anggota_tahfidz', 0);

        $this->putAnggota($kelompok, [$siswa[0]->id])->assertSessionHasNoErrors();
        $this->putAnggota($kelompok, [$siswa[1]->id])->assertSessionHasErrors('versi');
        $this->put(route('tahfidz.anggota.update', $kelompok), ['versi' => 2])->assertSessionHasErrors('daftar_lengkap');
        $this->assertSame([$siswa[0]->id], $kelompok->anggotaAktif()->pluck('siswa_id')->all());
    }

    public function test_anggota_tidak_rangkap_dan_kelompok_nonaktif_menyimpan_daftar_lama(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Kelompok');
        $a = $this->kelompok($tahun, $guru, 'Kelompok A');
        $b = $this->kelompok($tahun, $guru, 'Kelompok B');
        $siswaId = $siswa[0]->id;
        $this->actingAs($this->koordinator());
        $this->putAnggota($a, [$siswaId])->assertSessionHasNoErrors();
        $this->putAnggota($b, [$siswaId])->assertSessionHasErrors('siswa_ids');
        $this->ubahStatus($a->fresh(), false)->assertSessionHasNoErrors();
        $this->get(route('tahfidz.show', $a))->assertOk()->assertSeeText('Nonaktif')->assertSeeText('Peserta Tujuh')->assertDontSeeText('Atur anggota');
        $this->get(route('tahfidz.anggota.edit', $a))->assertForbidden();
        $this->putAnggota($a->fresh(), [])->assertSessionHasErrors('siswa_ids');
        $this->putAnggota($b, [$siswaId])->assertSessionHasNoErrors();
        $this->ubahStatus($a->fresh(), true)->assertSessionHasErrors('siswa_ids');
        $this->assertFalse($a->fresh()->aktif);

        $anggotaB = $b->anggotaAktif()->sole();
        $this->putAnggota($b->fresh(), [])->assertSessionHasNoErrors();
        $this->assertFalse($anggotaB->fresh()->aktif);
        $this->ubahStatus($a->fresh(), true)->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->aktif);
        $this->putAnggota($a->fresh(), [])->assertSessionHasNoErrors();
        $this->putAnggota($b->fresh(), [$siswaId])->assertSessionHasNoErrors();
        $this->assertTrue($anggotaB->fresh()->aktif);
        $this->assertDatabaseCount('anggota_tahfidz', 2);
    }

    public function test_admin_dapat_mendelegasikan_perpindahan_kepada_akun_wakil_humas_tanpa_izin_nilai(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $waka = $this->akunPegawai('Wakil Humas Uji');
        $wakilHumas = Peran::where('kode', 'wakil_pimpinan_humas')->sole();
        $petugas = Peran::where('kode', 'petugas_perpindahan_tahfidz')->sole();
        $waka->daftarPeran()->attach($wakilHumas);
        $asal = $this->kelompok($tahun, $this->akunPegawai('Pembimbing Asal'), 'Kelompok Asal');
        $tujuan = $this->kelompok($tahun, $this->akunPegawai('Pembimbing Tujuan'), 'Kelompok Tujuan');
        $index = route('tahfidz.perpindahan.index');
        $store = route('tahfidz.perpindahan.store');
        $aturRole = route('akun-pegawai.peran.update', $waka);
        $menu = 'data-sidebar-search-text="akademik penilaian perpindahan tahfidz"';
        $this->get($index)->assertRedirect(route('login'));
        $this->actingAs($waka)->get(route('beranda'))->assertOk()->assertDontSee($menu, false);
        $this->get($index)->assertForbidden();
        $this->post($store)->assertForbidden();

        $this->actingAs($this->admin())->patch($aturRole, ['peran_ids' => [$wakilHumas->id, $petugas->id]])->assertSessionHasNoErrors();
        $this->putAnggota($asal, [$siswa[0]->id])->assertSessionHasNoErrors();
        $this->assertSame(['tahfidz.perpindahan'], $petugas->izin()->pluck('kode')->all());
        $this->assertTrue($waka->fresh()->memilikiPeran('wakil_pimpinan_humas'));
        $this->actingAs($waka->fresh())->get($index)->assertOk()->assertSee($menu, false);
        $this->get(route('tahfidz.index'))->assertForbidden();
        $this->get(route('tahfidz.rapor.index'))->assertForbidden();
        $this->get(route('tahfidz.anggota.edit', $asal))->assertForbidden();
        $this->post(route('tahfidz.pertemuan.store', $asal))->assertForbidden();
        $this->post($store, $this->isianPerpindahan($asal->fresh(), $tujuan, $siswa[0]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('perpindahan_tahfidz', ['oleh_pengguna_id' => $waka->id, 'nama_petugas' => $waka->nama]);

        $this->actingAs($this->admin())->patch($aturRole, ['peran_ids' => [$wakilHumas->id]])->assertSessionHasNoErrors();
        $this->actingAs($waka->fresh())->get($index)->assertForbidden();
        $this->post($store)->assertForbidden();
    }

    public function test_pindah_menjaga_setoran_dan_menampilkan_capaian_pada_pembimbing_baru(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(9, 0));
        [$tahun, $siswa] = $this->sekolah();
        $guruAsal = $this->akunPegawai('Penilai Asal');
        $guruTujuan = $this->akunPegawai('Penilai Baru');
        $asal = $this->kelompok($tahun, $guruAsal, 'Kelompok Al-Ikhlas');
        $tujuan = $this->kelompok($tahun, $guruTujuan, 'Kelompok An-Nas');
        $this->actingAs($this->koordinator());
        $this->putAnggota($asal, [$siswa[0]->id])->assertSessionHasNoErrors();
        $this->putAnggota($tujuan, [$siswa[1]->id])->assertSessionHasNoErrors();
        $anggotaLama = $asal->anggotaAktif()->sole();
        $asalPertemuan = $asal->pertemuan()->create(['tanggal' => '2026-11-04']);
        $setoran = $asalPertemuan->setoran()->create([
            'anggota_tahfidz_id' => $anggotaLama->id, 'nomor_surah' => 112, 'nilai' => 90,
            'penilai_id' => $guruAsal->id, 'catatan' => 'Catatan internal pembimbing asal.',
            'token_setoran' => (string) Str::uuid(),
        ]);
        $kelasId = $siswa[0]->anggotaKelas()->sole()->kelas_id;

        $param = ['tahun' => $tahun->id, 'kelompok_asal_id' => $asal->id, 'kelompok_tujuan_id' => $tujuan->id];
        $this->capture('perpindahan', $this->get(route('tahfidz.perpindahan.index', $param))
            ->assertOk()->assertSeeText('Pindahkan siswa')->assertSeeText($guruTujuan->nama));
        $store = route('tahfidz.perpindahan.store');
        $this->post($store, $this->isianPerpindahan($asal->fresh(), $tujuan->fresh(), $siswa[0]) + ['alasan' => 'Penyesuaian pembimbing.'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('tahfidz.perpindahan.index', $param))->assertOk()->assertSeeText('Penyesuaian pembimbing.');
        $anggotaBaru = $tujuan->anggotaAktif()->where('siswa_id', $siswa[0]->id)->sole();
        $this->assertFalse($anggotaLama->fresh()->aktif);
        $this->assertSame($kelasId, $siswa[0]->anggotaKelas()->sole()->kelas_id);
        $this->assertDatabaseCount('setoran_tahfidz', 1);
        $this->assertDatabaseHas('setoran_tahfidz', [
            'id' => $setoran->id, 'anggota_tahfidz_id' => $anggotaLama->id, 'pertemuan_tahfidz_id' => $asalPertemuan->id,
            'penilai_id' => $guruAsal->id, 'nilai' => 90,
        ]);

        $this->actingAs($guruTujuan)->get(route('tahfidz.rekap.kelompok', $tujuan))
            ->assertOk()->assertViewHas('baris', fn ($baris) => $baris->firstWhere('anggota.id', $anggotaBaru->id)['sudah'] === 1);
        $this->get(route('tahfidz.anggota.riwayat', [$tujuan, $anggotaBaru]))
            ->assertOk()->assertSeeText('Asal: Kelompok Al-Ikhlas')->assertSeeText($guruAsal->nama)
            ->assertSee('>90</strong>', false)->assertDontSeeText('Catatan internal pembimbing asal.');
        $this->get(route('tahfidz.anggota.riwayat', [$asal, $anggotaLama]))->assertNotFound();
        $tujuanPertemuan = $tujuan->pertemuan()->create(['tanggal' => '2026-11-11']);
        $this->get(route('tahfidz.kolektif.index', ['kelompok' => $tujuan, 'pertemuan' => $tujuanPertemuan, 'siswa' => $anggotaBaru->id, 'surah' => [112]]))
            ->assertOk()->assertViewHas('terakhir', fn ($acuan) => $acuan->get($anggotaBaru->id)->get(112)->nilai === '90.00');
        $this->post(route('tahfidz.setoran.store', [$tujuan, $tujuanPertemuan]), [
            'anggota_tahfidz_id' => $anggotaBaru->id, 'nomor_surah' => 112, 'nilai' => 96, 'token_setoran' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->get(route('tahfidz.rekap.siswa', [$tujuan, $anggotaBaru]))
            ->assertOk()->assertViewHasAll(['sudah' => 1, 'jumlahSetoran' => 2])->assertSee('>96</strong>', false);

        $this->actingAs($guruAsal)->get(route('tahfidz.anggota.riwayat', [$asal, $anggotaLama]))
            ->assertOk()->assertSeeText('Catatan internal pembimbing asal.')->assertDontSee('>96</strong>', false);
        $this->post(route('tahfidz.setoran.store', [$asal, $asalPertemuan]), [
            'anggota_tahfidz_id' => $anggotaLama->id, 'nomor_surah' => 112, 'nilai' => 95, 'token_setoran' => (string) Str::uuid(),
        ])->assertSessionHasErrors('anggota_tahfidz_id');

        $this->actingAs($this->koordinator())->post($store, $this->isianPerpindahan($tujuan->fresh(), $asal->fresh(), $siswa[0]))
            ->assertSessionHasNoErrors();
        $this->assertTrue($anggotaLama->fresh()->aktif);
        $this->assertFalse($anggotaBaru->fresh()->aktif);
        $this->assertDatabaseCount('anggota_tahfidz', 3);
        $this->assertDatabaseCount('setoran_tahfidz', 2);
    }

    public function test_tukar_siswa_bersifat_utuh_dan_menolak_kelompok_atau_daftar_yang_tidak_valid(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        [$tahunLain] = $this->sekolah('2025/2026', false);
        $guru = $this->akunPegawai('Pembimbing Tukar');
        $asal = $this->kelompok($tahun, $guru, 'Kelompok Satu');
        $tujuan = $this->kelompok($tahun, $guru, 'Kelompok Dua');
        $lain = $this->kelompok($tahunLain, $guru, 'Kelompok Tahun Lalu');
        $this->actingAs($this->koordinator());
        $this->putAnggota($asal, [$siswa[0]->id])->assertSessionHasNoErrors();
        $this->putAnggota($tujuan, [$siswa[1]->id])->assertSessionHasNoErrors();
        $asal->refresh();
        $tujuan->refresh();
        $store = route('tahfidz.perpindahan.store');
        $data = $this->isianPerpindahan($asal, $tujuan, $siswa[0], $siswa[1]);

        $this->post($store, [...$data, 'kelompok_tujuan_id' => $asal->id])->assertSessionHasErrors('kelompok_tujuan_id');
        $this->post($store, [...$data, 'kelompok_tujuan_id' => $lain->id])->assertSessionHasErrors('kelompok_tujuan_id');
        $this->post($store, [...$data, 'siswa_penukar_id' => $siswa[2]->id])->assertSessionHasErrors('siswa_penukar_id');
        $this->assertSame($siswa[0]->id, $asal->anggotaAktif()->sole()->siswa_id);
        $this->assertSame($siswa[1]->id, $tujuan->anggotaAktif()->sole()->siswa_id);
        $this->assertDatabaseCount('perpindahan_tahfidz', 0);

        $this->ubahStatus($tujuan, false)->assertSessionHasNoErrors();
        $this->post($store, $data)->assertSessionHasErrors('kelompok_tujuan_id');
        $this->ubahStatus($tujuan->fresh(), true)->assertSessionHasNoErrors();
        $this->post($store, $data)->assertSessionHasErrors('versi');
        $this->assertDatabaseCount('perpindahan_tahfidz', 0);
        $this->assertSame($siswa[0]->id, $asal->anggotaAktif()->sole()->siswa_id);
        $this->assertSame($siswa[1]->id, $tujuan->anggotaAktif()->sole()->siswa_id);

        $data = $this->isianPerpindahan($asal->fresh(), $tujuan->fresh(), $siswa[0], $siswa[1]);
        $this->post($store, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($store, $data)->assertSessionHasErrors('versi');
        $this->assertSame($siswa[1]->id, $asal->anggotaAktif()->sole()->siswa_id);
        $this->assertSame($siswa[0]->id, $tujuan->anggotaAktif()->sole()->siswa_id);
        $this->assertDatabaseCount('perpindahan_tahfidz', 1);
        $this->assertDatabaseHas('perpindahan_tahfidz', ['siswa_id' => $siswa[0]->id, 'siswa_penukar_id' => $siswa[1]->id]);
        $param = ['tahun' => $tahun->id, 'mode' => 'tukar', 'kelompok_asal_id' => $asal->id, 'kelompok_tujuan_id' => $tujuan->id];
        $this->capture('pertukaran', $this->get(route('tahfidz.perpindahan.index', $param))
            ->assertOk()->assertSeeText('Tukar kedua siswa')->assertSeeText('1 catatan'));
    }

    public function test_master_surah_lengkap_dan_izin_tidak_memberi_akses_kepada_siswa_atau_orang_tua(): void
    {
        $this->get(route('tahfidz.index'))->assertRedirect(route('login'));
        [$tahun, $siswa] = $this->sekolah();
        $role = Peran::where('kode', 'koordinator_tahfidz')->sole();
        $this->assertEqualsCanonicalizing(['tahfidz.kelola', 'tahfidz.perpindahan'], $role->izin()->pluck('kode')->all());
        $this->assertSame(range(78, 114), DB::table('surah_tahfidz')->orderBy('nomor')->pluck('nomor')->all());
        $this->assertDatabaseHas('surah_tahfidz', ['nomor' => 112, 'nama' => 'Al-Ikhlas']);
        $pelajar = Pengguna::create(['nama' => 'Pelajar Tahfidz', 'username' => 'tahfidz.siswa', 'siswa_id' => $siswa[0]->id,
            'kata_sandi' => 'UjiTahfidz2026', 'peran' => 'siswa', 'aktif' => true]);
        $orangTua = Pengguna::create(['nama' => 'Orang Tua Tahfidz', 'username' => 'tahfidz.ortu',
            'kata_sandi' => 'UjiTahfidz2026', 'peran' => 'orang_tua', 'aktif' => true]);
        OrangTuaWali::create(['pengguna_id' => $orangTua->id, 'siswa_acuan_username_id' => $siswa[0]->id, 'nama_lengkap' => 'Orang Tua Tahfidz']);
        foreach ([$pelajar, $orangTua] as $akun) {
            $akun->daftarPeran()->attach($role);
            $this->actingAs($akun)->get(route('tahfidz.index'))->assertForbidden();
            $this->post(route('tahfidz.store'), [])->assertForbidden();
            $this->get(route('tahfidz.perpindahan.index'))->assertForbidden();
            $this->post(route('tahfidz.perpindahan.store'))->assertForbidden();
        }
        $koordinator = $this->koordinator();
        $koordinator->pegawai->update(['aktif' => false]);
        $this->assertFalse(app(AksesTahfidz::class)->lihat($koordinator->fresh()));
    }

    public function test_pembimbing_mencatat_setoran_ulang_tanpa_menimpa_riwayat(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 4)->setTime(9, 0));
        [$tahun, $siswa] = $this->sekolah();
        $tahun->update(['tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2027-06-30']);
        $guru = $this->akunPegawai('Guru Penilai');
        $kelompok = $this->kelompok($tahun, $guru);
        $this->actingAs($this->admin());
        $this->putAnggota($kelompok, [$siswa[0]->id, $siswa[1]->id])->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->where('siswa_id', $siswa[0]->id)->sole();
        $this->actingAs($guru)->get(route('tahfidz.show', $kelompok))->assertOk()->assertSeeText('Buka pertemuan');
        $urlBuka = route('tahfidz.pertemuan.store', $kelompok);
        $this->post($urlBuka, ['tanggal' => '2026-11-05'])->assertSessionHasErrors('tanggal');
        $this->post($urlBuka, ['tanggal' => '2026-06-30'])->assertSessionHasErrors('tanggal');
        $this->post($urlBuka, ['tanggal' => '2026-10-28'])->assertSessionHasNoErrors();
        $pertama = $kelompok->pertemuan()->sole();
        $this->post($urlBuka, ['tanggal' => '2026-10-28'])->assertRedirect(route('tahfidz.pertemuan.show', [$kelompok, $pertama]));
        $this->assertDatabaseCount('pertemuan_tahfidz', 1);

        $payload = ['anggota_tahfidz_id' => $anggota->id, 'nomor_surah' => 112, 'nilai' => '85,50', 'catatan' => 'Setoran pertama', 'token_setoran' => (string) Str::uuid()];
        $urlNilai = route('tahfidz.setoran.store', [$kelompok, $pertama]);
        $this->post($urlNilai, $payload)->assertSessionHasNoErrors();
        $this->post($urlNilai, $payload)->assertSessionHasNoErrors();
        $this->post($urlNilai, [...$payload, 'nilai' => 90])->assertSessionHasErrors('token_setoran');
        $this->assertDatabaseCount('setoran_tahfidz', 1);

        $this->post($urlBuka, ['tanggal' => '2026-11-04'])->assertSessionHasNoErrors();
        $kedua = $kelompok->pertemuan()->latest('tanggal')->firstOrFail();
        $urlNilai = route('tahfidz.setoran.store', [$kelompok, $kedua]);
        foreach ([90, 100, 0] as $nilai) {
            $this->post($urlNilai, [...$payload, 'nilai' => $nilai, 'catatan' => 'Setoran ulang', 'token_setoran' => (string) Str::uuid()])->assertSessionHasNoErrors();
        }
        $this->assertSame(['85.50', '90.00', '100.00', '0.00'], $anggota->setoran()->orderBy('id')->get()->pluck('nilai')->all());
        $this->assertSame(3, $kedua->setoran()->count());
        $this->assertSame($guru->id, $pertama->setoran()->sole()->penilai_id);
        $this->capture('pertemuan', $this->get(route('tahfidz.pertemuan.show', [$kelompok, $kedua]))->assertOk()
            ->assertSeeText('Catat setoran')->assertSeeText('3 setoran')->assertDontSeeText('Peserta Sembilan'));
        $this->capture('jadwal', $this->get(route('tahfidz.show', $kelompok))->assertOk()->assertSeeText('2 pertemuan'));
        $urlRiwayat = route('tahfidz.anggota.riwayat', [$kelompok, $anggota]);
        $this->capture('riwayat', $this->get($urlRiwayat)->assertOk()->assertSeeText('85,5')->assertSeeText('Setoran ulang')
            ->assertViewHas('setoran', fn ($setoran) => $setoran->first()->pertemuan_tahfidz_id === $kedua->id));

        $this->actingAs($this->admin());
        $this->putAnggota($kelompok->fresh(), [$siswa[1]->id])->assertSessionHasNoErrors();
        $this->get($urlRiwayat)->assertOk()->assertSeeText('4 setoran');
        $this->assertDatabaseCount('setoran_tahfidz', 4);
    }

    public function test_setoran_menolak_nilai_dan_cakupan_yang_tidak_sah(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Setoran A');
        $guruLain = $this->akunPegawai('Guru Setoran B');
        $a = $this->kelompok($tahun, $guru, 'Kelompok A');
        $b = $this->kelompok($tahun, $guruLain, 'Kelompok B');
        $this->actingAs($this->admin());
        $this->putAnggota($a, [$siswa[0]->id])->assertSessionHasNoErrors();
        $this->putAnggota($b, [$siswa[1]->id])->assertSessionHasNoErrors();
        $anggota = $a->anggotaAktif()->sole();
        $anggotaLain = $b->anggotaAktif()->sole();
        $sesi = $a->pertemuan()->create(['tanggal' => today()->toDateString()]);
        $sesiLain = $b->pertemuan()->create(['tanggal' => today()->toDateString()]);
        $urlNilai = route('tahfidz.setoran.store', [$a, $sesi]);
        $payload = ['anggota_tahfidz_id' => $anggota->id, 'nomor_surah' => 112, 'nilai' => 90, 'token_setoran' => (string) Str::uuid()];

        foreach ([$this->admin(), $this->koordinator()] as $akun) {
            $this->actingAs($akun)->get(route('tahfidz.pertemuan.show', [$a, $sesi]))->assertOk()->assertDontSeeText('Catat setoran');
            $this->post($urlNilai, $payload)->assertForbidden();
            $this->post(route('tahfidz.pertemuan.store', $a), ['tanggal' => today()->toDateString()])->assertForbidden();
        }
        $this->actingAs($guruLain)->get(route('tahfidz.pertemuan.show', [$a, $sesi]))->assertNotFound();
        $this->post($urlNilai, $payload)->assertNotFound();
        $this->actingAs($guru)->post(route('tahfidz.setoran.store', [$a, $sesiLain]), $payload)->assertNotFound();
        $this->get(route('tahfidz.anggota.riwayat', [$a, $anggotaLain]))->assertNotFound();
        $this->post($urlNilai, [...$payload, 'anggota_tahfidz_id' => $anggotaLain->id])->assertSessionHasErrors('anggota_tahfidz_id');
        $this->post($urlNilai, [...$payload, 'nomor_surah' => 1])->assertSessionHasErrors('nomor_surah');
        foreach (['', -1, 101, '90,123', '9e1'] as $nilai) {
            $this->post($urlNilai, [...$payload, 'nilai' => $nilai])->assertSessionHasErrors('nilai');
        }
        $siswa[0]->update(['aktif' => false]);
        $this->post($urlNilai, $payload)->assertSessionHasErrors('anggota_tahfidz_id');
        $siswa[0]->update(['aktif' => true]);
        $a->update(['aktif' => false]);
        $this->post($urlNilai, $payload)->assertForbidden();
        $this->get(route('tahfidz.pertemuan.show', [$a, $sesi]))->assertOk()->assertDontSeeText('Catat setoran');
        $a->update(['aktif' => true, 'pembimbing_pegawai_id' => $guruLain->pegawai_id]);
        $this->post($urlNilai, $payload)->assertForbidden();
        $this->assertDatabaseCount('setoran_tahfidz', 0);
    }

    public function test_rekap_menghitung_surah_unik_dan_menampilkan_nilai_terbaru_berdasarkan_tanggal(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Rekap');
        $kelompok = $this->kelompok($tahun, $guru);
        $this->actingAs($this->admin());
        $this->putAnggota($kelompok, collect($siswa)->pluck('id')->all())->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->orderBy('siswa_id')->get();
        $awal = $kelompok->pertemuan()->create(['tanggal' => '2026-10-28']);
        $akhir = $kelompok->pertemuan()->create(['tanggal' => '2026-11-04']);
        $dataSetoran = fn ($peserta, int $nomor, string $nilai) => [
            'anggota_tahfidz_id' => $peserta->id, 'nomor_surah' => $nomor, 'nilai' => $nilai,
            'penilai_id' => $guru->id, 'token_setoran' => (string) Str::uuid(),
        ];
        $akhir->setoran()->createMany([
            $dataSetoran($anggota[0], 112, '90'),
            $dataSetoran($anggota[0], 112, '92.25'),
            $dataSetoran($anggota[0], 114, '0'),
        ]);
        $awal->setoran()->create($dataSetoran($anggota[0], 112, '85.50'));
        $akhir->setoran()->createMany(array_map(fn ($nomor) => $dataSetoran($anggota[2], $nomor, '95'), range(78, 114)));

        $urlKelompok = route('tahfidz.rekap.kelompok', $kelompok);
        $urlSiswa = route('tahfidz.rekap.siswa', [$kelompok, $anggota[0]]);
        $this->actingAs($guru)->get(route('tahfidz.show', $kelompok))->assertOk()->assertSee($urlKelompok, false);
        $this->capture('rekapkelompok', $this->get($urlKelompok)->assertOk()
            ->assertViewHasAll(['target' => 37, 'jumlahSiswa' => 3, 'sudahMulai' => 2, 'lengkap' => 1])
            ->assertViewHas('baris', fn ($baris) => $baris->firstWhere('anggota.id', $anggota[0]->id)['setoran'] === 4)
            ->assertSeeText('2/37')->assertSeeText('0/37')->assertSeeText('37/37'));
        $this->get($urlKelompok.'?status=belum&cari=delapan')->assertOk()
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 1 && $baris->first()['anggota']->id === $anggota[1]->id)
            ->assertViewHas('jumlahSiswa', 3);
        $this->get($urlKelompok.'?status=lengkap')->assertOk()->assertDontSeeText('Peserta Delapan')->assertSeeText('Peserta Sembilan');

        $this->capture('rekapsiswa', $this->get($urlSiswa)->assertOk()
            ->assertViewHasAll(['target' => 37, 'sudah' => 2, 'jumlahSetoran' => 4])
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 37
                && $baris->firstWhere('surah.nomor', 112)['terbaru']->nilai === '92.25'
                && (int) $baris->firstWhere('surah.nomor', 112)['terbaru']->jumlah_setoran === 3)
            ->assertSeeText('92,25')->assertDontSeeText('85,5'));
        $this->capture('rekapsudah', $this->get($urlSiswa.'?status=sudah')->assertOk()
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 2 && $baris->firstWhere('surah.nomor', 114)['terbaru']->nilai === '0.00'));
        $this->capture('rekapbelum', $this->get($urlSiswa.'?status=belum')->assertOk()
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 35 && $baris->every(fn ($item) => $item['terbaru'] === null)));
        $this->get(route('tahfidz.rekap.siswa', [$kelompok, $anggota[1]]).'?status=sudah')->assertOk()->assertSeeText('Belum ada surah yang disetor.');
        $this->get(route('tahfidz.rekap.siswa', [$kelompok, $anggota[2]]).'?status=belum')->assertOk()->assertSeeText('Semua surah sudah disetor.');
        $this->assertDatabaseCount('setoran_tahfidz', 41);
    }

    public function test_rekap_tetap_terbatas_ke_kelompok_dan_menyimpan_akses_riwayat_anggota_lama(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Rekap A');
        $guruLain = $this->akunPegawai('Guru Rekap B');
        $a = $this->kelompok($tahun, $guru, 'Rekap A');
        $b = $this->kelompok($tahun, $guruLain, 'Rekap B');
        $urlA = route('tahfidz.rekap.kelompok', $a);
        $this->get($urlA)->assertRedirect(route('login'));
        $this->actingAs($this->admin())->get($urlA)->assertOk()->assertSeeText('Belum ada anggota pada kelompok ini.');
        $this->putAnggota($a, [$siswa[0]->id])->assertSessionHasNoErrors();
        $lama = $a->anggotaAktif()->sole();
        $a->pertemuan()->create(['tanggal' => '2026-10-28'])->setoran()->create([
            'anggota_tahfidz_id' => $lama->id, 'nomor_surah' => 112, 'nilai' => 85, 'token_setoran' => (string) Str::uuid(),
        ]);
        $this->putAnggota($a->fresh(), [])->assertSessionHasNoErrors();
        $this->putAnggota($b, [$siswa[0]->id])->assertSessionHasNoErrors();
        $baru = $b->anggotaAktif()->sole();
        $b->pertemuan()->create(['tanggal' => '2026-11-04'])->setoran()->create([
            'anggota_tahfidz_id' => $baru->id, 'nomor_surah' => 114, 'nilai' => 99, 'token_setoran' => (string) Str::uuid(),
        ]);

        $urlLama = route('tahfidz.rekap.siswa', [$a, $lama]);
        $this->actingAs($guru)->get($urlA)->assertOk()->assertViewHas('jumlahSiswa', 0);
        $this->get($urlLama)->assertOk()->assertViewHasAll(['sudah' => 1, 'jumlahSetoran' => 1])->assertSee('>85</strong>', false)->assertDontSee('>99</strong>', false);
        $this->get(route('tahfidz.rekap.siswa', [$a, $baru]))->assertNotFound();
        $this->get(route('tahfidz.rekap.kelompok', $b))->assertNotFound();
        $this->actingAs($guruLain)->get($urlLama)->assertNotFound();
        $this->get(route('tahfidz.rekap.siswa', [$b, $baru]))->assertOk()->assertSeeText('99');
        $this->actingAs($this->koordinator())->get($urlLama)->assertOk();
        $this->actingAs($this->akunPegawai('Pegawai Tanpa Tahfidz'))->get($urlA)->assertForbidden();
    }

    public function test_rapor_memakai_nilai_tertinggi_per_surah_dengan_pembagi_tetap(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $tahun->update(['tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2027-06-30']);
        $guru = $this->akunPegawai('Guru Rapor');
        $kelompok = $this->kelompok($tahun, $guru);
        $koordinator = $this->koordinator();
        $this->actingAs($koordinator);
        $this->putAnggota($kelompok, [$siswa[0]->id, $siswa[1]->id])->assertSessionHasNoErrors();
        $anggota = $kelompok->anggota()->orderBy('siswa_id')->get();
        $awal = $kelompok->pertemuan()->create(['tanggal' => '2026-10-28', 'selesai_pada' => now()]);
        $akhir = $kelompok->pertemuan()->create(['tanggal' => '2026-11-04', 'selesai_pada' => now()]);
        $lewat = $kelompok->pertemuan()->create(['tanggal' => '2026-11-05']);
        foreach ([[$awal, 112, 99], [$akhir, 112, 80], [$akhir, 113, 90], [$akhir, 114, 100], [$lewat, 111, 100], [$lewat, 112, 100]] as [$sesi, $surah, $nilai]) {
            $sesi->setoran()->create(['anggota_tahfidz_id' => $anggota[0]->id, 'nomor_surah' => $surah, 'nilai' => $nilai, 'token_setoran' => (string) Str::uuid()]);
        }
        $pengaturan = ['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 7, 'mode' => 'tetap', 'target' => 4,
            'surah' => [111, 112, 113, 114], 'tanggal_rapor' => '2026-11-04', 'batas_cukup' => 60, 'batas_baik' => 80, 'batas_sangat_baik' => 90];
        $urlSimpan = route('tahfidz.rapor.simpan');
        $urlCetak = route('tahfidz.rapor.cetak', [$kelompok, $anggota[0]]);
        $this->actingAs($guru)->get($urlCetak)->assertRedirect()->assertSessionHasErrors('rapor');
        $this->post($urlSimpan, $pengaturan)->assertForbidden();
        $this->actingAs($koordinator)->post($urlSimpan, [...$pengaturan, 'target' => 3])->assertSessionHasErrors('surah');
        $this->post($urlSimpan, [...$pengaturan, 'surah' => [1, 112, 113, 114]])->assertSessionHasErrors('surah.0');
        $this->post($urlSimpan, [...$pengaturan, 'batas_baik' => 59])->assertSessionHasErrors('batas_baik');
        $this->post($urlSimpan, $pengaturan)->assertSessionHasNoErrors();
        $this->capture('targetrapor', $this->get(route('tahfidz.rapor.pengaturan', ['tahun' => $tahun->id, 'tingkat' => 7]))->assertOk());
        $this->capture('raporcetak', $this->actingAs($guru)->get($urlCetak)->assertOk()
            ->assertViewHasAll(['jumlah' => 289.0, 'rata' => 72.25, 'sudah' => 3, 'predikat' => 'Cukup'])
            ->assertViewHas('baris', fn ($baris) => $baris->firstWhere('surah.nomor', 112)['setoran']->nilai === '99.00')
            ->assertSeeText('Belum disetor')->assertSeeText('72,25')->assertSeeText('VII.A'));

        $this->actingAs($koordinator)->post($urlSimpan, [...$pengaturan, 'mode' => 'bebas', 'target' => 2])->assertSessionHasNoErrors();
        $this->post($urlSimpan, [...$pengaturan, 'mode' => 'bebas', 'target' => 20, 'tingkat' => 8])->assertSessionHasNoErrors();
        $this->assertSame([], TargetRaporTahfidz::where('tingkat', 7)->sole()->surah);
        $this->actingAs($guru)->get($urlCetak)->assertOk()->assertViewHasAll(['jumlah' => 199.0, 'rata' => 99.5, 'sudah' => 2, 'predikat' => 'Sangat Baik'])
            ->assertViewHas('baris', fn ($baris) => $baris->pluck('surah.nomor')->all() === [112, 114]);
        $this->get(route('tahfidz.rapor.cetak', [$kelompok, $anggota[1]]))->assertOk()->assertViewHasAll(['rata' => null, 'sudah' => 0]);
        $this->actingAs($koordinator)->post($urlSimpan, [...$pengaturan, 'mode' => 'bebas', 'target' => 37])->assertSessionHasNoErrors();
        $this->capture('raporpanjang', $this->get($urlCetak)->assertOk()->assertViewHas('baris', fn ($baris) => $baris->count() === 37));
        $perkembangan = app(CapaianTahfidzService::class)->perkembanganAnak($siswa[0]->id);
        $this->assertSame('80.00', $perkembangan['baris']->firstWhere('surah.nomor', 112)['terbaru']->nilai);
        $this->assertDatabaseCount('setoran_tahfidz', 6);
    }

    public function test_sertifikat_memerlukan_37_surah_verifikasi_dan_penerbitan_pada_acara(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        [$tahunLama] = $this->sekolah('2025/2026', false);
        $guru = $this->akunPegawai('Pembimbing Wisuda');
        $guruLama = $this->akunPegawai('Pembimbing Lama');
        $koordinator = $this->koordinator();
        $kelompok = $this->kelompok($tahun, $guru);
        $lama = $this->kelompok($tahunLama, $guruLama);
        $this->actingAs($koordinator)->putAnggota($kelompok, [$siswa[0]->id])->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->sole();
        $anggotaLama = DB::table('anggota_tahfidz')->insertGetId(['kelompok_tahfidz_id' => $lama->id, 'siswa_id' => $siswa[0]->id, 'aktif' => true]);
        $sesiLama = $lama->pertemuan()->create(['tanggal' => '2026-06-01']);
        $sesi = $kelompok->pertemuan()->create(['tanggal' => '2026-11-04']);
        $buat = fn ($sesi, int $anggota, int $nomor) => $sesi->setoran()->create([
            'anggota_tahfidz_id' => $anggota, 'nomor_surah' => $nomor, 'nilai' => 0, 'token_setoran' => (string) Str::uuid(),
        ]);
        foreach (range(78, 113) as $nomor) {
            $nomor < 100 ? $buat($sesiLama, $anggotaLama, $nomor) : $buat($sesi, $anggota->id, $nomor);
        }
        $buat($sesi, $anggota->id, 113);
        $verifikasi = route('tahfidz.wisuda.verifikasi', [$kelompok, $anggota]);
        $cetakSiswa = route('tahfidz.anggota.sertifikat', [$kelompok, $anggota]);
        $this->actingAs($guru)->post($verifikasi)->assertSessionHasErrors('kelulusan');
        $this->get($cetakSiswa)->assertNotFound();
        $buat($sesi, $anggota->id, 114);
        $this->actingAs($guruLama)->post(route('tahfidz.wisuda.verifikasi', [$lama, $anggotaLama]))->assertForbidden();
        $this->actingAs($koordinator)->post($verifikasi)->assertForbidden();
        $this->actingAs($guru)->get(route('tahfidz.rekap.siswa', [$kelompok, $anggota]))->assertOk()->assertSeeText('Verifikasi kelulusan');
        $this->post($verifikasi)->assertSessionHasNoErrors();
        $this->post($verifikasi)->assertSessionHasNoErrors();
        $lulus = KelulusanTahfidz::sole();
        $this->assertSame($guru->id, $lulus->pembimbing_id);
        $this->get($cetakSiswa)->assertNotFound();
        $this->get(route('tahfidz.wisuda.index'))->assertForbidden();

        $acara = ['nama' => 'Wisuda Tahfidz NUSA', 'tanggal' => '2026-12-12', 'lokasi' => 'Padang Panjang', 'kepala_sekolah' => 'Kepala Sekolah Uji'];
        $this->actingAs($koordinator)->post(route('tahfidz.wisuda.store'), $acara)->assertSessionHasNoErrors();
        $wisuda = WisudaTahfidz::sole();
        $urlTerbit = route('tahfidz.wisuda.terbitkan', $lulus);
        $this->capture('wisuda', $this->get(route('tahfidz.wisuda.index'))->assertOk()->assertSeeText('Terbitkan sertifikat'));
        $this->post($urlTerbit, ['wisuda_tahfidz_id' => $wisuda->id])->assertSessionHasNoErrors();
        $nomor = $lulus->fresh()->nomor_sertifikat;
        $this->post($urlTerbit, ['wisuda_tahfidz_id' => $wisuda->id])->assertSessionHasNoErrors();
        $this->assertSame($nomor, $lulus->fresh()->nomor_sertifikat);
        $this->put(route('tahfidz.wisuda.update', $wisuda), [...$acara, 'kepala_sekolah' => 'Nama diganti'])->assertSessionHasErrors('acara');
        $siswa[0]->update(['nama_lengkap' => 'Nama berubah setelah terbit']);
        $this->capture('sertifikat', $this->get(route('tahfidz.wisuda.sertifikat', $lulus))->assertOk()
            ->assertSeeText($nomor)->assertSeeText('Peserta Tujuh')->assertDontSeeText('Nama berubah setelah terbit')
            ->assertSeeText('Kepala Sekolah Uji')->assertSeeText('Pembimbing Wisuda'));
        $this->actingAs($guru)->get($cetakSiswa)->assertOk()->assertSeeText($nomor);
        $this->actingAs($guruLama)->get($cetakSiswa)->assertNotFound();
        $this->assertDatabaseCount('kelulusan_tahfidz', 1);
        $this->assertDatabaseCount('setoran_tahfidz', 38);
    }

    public function test_selesaikan_pertemuan_mengirim_satu_ringkasan_per_anak_dan_membuka_hanya_setoran_yang_selesai(): void
    {
        Queue::fake();
        config(['services.firebase.push_enabled' => true]);
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Pertemuan Anak');
        $kelompok = $this->kelompok($tahun, $guru);
        $ortu = $this->akunOrangTua('wali-utama-tf', $siswa[0], $siswa[1]);
        $waliLain = $this->akunOrangTua('wali-kedua-tf', $siswa[0]);
        $bukanWali = $this->akunOrangTua('wali-kelompok-lain-tf', $siswa[2]);
        $nonaktif = $this->akunOrangTua('wali-nonaktif-tf', $siswa[0]);
        $nonaktif->update(['aktif' => false]);
        $this->actingAs($this->admin())->putAnggota($kelompok, [$siswa[0]->id, $siswa[1]->id])->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->orderBy('siswa_id')->get();
        $sesi = $kelompok->pertemuan()->create(['tanggal' => '2026-11-04']);
        $draft = $kelompok->pertemuan()->create(['tanggal' => '2026-11-05']);
        $selesai = route('tahfidz.pertemuan.selesaikan', [$kelompok, $sesi]);
        $urlSimpan = route('tahfidz.setoran.store', [$kelompok, $sesi]);
        $urlAnak = route('tahfidz-anak.index', ['siswa' => $siswa[0]->id, 'status' => 'sudah']);
        $this->get($urlAnak)->assertForbidden();
        $this->actingAs($guru)->post($selesai)->assertSessionHasErrors('pertemuan');
        foreach ([[$anggota[0]->id, 112, 85], [$anggota[0]->id, 112, 90], [$anggota[1]->id, 114, 0]] as [$id, $surah, $nilai]) {
            $payload = ['anggota_tahfidz_id' => $id, 'nomor_surah' => $surah, 'nilai' => $nilai,
                'catatan' => 'Catatan privat Tahfidz', 'token_setoran' => (string) Str::uuid()];
            $this->post($urlSimpan, $payload)->assertSessionHasNoErrors();
        }
        $draft->setoran()->create(['anggota_tahfidz_id' => $anggota[0]->id, 'nomor_surah' => 112, 'nilai' => 97, 'token_setoran' => (string) Str::uuid()]);
        $this->assertDatabaseCount('notifikasi_pengguna', 0);
        Queue::assertNothingPushed();
        $this->actingAs($ortu)->get($urlAnak)->assertOk()->assertViewHas('sudah', 0)->assertSeeText('Belum ada setoran dari pertemuan yang selesai.');
        $this->post($selesai)->assertForbidden();
        $this->get(route('tahfidz-anak.index', ['siswa' => $siswa[2]->id]))->assertNotFound();
        $this->actingAs($bukanWali)->get($urlAnak)->assertNotFound();

        $this->actingAs($guru)->post($selesai)->assertSessionHasNoErrors();
        $this->post($selesai)->assertSessionHasNoErrors();
        $this->get(route('tahfidz.pertemuan.show', [$kelompok, $sesi]))->assertOk()->assertDontSeeText('Catat setoran')->assertSeeText('Dibagikan ke siswa dan orang tua pada');
        $this->post($urlSimpan, [...$payload, 'token_setoran' => (string) Str::uuid()])->assertSessionHasErrors('pertemuan');
        $this->assertDatabaseCount('setoran_tahfidz', 4);
        $ringkasan = NotifikasiPengguna::where('kunci_unik', 'like', 'tahfidz-pertemuan:%')->get();
        $this->assertEqualsCanonicalizing([$ortu->id, $ortu->id, $waliLain->id], $ringkasan->pluck('pengguna_id')->all());
        $pertama = $ringkasan->firstWhere('tautan', '/tahfidz-anak?siswa='.$siswa[0]->id);
        $this->assertStringContainsString('menyetorkan 1 surah', $pertama->pesan);
        $this->assertStringNotContainsString($siswa[0]->nama_lengkap, app(IsiPushNotifikasiService::class)->untuk($pertama)['body']);
        Queue::assertPushed(KirimPushNotification::class, 3);

        $this->capture('anak', $this->actingAs($ortu)->get($urlAnak)->assertOk()->assertViewHas('sudah', 1)
            ->assertSeeText('Tahfidz Anak')->assertSee('>90</strong>', false)->assertDontSee('>97</strong>', false)
            ->assertDontSeeText('Catatan privat Tahfidz'));
        $this->get(route('tahfidz-anak.index', ['siswa' => $siswa[1]->id, 'status' => 'sudah']))->assertOk()
            ->assertViewHas('sudah', 1)->assertSee('>0</strong>', false);
    }

    public function test_publikasi_rapor_menyimpan_salinan_dan_membatasi_akses_orang_tua(): void
    {
        Queue::fake();
        config(['services.firebase.push_enabled' => true]);
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Rapor Orang Tua');
        $kelompok = $this->kelompok($tahun, $guru);
        $ortu = $this->akunOrangTua('wali-rapor-tf', $siswa[0]);
        $lain = $this->akunOrangTua('wali-lain-rapor-tf', $siswa[1]);
        $koordinator = $this->koordinator();
        $this->actingAs($koordinator)->putAnggota($kelompok, [$siswa[0]->id])->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->sole();
        TargetRaporTahfidz::create(['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 7, 'target' => 2, 'mode' => 'bebas', 'surah' => [], 'tanggal_rapor' => '2026-11-05']);
        $sesi = $kelompok->pertemuan()->create(['tanggal' => '2026-11-04']);
        $buat = fn (int $nilai) => $sesi->setoran()->create(['anggota_tahfidz_id' => $anggota->id, 'nomor_surah' => 112, 'nilai' => $nilai, 'token_setoran' => (string) Str::uuid()]);
        $buat(80);
        $preview = route('tahfidz.rapor.cetak', [$kelompok, $anggota]);
        $bagikan = route('tahfidz.rapor.publikasi', [$kelompok, $anggota]);
        $sidik = $this->get($preview)->assertOk()->assertSeeText('Bagikan rapor ke orang tua')->viewData('sidik');
        $this->actingAs($ortu)->get(route('tahfidz-anak.index'))->assertOk()->assertDontSeeText('Buka rapor');
        $this->get($preview)->assertForbidden();
        $this->actingAs($guru)->post($bagikan, ['bagikan' => 1, 'sidik' => $sidik])->assertForbidden();
        $this->actingAs($koordinator)->post($bagikan, ['bagikan' => 1, 'sidik' => $sidik])->assertSessionHasNoErrors();
        $this->post($bagikan, ['bagikan' => 1, 'sidik' => $sidik])->assertSessionHasNoErrors();
        $rapor = PublikasiRaporTahfidz::sole();
        $this->assertSame(1, $rapor->versi);
        $salinanLama = $rapor->salinan;
        unset($salinanLama['dasar_nilai']);
        $rapor->update(['salinan' => $salinanLama]);
        $url = route('tahfidz-anak.rapor', $rapor);
        $this->actingAs($lain)->get($url)->assertNotFound();
        $this->actingAs($ortu)->get($url)->assertOk()->assertSeeText('40,00')
            ->assertSeeText('dari nilai terbaru tiap surah.')->assertDontSeeText('Tarik publikasi');

        $buat(90);
        $buat(70);
        $this->get($url)->assertOk()->assertSeeText('40,00')->assertDontSeeText('45,00');
        $this->actingAs($koordinator)->post($bagikan, ['bagikan' => 1, 'sidik' => $sidik])->assertSessionHasErrors('rapor');
        $sidikBaru = $this->get($preview)->assertOk()->viewData('sidik');
        $this->post($bagikan, ['bagikan' => 1, 'sidik' => $sidikBaru])->assertSessionHasNoErrors();
        $this->assertSame(2, $rapor->fresh()->versi);
        $this->capture('raporanak', $this->actingAs($ortu)->get($url)->assertOk()->assertSeeText('45,00')
            ->assertSeeText('mengambil nilai terbaik tiap surah'));
        $this->actingAs($koordinator)->post($bagikan, ['bagikan' => 0])->assertSessionHasNoErrors();
        $this->actingAs($ortu)->get($url)->assertNotFound();
        $this->assertSame([$ortu->id, $ortu->id], NotifikasiPengguna::where('kunci_unik', 'like', 'tahfidz-rapor:%')->pluck('pengguna_id')->all());
        Queue::assertPushed(KirimPushNotification::class, 2);
    }

    public function test_sertifikat_terbit_belum_terlihat_sampai_dibagikan_dan_dapat_ditarik(): void
    {
        Queue::fake();
        config(['services.firebase.push_enabled' => true]);
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Guru Sertifikat Orang Tua');
        $kelompok = $this->kelompok($tahun, $guru);
        $ortu = $this->akunOrangTua('wali-sertifikat-tf', $siswa[0]);
        $lain = $this->akunOrangTua('wali-lain-sertifikat-tf', $siswa[1]);
        $koordinator = $this->koordinator();
        $this->actingAs($koordinator)->putAnggota($kelompok, [$siswa[0]->id])->assertSessionHasNoErrors();
        $lulus = KelulusanTahfidz::create(['siswa_id' => $siswa[0]->id, 'anggota_tahfidz_id' => $kelompok->anggotaAktif()->sole()->id,
            'pembimbing_id' => $guru->id, 'nama_pembimbing' => $guru->nama, 'diverifikasi_pada' => now()]);
        $bagikan = route('tahfidz.wisuda.publikasi', $lulus);
        $cetak = route('tahfidz-anak.sertifikat', $lulus);
        $this->post($bagikan, ['bagikan' => 1])->assertSessionHasErrors('sertifikat');
        $acara = WisudaTahfidz::create(['nama' => 'Wisuda Tahfidz Uji', 'tanggal' => '2026-12-12', 'lokasi' => 'Padang Panjang', 'kepala_sekolah' => 'Kepala Sekolah Uji']);
        $lulus->update(['wisuda_tahfidz_id' => $acara->id, 'nomor_sertifikat' => 'THF/2026/00001', 'nama_penerima' => $siswa[0]->nama_lengkap,
            'penerbit_id' => $koordinator->id, 'diterbitkan_pada' => now()]);
        $this->actingAs($ortu)->get($cetak)->assertNotFound();
        $this->get(route('tahfidz-anak.index'))->assertOk()->assertDontSeeText('Buka sertifikat');
        $this->actingAs($guru)->post($bagikan, ['bagikan' => 1])->assertForbidden();
        $this->actingAs($koordinator)->post($bagikan, ['bagikan' => 1])->assertSessionHasNoErrors();
        $this->post($bagikan, ['bagikan' => 1])->assertSessionHasNoErrors();
        $this->actingAs($lain)->get($cetak)->assertNotFound();
        $this->capture('anakdokumen', $this->actingAs($ortu)->get(route('tahfidz-anak.index'))->assertOk()->assertSeeText('Buka sertifikat'));
        $this->get($cetak)->assertOk()->assertSeeText('THF/2026/00001');
        $this->actingAs($koordinator)->post($bagikan, ['bagikan' => 0])->assertSessionHasNoErrors();
        $this->actingAs($ortu)->get($cetak)->assertNotFound();
        $this->assertSame([$ortu->id], NotifikasiPengguna::where('kunci_unik', 'like', 'tahfidz-sertifikat:%')->pluck('pengguna_id')->all());
        Queue::assertPushed(KirimPushNotification::class, 1);
    }

    public function test_cetak_rapor_kelompok_memakai_target_per_tingkat_dan_mencetak_seluruh_anggota(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $siswa[1]->anggotaKelas()->sole()->kelas->update(['tingkat' => 7, 'nama' => 'VII.B']);
        $guru = $this->akunPegawai('Pembimbing Cetak');
        $guruLain = $this->akunPegawai('Pembimbing Kelompok Lain');
        $kelompok = $this->kelompok($tahun, $guru, 'Kelompok Cetak Bersama');
        $lain = $this->kelompok($tahun, $guruLain, 'Kelompok Cetak Rahasia');
        $this->actingAs($this->admin())->putAnggota($kelompok, collect($siswa)->pluck('id')->all())->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->orderBy('siswa_id')->get();
        $target = ['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 7, 'target' => 10, 'mode' => 'bebas', 'surah' => [], 'tanggal_rapor' => '2026-11-04'];
        TargetRaporTahfidz::create($target);
        $sesi = $kelompok->pertemuan()->create(['tanggal' => '2026-11-04']);
        foreach ([[$anggota[0], 80], [$anggota[1], 50], [$anggota[0], 60]] as [$item, $nilai]) {
            $sesi->setoran()->create(['anggota_tahfidz_id' => $item->id, 'nomor_surah' => 112, 'nilai' => $nilai, 'token_setoran' => (string) Str::uuid()]);
        }
        $index = route('tahfidz.rapor.index', ['kelompok' => $kelompok->id]);
        $cetak = route('tahfidz.rapor.kelompok.cetak', $kelompok);
        $this->capture('raporkelompokblokir', $this->actingAs($guru)->get($index)->assertOk()->assertViewHas('siap', 2)
            ->assertSeeText('Koordinator belum mengatur target rapor untuk tingkat 9.')->assertDontSeeText('Kelompok Cetak Rahasia'));
        $this->get($cetak)->assertRedirect($index)->assertSessionHasErrors('rapor');
        TargetRaporTahfidz::create([...$target, 'tingkat' => 9, 'target' => 37, 'tanggal_rapor' => '2026-11-05']);
        $this->capture('raporkelompok', $this->get($index)->assertOk()->assertViewHas('siap', 3)->assertSee($cetak, false)
            ->assertSee('data-sidebar-search-text="akademik penilaian rapor tahfidz"', false));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $cetakResponse = $this->get($cetak)->assertOk();
        $kueriSetoran = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'setoran_terurut'))->count();
        DB::disableQueryLog();
        $this->assertSame(2, $kueriSetoran, 'Setoran harus dibaca satu kali per pengaturan tingkat, bukan per siswa.');
        $this->capture('raporkelompokcetak', $cetakResponse->assertSeeText('3 rapor')->assertSeeText('Belum disetor')->assertDontSeeText('Bagikan rapor ke orang tua'));
        $dokumen = $cetakResponse->viewData('dokumenList')->keyBy('nama');
        $this->assertSame('8,00', $dokumen['Peserta Tujuh']['rata']);
        $this->assertSame('5,00', $dokumen['Peserta Delapan']['rata']);
        $this->assertNull($dokumen['Peserta Sembilan']['rata']);
        $this->assertCount(37, $dokumen['Peserta Sembilan']['baris']);
        $this->assertSame('2026-11-05', $dokumen['Peserta Sembilan']['tanggal']);
        $this->assertSame($dokumen['Peserta Tujuh'], $this->get(route('tahfidz.rapor.cetak', [$kelompok, $anggota[0]]))->assertOk()->viewData('dokumen'));

        $this->actingAs($guruLain)->get($index)->assertNotFound();
        $this->get($cetak)->assertNotFound();
        $this->get(route('tahfidz.rapor.kelompok.cetak', $lain))->assertRedirect()->assertSessionHasErrors('rapor');
        $this->actingAs($this->akunOrangTua('wali-cetak-kelompok', $siswa[0]))->get($cetak)->assertForbidden();
        $this->actingAs($this->akunPegawai('Pegawai Tanpa Akses Rapor'))->get(route('tahfidz.rapor.index'))->assertForbidden();
        $this->actingAs($this->koordinator())->get($cetak)->assertOk();
        $this->assertDatabaseCount('publikasi_rapor_tahfidz', 0);
        $this->assertDatabaseCount('notifikasi_pengguna', 0);
        $this->assertDatabaseCount('setoran_tahfidz', 3);
    }

    public function test_leger_dan_excel_memakai_nilai_tertinggi_sesuai_target_dan_tanggal_rapor(): void
    {
        [$tahun, [$tujuh, $delapan, $sembilan]] = $this->sekolah();
        $guru = $this->akunPegawai('Pembimbing Leger');
        $kelompok = $this->kelompok($tahun, $guru, 'Kelompok Leger & Lintas Tingkat');
        $belum = Siswa::create(['nama_lengkap' => 'Peserta Belum Setor', 'aktif' => true]);
        $belum->anggotaKelas()->create([
            'tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $tujuh->anggotaKelas()->sole()->kelas_id,
            'status_keanggotaan' => 'aktif', 'nomor_absen' => 2,
        ]);
        $this->actingAs($this->admin())->putAnggota($kelompok, [$tujuh->id, $delapan->id, $sembilan->id, $belum->id])->assertSessionHasNoErrors();
        $anggota = $kelompok->anggotaAktif()->get()->keyBy('siswa_id');
        TargetRaporTahfidz::create(['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 7,
            'target' => 3, 'mode' => 'tetap', 'surah' => [112, 113, 114], 'tanggal_rapor' => '2026-11-04']);
        TargetRaporTahfidz::create(['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 8,
            'target' => 2, 'mode' => 'bebas', 'surah' => [], 'tanggal_rapor' => '2026-11-05']);

        foreach ([
            '2026-11-03' => [[$tujuh, 112, 90.25], [$tujuh, 113, 0], [$tujuh, 78, 99.5],
                [$delapan, 78, 90.5], [$delapan, 79, 81], [$delapan, 112, 75], [$sembilan, 114, 77.5]],
            '2026-11-04' => [[$tujuh, 112, 75]],
            '2026-11-05' => [[$tujuh, 112, 100], [$delapan, 79, 98]],
            '2026-11-06' => [[$delapan, 79, 100]],
        ] as $tanggal => $nilai) {
            $sesi = $kelompok->pertemuan()->create(['tanggal' => $tanggal]);
            foreach ($nilai as [$siswa, $nomor, $angka]) {
                $sesi->setoran()->create(['anggota_tahfidz_id' => $anggota[$siswa->id]->id,
                    'nomor_surah' => $nomor, 'nilai' => $angka, 'token_setoran' => (string) Str::uuid()]);
            }
        }

        $index = route('tahfidz.rapor.leger', ['kelompok' => $kelompok->id]);
        $ekspor = route('tahfidz.rapor.leger.excel', $kelompok);
        $halaman = $this->actingAs($guru)->get($index)->assertOk()
            ->assertSeeText('Leger Nilai Tahfidz')->assertSee($ekspor, false)
            ->assertSeeText('Peserta Belum Setor')->assertSeeText('Target belum diatur');
        $this->capture('leger', $halaman);
        $this->assertCount(37, $halaman->viewData('surah'));
        $baris = $halaman->viewData('baris')->keyBy('anggota.siswa_id');
        $this->assertCount(4, $baris);
        $this->assertSame('90.25', $baris[$tujuh->id]['setoran_terbaik'][112]->nilai);
        $this->assertSame('0.00', $baris[$tujuh->id]['setoran_terbaik'][113]->nilai);
        $this->assertFalse($baris[$tujuh->id]['setoran_terbaik']->has(114));
        $this->assertSame([112, 113, 114], $baris[$tujuh->id]['surah_rapor']->keys()->all());
        $this->assertSame(30.08, $baris[$tujuh->id]['nilai_akhir']);
        $this->assertSame('98.00', $baris[$delapan->id]['setoran_terbaik'][79]->nilai);
        $this->assertSame([78, 79], $baris[$delapan->id]['surah_rapor']->keys()->all());
        $this->assertSame(94.25, $baris[$delapan->id]['nilai_akhir']);
        $this->assertSame('Sangat Baik', $baris[$delapan->id]['predikat']);
        $this->assertSame('77.50', $baris[$sembilan->id]['setoran_terbaik'][114]->nilai);
        $this->assertNull($baris[$sembilan->id]['nilai_akhir']);
        $this->assertNull($baris[$belum->id]['nilai_akhir']);
        foreach ([$tujuh, $delapan, $belum] as $siswa) {
            $rapor = $this->get(route('tahfidz.rapor.cetak', [$kelompok, $anggota[$siswa->id]]))->assertOk();
            $this->assertSame($rapor->viewData('rata'), $baris[$siswa->id]['nilai_akhir']);
        }

        $response = $this->get($ekspor)->assertOk()->assertHeader('Content-Type', PenulisExcelLegerTahfidz::MIME)
            ->assertDownload('leger-tahfidz-kelompok-leger-lintas-tingkat-20262027.xlsx');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        try {
            $xml = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertNotFalse($xml);
            $xml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sel = fn (string $ref) => $xml->xpath('//x:c[@r="'.$ref.'"]')[0];

            $this->assertCount(45, $xml->xpath('//x:row[@r="5"]/x:c'));
            $pane = $xml->xpath('//x:pane')[0];
            $this->assertSame('2', (string) $pane['xSplit']);
            $this->assertSame('C6', (string) $pane['topLeftCell']);
            $this->assertSame('A5:AS9', (string) $xml->xpath('//x:autoFilter')[0]['ref']);
            $this->assertSame('Peserta Tujuh', (string) $sel('B9')->is->t);
            $this->assertSame('30.08', (string) $sel('E9')->v);
            $this->assertSame('94.25', (string) $sel('E7')->v);
            $this->assertSame('90.25', (string) $sel('AQ9')->v);
            $this->assertSame('0', (string) $sel('AR9')->v);
            $this->assertSame('', (string) $sel('AR9')['t']);
            $this->assertCount(0, $sel('AS9')->v);
            $this->assertSame((string) $sel('AR9')['s'], (string) $sel('AS9')['s']);
            $this->assertNotSame((string) $sel('I9')['s'], (string) $sel('AQ9')['s']);
            $this->assertCount(0, $sel('E6')->v);
            $this->assertCount(0, $sel('E8')->v);
            $this->assertSame([], $xml->xpath('//x:f'));
            if (getenv('NUSA_CAPTURE_TAHFIDZ')) {
                File::copy($path, storage_path('framework/testing/tahfidz/leger.xlsx'));
            }
        } finally {
            $zip->close();
            File::delete($path);
        }
    }

    public function test_akses_leger_dan_excel_mengikuti_cakupan_rapor_tahfidz(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Pembimbing Leger Sendiri');
        $guruLain = $this->akunPegawai('Pembimbing Leger Lain');
        $kelompok = $this->kelompok($tahun, $guru);
        $lain = $this->kelompok($tahun, $guruLain, 'Kelompok Leger Tidak Boleh Dibaca');
        $index = fn (KelompokTahfidz $item) => route('tahfidz.rapor.leger', ['kelompok' => $item->id]);
        $ekspor = fn (KelompokTahfidz $item) => route('tahfidz.rapor.leger.excel', $item);

        $this->actingAs($guru)->get($index($kelompok))->assertOk()->assertSeeText('Belum ada anggota pada kelompok ini.')
            ->assertDontSeeText($lain->nama);
        $this->get($index($lain))->assertNotFound();
        $this->get($ekspor($lain))->assertNotFound();
        $kelompok->update(['aktif' => false]);
        $this->get($index($kelompok))->assertNotFound();
        $this->get($ekspor($kelompok))->assertNotFound();

        $this->actingAs($this->akunOrangTua('wali-leger', $siswa[0]))->get($index($lain))->assertForbidden();
        $this->get($ekspor($lain))->assertForbidden();
        $this->actingAs($this->koordinator())->get($index($kelompok))->assertOk()->assertSeeText($lain->nama);
    }

    public function test_leger_tingkat_menggabungkan_kelompok_dan_memberi_peringkat_berdasarkan_nilai_akhir(): void
    {
        [$tahun, [$alya, $delapan, $sembilan]] = $this->sekolah();
        $alya->update(['nama_lengkap' => 'Alya Tujuh']);
        $kelasId = $alya->anggotaKelas()->sole()->kelas_id;
        $siswaTujuh = function (string $nama, int $absen) use ($tahun, $kelasId): Siswa {
            $siswa = Siswa::create(['nama_lengkap' => $nama, 'aktif' => true]);
            $siswa->anggotaKelas()->create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelasId,
                'status_keanggotaan' => 'aktif', 'nomor_absen' => $absen]);

            return $siswa;
        };
        $bima = $siswaTujuh('Bima Tujuh', 2);
        $citra = $siswaTujuh('Citra Tujuh', 3);
        $dian = $siswaTujuh('Dian Tujuh', 4);
        $belum = $siswaTujuh('Ella Tujuh', 5);
        $farah = $siswaTujuh('Farah Tujuh', 6);
        $guru = $this->akunPegawai('Pembimbing Timur');
        $arsip = $this->kelompok($tahun, $guru, 'Kelompok Arsip');
        $timur = $this->kelompok($tahun, $guru, 'Kelompok Timur');
        $barat = $this->kelompok($tahun, $this->akunPegawai('Pembimbing Barat'), 'Kelompok Barat');
        [$tahunLama, [$siswaLama]] = $this->sekolah('2025/2026', false);
        $siswaLama->update(['nama_lengkap' => 'Peserta Tahun Lalu']);
        $kelompokLama = $this->kelompok($tahunLama, $guru, 'Kelompok Tahun Lalu');

        $this->actingAs($this->admin())->putAnggota($arsip, [$alya->id, $farah->id])->assertSessionHasNoErrors();
        $arsip->update(['aktif' => false]);
        $this->putAnggota($timur, [$alya->id, $dian->id, $delapan->id])->assertSessionHasNoErrors();
        $this->putAnggota($barat, [$bima->id, $citra->id, $belum->id, $sembilan->id])->assertSessionHasNoErrors();
        $this->putAnggota($kelompokLama, [$siswaLama->id])->assertSessionHasNoErrors();
        TargetRaporTahfidz::create(['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 7,
            'target' => 2, 'mode' => 'bebas', 'surah' => [], 'tanggal_rapor' => '2026-11-04']);
        TargetRaporTahfidz::create(['tahun_pelajaran_id' => $tahun->id, 'tingkat' => 8,
            'target' => 1, 'mode' => 'tetap', 'surah' => [112], 'tanggal_rapor' => '2026-11-04']);

        foreach ([
            [$arsip, '2026-11-02', [[$alya, 112, 97]]],
            [$timur, '2026-11-03', [[$alya, 113, 88], [$dian, 112, 0], [$delapan, 112, 85]]],
            [$barat, '2026-11-04', [[$bima, 112, 92.5], [$bima, 113, 92.5], [$citra, 112, 100], [$sembilan, 112, 77]]],
            [$barat, '2026-11-05', [[$citra, 113, 100]]],
        ] as [$kelompok, $tanggal, $nilai]) {
            $anggota = $kelompok->anggotaAktif()->get()->keyBy('siswa_id');
            $sesi = $kelompok->pertemuan()->create(['tanggal' => $tanggal]);
            foreach ($nilai as [$siswa, $nomor, $angka]) {
                $sesi->setoran()->create(['anggota_tahfidz_id' => $anggota[$siswa->id]->id,
                    'nomor_surah' => $nomor, 'nilai' => $angka, 'token_setoran' => (string) Str::uuid()]);
            }
        }

        $filter = ['tahun' => $tahun->id, 'tingkat' => 7];
        $koordinator = $this->koordinator();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $halaman = $this->actingAs($koordinator)->get(route('tahfidz.rapor.leger.tingkat', $filter))->assertOk();
        $kueriSetoran = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'setoran_terurut'))->count();
        DB::disableQueryLog();
        $this->assertSame(1, $kueriSetoran, 'Kelompok berbeda pada tingkat yang sama harus dihitung bersama.');
        $halaman->assertSeeText('2 siswa (seri)')->assertSeeText('3 kelompok')->assertDontSeeText('Peserta Tahun Lalu');
        $this->capture('legertingkat', $halaman);
        $baris = $halaman->viewData('baris');
        $this->assertSame([$alya->id, $bima->id, $citra->id, $dian->id, $belum->id, $farah->id], $baris->pluck('anggota.siswa_id')->all());
        $this->assertSame([1, 1, 3, 4, null, null], $baris->pluck('peringkat')->all());
        $this->assertSame([92.5, 92.5, 50.0, 0.0, null, null], $baris->pluck('nilai_akhir')->all());
        $this->assertSame('Kelompok Timur', $baris[0]['anggota']->kelompok->nama);
        $this->assertSame('97.00', $baris[0]['setoran_terbaik'][112]->nilai);

        $kelasDelapan = $this->get(route('tahfidz.rapor.leger.tingkat', [...$filter, 'tingkat' => 8]))
            ->assertOk()->assertSeeText('Peserta Delapan')->assertDontSeeText('Alya Tujuh')->viewData('baris');
        $this->assertSame([1], $kelasDelapan->pluck('peringkat')->all());
        $this->assertSame([85.0], $kelasDelapan->pluck('nilai_akhir')->all());
        $this->get(route('tahfidz.rapor.leger.tingkat', [...$filter, 'tingkat' => 9]))
            ->assertOk()->assertSeeText('Peserta Sembilan')->assertSeeText('Target belum diatur')->assertSeeText('Belum ada nilai akhir yang bisa diperingkat.');
        $this->get(route('tahfidz.rapor.leger.tingkat', [...$filter, 'tahun' => $tahunLama->id]))
            ->assertOk()->assertSeeText('Peserta Tahun Lalu')->assertDontSeeText('Alya Tujuh');

        $ekspor = $this->get(route('tahfidz.rapor.leger.tingkat.excel', $filter))->assertOk()
            ->assertHeader('Content-Type', PenulisExcelLegerTahfidz::MIME)->assertDownload('leger-tahfidz-tingkat-7-20262027.xlsx');
        $this->assertStringContainsString('no-store', $ekspor->headers->get('Cache-Control'));
        $path = $ekspor->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        try {
            $xml = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertNotFalse($xml);
            $xml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sel = fn (string $ref) => $xml->xpath('//x:c[@r="'.$ref.'"]')[0];
            $this->assertCount(46, $xml->xpath('//x:row[@r="5"]/x:c'));
            $this->assertSame('Peringkat', (string) $sel('A5')->is->t);
            $this->assertSame('Alya Tujuh', (string) $sel('B6')->is->t);
            $this->assertSame('Kelompok Timur', (string) $sel('D6')->is->t);
            $this->assertSame(['1', '1', '3', '4', '', ''], array_map(fn ($r) => (string) $sel('A'.$r)->v, range(6, 11)));
            $this->assertSame(['92.5', '92.5', '50', '0', '', ''], array_map(fn ($r) => (string) $sel('F'.$r)->v, range(6, 11)));
            $this->assertSame('C6', (string) $xml->xpath('//x:pane')[0]['topLeftCell']);
            if (getenv('NUSA_CAPTURE_TAHFIDZ')) {
                File::copy($path, storage_path('framework/testing/tahfidz/legertingkat.xlsx'));
            }
        } finally {
            $zip->close();
            File::delete($path);
        }
    }

    public function test_leger_tingkat_hanya_dapat_dibuka_dan_diekspor_oleh_pengelola_tahfidz(): void
    {
        [$tahun, $siswa] = $this->sekolah();
        $guru = $this->akunPegawai('Pembimbing Biasa');
        $kelompok = $this->kelompok($tahun, $guru);
        $filter = ['tahun' => $tahun->id, 'tingkat' => 7];
        $index = route('tahfidz.rapor.leger.tingkat', $filter);
        $ekspor = route('tahfidz.rapor.leger.tingkat.excel', $filter);

        $this->actingAs($guru)->get(route('tahfidz.rapor.leger', ['kelompok' => $kelompok->id]))
            ->assertOk()->assertDontSeeText('Leger per tingkat');
        $this->get($index)->assertForbidden();
        $this->get($ekspor)->assertForbidden();
        $this->actingAs($this->akunOrangTua('wali-leger-tingkat', $siswa[0]))->get($index)->assertForbidden();
        $this->get($ekspor)->assertForbidden();
        $this->actingAs($this->koordinator())->get($index)->assertOk()->assertSeeText('Belum ada anggota Tahfidz di tingkat ini.');
        $this->getJson(route('tahfidz.rapor.leger.tingkat.excel', [...$filter, 'tingkat' => 6]))
            ->assertUnprocessable()->assertJsonValidationErrors('tingkat');
    }

    private function akunOrangTua(string $username, Siswa ...$anak): Pengguna
    {
        $akun = Pengguna::create(['nama' => 'Wali Uji', 'username' => $username,
            'kata_sandi' => 'UjiTahfidz2026', 'peran' => 'orang_tua', 'aktif' => true]);
        $akun->daftarPeran()->attach(Peran::where('kode', 'orang_tua')->sole());
        $orangTua = OrangTuaWali::create(['pengguna_id' => $akun->id, 'nama_lengkap' => 'Wali Uji']);
        foreach ($anak as $siswa) {
            $orangTua->siswa()->attach($siswa->id, ['hubungan' => 'wali', 'utama' => true]);
        }

        return $akun;
    }

    private function sekolah(string $nama = '2026/2027', bool $aktif = true): array
    {
        $tahun = TahunPelajaran::create(['nama' => $nama, 'aktif' => $aktif]);
        $siswa = [];
        foreach ([7 => ['VII.A', 'Tujuh'], 8 => ['VIII.B', 'Delapan'], 9 => ['IX.C', 'Sembilan']] as $tingkat => [$kelasNama, $label]) {
            $kelas = Kelas::create(['tahun_pelajaran_id' => $tahun->id, 'nama' => $kelasNama, 'tingkat' => $tingkat, 'aktif' => true]);
            $peserta = Siswa::create(['nama_lengkap' => 'Peserta '.$label, 'nis' => 'TF-'.$tahun->id.'-'.$tingkat, 'aktif' => true]);
            AnggotaKelas::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'siswa_id' => $peserta->id,
                'nomor_absen' => 1, 'status_keanggotaan' => 'aktif']);
            $siswa[] = $peserta;
        }

        return [$tahun, $siswa];
    }

    private function akunPegawai(string $nama, string $jenis = 'Guru'): Pengguna
    {
        $pegawai = Pegawai::create(['nama_lengkap' => $nama, 'jenis_pegawai' => $jenis, 'aktif' => true]);
        $akun = Pengguna::create(['nama' => $nama, 'username' => 'tahfidz.'.$pegawai->id, 'pegawai_id' => $pegawai->id,
            'kata_sandi' => 'UjiTahfidz2026', 'peran' => 'pegawai', 'aktif' => true]);
        $akun->daftarPeran()->attach(Peran::where('kode', 'pegawai')->sole());

        return $akun;
    }

    private function koordinator(): Pengguna
    {
        $akun = $this->akunPegawai('Koordinator Uji');
        $akun->daftarPeran()->attach(Peran::where('kode', 'koordinator_tahfidz')->sole());

        return $akun;
    }

    private function admin(): Pengguna
    {
        return Pengguna::where('username', 'administrator')->sole();
    }

    private function isian(TahunPelajaran $tahun, Pengguna $guru, string $nama = 'Kelompok Al-Ikhlas'): array
    {
        return ['tahun_pelajaran_id' => $tahun->id, 'pembimbing_pegawai_id' => $guru->pegawai_id, 'nama' => $nama, 'aktif' => 1];
    }

    private function kelompok(TahunPelajaran $tahun, Pengguna $guru, string $nama = 'Kelompok Al-Ikhlas'): KelompokTahfidz
    {
        return KelompokTahfidz::create($this->isian($tahun, $guru, $nama))->refresh();
    }

    private function putAnggota(KelompokTahfidz $kelompok, array $ids): TestResponse
    {
        return $this->put(route('tahfidz.anggota.update', $kelompok), ['versi' => $kelompok->versi, 'daftar_lengkap' => 1, 'siswa_ids' => $ids]);
    }

    private function ubahStatus(KelompokTahfidz $kelompok, bool $aktif): TestResponse
    {
        return $this->put(route('tahfidz.update', $kelompok), ['nama' => $kelompok->nama, 'aktif' => $aktif,
            'pembimbing_pegawai_id' => $kelompok->pembimbing_pegawai_id, 'versi' => $kelompok->versi]);
    }

    private function isianPerpindahan(KelompokTahfidz $asal, KelompokTahfidz $tujuan, Siswa $siswa, ?Siswa $penukar = null): array
    {
        return ['tahun' => $asal->tahun_pelajaran_id, 'mode' => $penukar ? 'tukar' : 'pindah',
            'kelompok_asal_id' => $asal->id, 'kelompok_tujuan_id' => $tujuan->id,
            'versi_asal' => $asal->versi, 'versi_tujuan' => $tujuan->versi,
            'siswa_id' => $siswa->id, 'siswa_penukar_id' => $penukar?->id];
    }

    private function capture(string $nama, TestResponse $response): void
    {
        if (getenv('NUSA_CAPTURE_TAHFIDZ')) {
            $path = storage_path('framework/testing/tahfidz');
            File::ensureDirectoryExists($path);
            File::put($path.'/'.$nama.'.html', $response->getContent());
        }
    }
}
