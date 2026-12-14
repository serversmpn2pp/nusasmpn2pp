<?php

namespace Tests\Feature;

use App\Models\AktivitasKeamananUjianCbt;
use App\Models\AnggotaKelas;
use App\Models\BuktiRuangUjianCbt;
use App\Models\GuruMataPelajaran;
use App\Models\JadwalUjianCbt;
use App\Models\JawabanPesertaUjianCbt;
use App\Models\JenisUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Models\Kelas;
use App\Models\KelasUjianCbt;
use App\Models\KomponenNilai;
use App\Models\MataPelajaran;
use App\Models\NilaiSiswa;
use App\Models\PanitiaUjianCbt;
use App\Models\Pegawai;
use App\Models\PengawasRuangUjianTerpusat;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\RuangKegiatanUjianCbt;
use App\Models\RuangUjianCbt;
use App\Models\SesiKegiatanUjianCbt;
use App\Models\Siswa;
use App\Models\SoalCbt;
use App\Models\SoalUjianCbt;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use App\Services\Cbt\BagiPesertaUjianTerpusat;
use App\Services\Cbt\FinalisasiHasilUjianTerpusatService;
use App\Services\Cbt\KelayakanPenyelesaianUjianCbtService;
use App\Services\Cbt\KelolaJadwalUjianTerpusat;
use App\Services\Cbt\KoreksiOtomatisCbtService;
use App\Services\Cbt\PengacakPenyajianCbt;
use App\Services\Cbt\SinkronkanKomponenUjianTerpusat;
use App\Services\Cbt\TerapkanNilaiCbtService;
use App\Services\Mobile\UjianSayaMobileService;
use App\Services\Nilai\NilaiPenggantiCbtService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PDO;
use Tests\TestCase;

class UjianTerpusatPelaksanaanNilaiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Driver pdo_sqlite belum aktif pada PHP lokal.');
        }

        $this->artisan('migrate:fresh');
    }

    public function test_tka_dapat_dipublikasikan_ke_ujian_saya_tanpa_komponen_nilai(): void
    {
        $this->travelTo(Carbon::parse('2026-09-15 10:00:00'));
        $data = $this->buatFondasi();
        $tka = JenisUjianCbt::where('kode', JenisUjianCbt::KODE_TKA)->firstOrFail();
        $this->assertFalse($tka->dapat_diterapkan_ke_nilai);
        $tka->update(['dapat_diterapkan_ke_nilai' => true]);
        $data['kegiatan']->update(['jenis_ujian_cbt_id' => $tka->id, 'nama' => 'Tes Kemampuan Akademik Mandiri']);
        $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-TKA-MANDIRI');
        $paket = $jadwal->ujianCbt;
        $this->assertDatabaseHas('kelas_ujian_cbt', [
            'ujian_cbt_id' => $paket->id, 'kelas_id' => $data['kelas']->id, 'komponen_nilai_id' => null,
        ]);
        $peserta = $paket->pesertaUjianCbt()->get();
        $this->assertCount(2, $peserta);
        $soal = $paket->soalUjianCbt()->firstOrFail();
        foreach ($peserta as $item) {
            $item->update([
                'status' => 'selesai', 'status_kehadiran_ujian' => 'hadir', 'cara_selesai' => 'waktu_habis',
                'waktu_mulai' => '2026-09-15 07:30:00', 'waktu_selesai' => '2026-09-15 09:00:00',
            ]);
            $item->jawabanPesertaUjianCbt()->create([
                'soal_ujian_cbt_id' => $soal->id, 'soal_cbt_id' => $soal->soal_cbt_id,
                'jawaban' => ['B'], 'skor' => 1, 'benar' => true, 'waktu_dijawab' => '2026-09-15 08:30:00',
            ]);
        }

        $this->actingAs($data['admin'])->patch(route('ujian-cbt.hasil.finalisasi', $paket))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('ujian-terpusat.nilai-hasil.index', $data['kegiatan']))->assertOk()
            ->assertSeeText('Paket dipublikasikan')->assertDontSeeText('Nilai sudah dimasukkan');
        $this->get(route('ujian-cbt.hasil.index', $paket))->assertOk()
            ->assertSeeText('Publikasikan')->assertDontSeeText('Terapkan nilai');
        $this->postJson(route('ujian-cbt.terapkan-nilai.store', $paket))
            ->assertUnprocessable()->assertJsonValidationErrors('nilai');

        $riwayat = route('ujian-saya.index', ['tab' => 'riwayat']);
        $this->actingAs($data['akun_siswa'])->get($riwayat)->assertOk()->assertSeeText('Belum dipublikasikan');

        Sanctum::actingAs($data['admin'], ['mobile']);
        $parameter = [$data['kegiatan'], $jadwal];
        $this->getJson(route('api.v1.hasil-ujian-terpusat.show', $data['kegiatan']))->assertOk()
            ->assertJsonPath('data.dapat_menerapkan_nilai', false)
            ->assertJsonPath('data.jadwal.0.dapat_menerapkan_nilai', false)
            ->assertJsonPath('data.finalisasi.dapat_publikasi', true);
        $this->postJson(route('api.v1.hasil-ujian-terpusat.terapkan-nilai', $parameter))
            ->assertUnprocessable()->assertJsonValidationErrors('nilai');
        $this->patchJson(route('api.v1.hasil-ujian-terpusat.publikasi', $parameter))->assertOk();

        $this->actingAs($data['akun_siswa'], 'web')->get($riwayat)->assertOk()
            ->assertSeeText('Tes Kemampuan Akademik Mandiri')->assertSeeText('100,00');
        Sanctum::actingAs($data['akun_siswa'], ['mobile']);
        $pesertaSiswa = $peserta->firstWhere('anggota_kelas_id', $data['anggota']->first()->id);
        $this->getJson(route('api.v1.ujian-saya.show', $pesertaSiswa))->assertOk()
            ->assertJsonPath('data.hasil.ditampilkan', true)->assertJsonPath('data.hasil.nilai', 100);
        $this->assertTrue($paket->fresh()->tampilkan_hasil);
        $this->assertDatabaseCount('komponen_nilai', 0);
        $this->assertDatabaseCount('nilai_siswa', 0);
    }

    public function test_tautan_dan_nilai_tka_lama_dipertahankan_tanpa_bisa_diterapkan_ulang(): void
    {
        $this->travelTo(Carbon::parse('2026-09-15 10:00:00'));
        $data = $this->hasilDiterapkanUntukSusulan();
        $tautan = $data['paket']->kelasUjianCbt()->firstOrFail();
        $komponen = $tautan->komponenNilai;
        $peserta = $data['peserta']->last();
        $nilai = $peserta->nilaiSiswa;
        $sebelum = $nilai->getRawOriginal();

        $tka = JenisUjianCbt::where('kode', JenisUjianCbt::KODE_TKA)->firstOrFail();
        $tka->update(['dapat_diterapkan_ke_nilai' => true]);
        $data['kegiatan']->update(['jenis_ujian_cbt_id' => $tka->id]);
        $migrasi = require database_path('migrations/2026_12_12_000001_pisahkan_hasil_tka_dari_komponen_nilai.php');
        $migrasi->up();
        $this->assertFalse($tka->fresh()->dapat_diterapkan_ke_nilai);

        // Paket lama bisa masih menyimpan jenis sebelumnya, sementara kegiatannya sudah TKA.
        $this->assertSame('STS', $data['paket']->jenisUjianCbt->kode);
        app(SinkronkanKomponenUjianTerpusat::class)->sinkronkan($data['paket'], $data['jadwal']->fresh(), true);
        $this->assertSame($komponen->id, $tautan->fresh()->komponen_nilai_id);
        $this->assertTrue($komponen->fresh()->aktif);

        $this->postJson(route('ujian-cbt.terapkan-nilai.store', $data['paket']))
            ->assertUnprocessable()->assertJsonValidationErrors('nilai');
        $this->post(route('ujian-terpusat.susulan.buka', [$data['kegiatan'], $data['jadwal']]), [
            'peserta_buka_id' => $peserta->id, 'alasan' => 'Perlu membuka kembali hasil peserta.', 'konfirmasi' => '1',
        ])->assertRedirect()->assertSessionHasErrors('susulan');
        $konteks = app(NilaiPenggantiCbtService::class)->konteks($komponen, $data['anggota']);
        $this->assertSame(UjianCbt::HASIL_TKA_MANDIRI, $konteks['alasan']);
        $this->assertSame($sebelum, $nilai->fresh()->getRawOriginal());
        $this->assertSame($nilai->id, $peserta->fresh()->nilai_siswa_id);
        $this->assertDatabaseCount('nilai_siswa', 2);
    }

    public function test_sas_sisa_kosong_tidak_aktif_sampai_dipakai_kembali_paket_baru(): void
    {
        $data = $this->buatFondasi();
        $data['kegiatan']->update(['nama' => 'SAS Uji', 'jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'SAS')->value('id')]);
        $guru = $data['kelas']->guruMataPelajaran()->firstOrFail();
        $kelasB = Kelas::create(['tahun_pelajaran_id' => $data['tahun']->id, 'nama' => 'VII.B', 'tingkat' => 7, 'aktif' => true]);
        $guruB = $guru->replicate();
        $guruB->kelas_id = $kelasB->id;
        $guruB->save();
        $data['jadwal']->kelas()->attach($kelasB);
        $atribut = ['nama' => 'SAS Uji', 'jenis_komponen' => 'sas_saj', 'semester' => 'ganjil', 'aktif' => true,
            'tanggal_penilaian' => '2026-09-16', 'keterangan' => 'Dibuat otomatis dari Ujian Terpusat CBT.'];
        $sisa = $guru->komponenNilai()->create($atribut);
        $bercatatan = $guruB->komponenNilai()->create($atribut);
        $catatan = $bercatatan->nilaiSiswa()->create(['siswa_id' => $data['anggota'][0]->siswa_id, 'catatan' => 'Ada bukti yang harus dijaga.']);

        $migrasi = require database_path('migrations/2026_12_02_000001_pertahankan_asal_komponen_cbt_terpusat.php');
        $migrasi->down();
        $migrasi->up();
        $this->assertFalse($sisa->fresh()->aktif);
        $this->assertTrue($sisa->fresh()->dikelola_cbt_terpusat);
        $this->assertTrue($bercatatan->fresh()->aktif);
        $this->assertSame('Ada bukti yang harus dijaga.', $catatan->fresh()->catatan);

        $this->actingAs($data['admin'])->put(route('paket-soal-terpusat.update', $data['jadwal']), ['aksi' => 'draf', 'soal' => []])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($sisa->fresh()->aktif);
        $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SAS-SISA-UJI');
        $tautan = $jadwal->ujianCbt->kelasUjianCbt()->where('kelas_id', $data['kelas']->id)->firstOrFail();
        $this->assertSame($sisa->id, $tautan->komponen_nilai_id);
        $this->assertTrue($sisa->fresh()->aktif);
        $this->assertTrue($sisa->fresh()->dikelola_cbt_terpusat);
        $this->assertSame('2026-09-15', $sisa->fresh()->tanggal_penilaian->toDateString());
        $this->assertDatabaseCount('komponen_nilai', 2);
        $this->assertDatabaseCount('nilai_siswa', 1);
        $this->assertTrue($catatan->fresh()->nilai === null);
    }

    public function test_paket_terbit_menyinkronkan_peserta_ruang_dan_tampil_di_akun_siswa(): void
    {
        $data = $this->buatFondasi();
        $data['sesi']->update([
            'waktu_mulai' => '06:00',
            'waktu_selesai' => '06:30',
        ]);
        $soal = SoalCbt::create([
            'tahun_pelajaran_id' => $data['tahun']->id,
            'mata_pelajaran_id' => $data['mapel']->id,
            'tingkat' => 7,
            'kode' => 'SOAL-TAHAP-7-001',
            'jenis_soal' => 'pilihan_ganda',
            'tingkat_kesulitan' => 'sedang',
            'kategori' => 'umum',
            'pertanyaan' => 'Hasil dari 2 + 2 adalah ....',
            'opsi' => ['pilihan' => ['A' => '3', 'B' => '4']],
            'kunci_jawaban' => ['jawaban' => 'B'],
            'skor_maksimal' => 1,
            'status' => 'siap',
            'aktif' => true,
        ]);

        $this->actingAs($data['admin'])
            ->put(route('paket-soal-terpusat.update', $data['jadwal']), [
                'aksi' => 'terbitkan',
                'soal' => [$soal->id => ['dipilih' => '1', 'bobot' => 1]],
            ])
            ->assertRedirect();

        $paket = UjianCbt::query()->where('alur', 'terpusat')->firstOrFail();
        $this->assertTrue($paket->kelasUjianCbt()->firstOrFail()->komponenNilai->dikelola_cbt_terpusat);
        $this->assertSame('2026-09-15 07:30', $paket->tanggal_mulai?->format('Y-m-d H:i'));
        $this->assertSame('2026-09-15 09:00', $paket->tanggal_selesai?->format('Y-m-d H:i'));
        $this->assertSame(90, $paket->durasi_menit);
        $this->assertDatabaseHas('sesi_ujian_cbt', [
            'ujian_cbt_id' => $paket->id,
            'sesi_kegiatan_ujian_cbt_id' => $data['sesi']->id,
            'status' => 'aktif',
        ]);
        $this->assertDatabaseHas('ruang_ujian_cbt', [
            'ujian_cbt_id' => $paket->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
        ]);
        $this->assertDatabaseCount('peserta_ujian_cbt', 2);
        $this->assertDatabaseHas('peserta_ujian_cbt', [
            'ujian_cbt_id' => $paket->id,
            'anggota_kelas_id' => $data['anggota'][0]->id,
            'nomor_meja' => 1,
            'kode_meja' => 'STS-2627-01-S01-R01-M001',
            'status' => 'aktif',
        ]);

        Carbon::setTestNow('2026-09-15 07:00:00');
        try {
            $this->actingAs($data['akun_siswa'])
                ->get(route('ujian-saya.index'))
                ->assertOk()
                ->assertSee('Matematika')
                ->assertSee('Ruang 1')
                ->assertSee('Kode meja')
                ->assertSee('STS-2627-01-S01-R01-M001');
        } finally {
            Carbon::setTestNow();
        }

        if (getenv('CBT_EXECUTION_FIXTURE')) {
            $ruangKedua = RuangKegiatanUjianCbt::create([
                'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
                'kode' => 'R02',
                'nama' => 'Ruang 2',
                'lokasi' => 'Lantai 2',
                'kapasitas' => 20,
                'urutan' => 2,
                'aktif' => true,
            ]);
            app(BagiPesertaUjianTerpusat::class)->bagi(
                $data['kegiatan'],
                7,
                $data['sesi']->id,
                [$data['kelas']->id],
                [$data['ruang']->id, $ruangKedua->id],
                $data['admin'],
            );
            PengawasRuangUjianTerpusat::create([
                'jadwal_ujian_cbt_id' => $data['jadwal']->id,
                'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
                'ditugaskan_oleh_pengguna_id' => $data['admin']->id,
            ]);
            $mapelKedua = MataPelajaran::create([
                'kode' => 'BIN8',
                'nama' => 'Bahasa Indonesia',
                'tingkat' => 8,
                'kkm' => 75,
                'aktif' => true,
            ]);
            $kelasKedua = Kelas::create([
                'tahun_pelajaran_id' => $data['tahun']->id,
                'nama' => 'VIII.A',
                'tingkat' => 8,
                'kapasitas' => 32,
                'aktif' => true,
            ]);
            $jadwalKedua = JadwalUjianCbt::create([
                'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
                'sesi_kegiatan_ujian_cbt_id' => $data['sesi']->id,
                'mata_pelajaran_id' => $mapelKedua->id,
                'tanggal' => '2026-09-15',
                'waktu_mulai' => '07:30',
                'waktu_selesai' => '09:00',
                'label_sesi' => 'Sesi Pagi',
                'tingkat' => 8,
                'urutan' => 2,
                'status' => 'draft',
            ]);
            $jadwalKedua->kelas()->sync([$kelasKedua->id]);

            $sesiKedua = SesiKegiatanUjianCbt::create([
                'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
                'kode' => 'S02',
                'nama' => 'Sesi Kedua',
                'waktu_mulai' => '09:15',
                'waktu_selesai' => '10:45',
                'urutan' => 2,
                'aktif' => true,
            ]);
            $jadwalKetiga = JadwalUjianCbt::create([
                'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
                'sesi_kegiatan_ujian_cbt_id' => $sesiKedua->id,
                'mata_pelajaran_id' => $data['mapel']->id,
                'tanggal' => '2026-09-15',
                'waktu_mulai' => '09:15',
                'waktu_selesai' => '10:45',
                'label_sesi' => 'Sesi Kedua',
                'tingkat' => 7,
                'urutan' => 3,
                'status' => 'draft',
            ]);
            $jadwalKetiga->kelas()->sync([$data['kelas']->id]);
        }

        $pelaksanaanResponse = $this->actingAs($data['admin'])
            ->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']));
        if (getenv('CBT_EXECUTION_FIXTURE')) {
            file_put_contents(storage_path('logs/cbt-execution-settings-audit.html'), $pelaksanaanResponse->getContent());
        }
        $pelaksanaanResponse
            ->assertOk()
            ->assertSee('Pelaksanaan ujian')
            ->assertSee('execution-session-divider', false)
            ->assertSee('execution-card is-ready', false)
            ->assertSee('execution-flow-number">1</span><div><strong>Siapkan ruang', false)
            ->assertSee('Pantau ujian')
            ->assertSeeText('Nilai & hasil')
            ->assertSee($paket->token);

        $this->assertSame(2, $paket->pesertaUjianCbt()->whereNotNull('ruang_ujian_cbt_id')->count());
        $this->assertSame(2, $paket->pesertaUjianCbt()->whereNotNull('kode_meja')->count());

        $this->actingAs($data['admin'])
            ->get(route('ujian-terpusat.nilai-hasil.index', $data['kegiatan']))
            ->assertOk()
            ->assertSee('Nilai & hasil ujian')
            ->assertSee('execution-flow-number">1</span><div><strong>Periksa jawaban', false)
            ->assertSee('Lihat hasil ujian');

        $this->actingAs($data['akun_guru'])
            ->get(route('ujian-terpusat.nilai-hasil.index', $data['kegiatan']))
            ->assertOk()
            ->assertSee('Koreksi uraian');
        $this->actingAs($data['akun_guru'])
            ->get(route('ujian-cbt.monitoring.index', $paket))
            ->assertOk()
            ->assertSee('Kembali ke pelaksanaan')
            ->assertDontSee('Peserta & sesi')
            ->assertDontSee('Detail paket')
            ->assertDontSee('>Ruang</a>', false)
            ->assertDontSee('Koreksi otomatis');

        $this->actingAs($data['admin'])
            ->get(route('ujian-cbt.monitoring.index', $paket))
            ->assertOk()
            ->assertSee('Presensi ruang')
            ->assertDontSee('Peserta & sesi')
            ->assertDontSee('Detail paket');
        $this->actingAs($data['akun_guru'])
            ->get(route('ujian-cbt.hasil.index', $paket))
            ->assertOk()
            ->assertSeeText('Kembali ke Nilai & Hasil')
            ->assertDontSee('Detail paket')
            ->assertDontSee('>Ruang</a>', false);

        $this->actingAs($data['admin'])
            ->get(route('ujian-cbt.show', $paket))
            ->assertRedirect(route('paket-soal-terpusat.show', $data['jadwal']));

        $this->actingAs($data['admin'])
            ->get(route('ujian-cbt.index'))
            ->assertRedirect(route('pusat-cbt.index'));
    }

    public function test_pengawas_ruang_disimpan_dan_diteruskan_ke_ruang_operasional(): void
    {
        Storage::fake('local');
        $data = $this->buatFondasi();
        $paket = UjianCbt::create([
            'alur' => 'terpusat',
            'jenis_ujian_cbt_id' => $data['kegiatan']->jenis_ujian_cbt_id,
            'tahun_pelajaran_id' => $data['tahun']->id,
            'mata_pelajaran_id' => $data['mapel']->id,
            'kode' => 'UT-PENGAWAS-001',
            'nama' => 'STS Matematika Tingkat 7',
            'semester' => 'ganjil',
            'tingkat' => 7,
            'tanggal_mulai' => '2026-09-15 07:30:00',
            'tanggal_selesai' => '2026-09-15 09:00:00',
            'durasi_menit' => 90,
            'jumlah_soal' => 0,
            'token' => '123456',
            'status' => 'terjadwal',
        ]);
        $paket->kelasUjianCbt()->create(['kelas_id' => $data['kelas']->id]);
        $data['jadwal']->update(['ujian_cbt_id' => $paket->id, 'status' => 'siap']);

        $pengawas = Pegawai::create([
            'nama_lengkap' => 'Guru Pengawas Ruang',
            'nip' => '198811112020121001',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);
        $akunPengawas = Pengguna::create([
            'pegawai_id' => $pengawas->id,
            'nama' => $pengawas->nama_lengkap,
            'username' => $pengawas->nip,
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'pegawai',
            'aktif' => true,
            'akun_sistem' => false,
        ]);
        $akunPengawas->daftarPeran()->sync([Peran::query()->where('kode', 'guru_mapel')->value('id')]);
        $pegawaiPanitia = Pegawai::create([
            'nama_lengkap' => 'Panitia Pemeriksa Bukti',
            'nip' => '198811112020121002',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);
        $akunPanitia = Pengguna::create([
            'pegawai_id' => $pegawaiPanitia->id,
            'nama' => $pegawaiPanitia->nama_lengkap,
            'username' => $pegawaiPanitia->nip,
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'pegawai',
            'aktif' => true,
            'akun_sistem' => false,
        ]);
        $akunPanitia->daftarPeran()->sync([Peran::query()->where('kode', 'panitia_ujian')->value('id')]);
        PanitiaUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
            'pegawai_id' => $pegawaiPanitia->id,
            'jabatan' => 'sekretaris',
            'aktif' => true,
            'ditugaskan_oleh_pengguna_id' => $data['admin']->id,
        ]);

        $this->actingAs($data['admin'])
            ->put(route('ujian-terpusat.pengawas.update', [
                $data['kegiatan'],
                $data['jadwal'],
                $data['ruang'],
            ]), [
                'pengawas_utama_pegawai_id' => $pengawas->id,
                'catatan' => 'Membawa daftar hadir',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('pengawas_ruang_ujian_terpusat', [
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'pengawas_utama_pegawai_id' => $pengawas->id,
        ]);
        $this->assertDatabaseHas('ruang_ujian_cbt', [
            'ujian_cbt_id' => $paket->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'pengawas_utama_pegawai_id' => $pengawas->id,
        ]);
        $this->assertDatabaseHas('notifikasi_pengguna', [
            'pengguna_id' => $akunPengawas->id,
            'jenis' => 'penting',
            'judul' => 'Tugas pengawas ujian baru',
            'tautan' => route('tugas-pengawas-ujian.index', absolute: false),
        ]);
        $this->actingAs($data['admin'])
            ->put(route('ujian-terpusat.pengawas.update', [
                $data['kegiatan'],
                $data['jadwal'],
                $data['ruang'],
            ]), [
                'pengawas_utama_pegawai_id' => $pengawas->id,
                'catatan' => 'Catatan tugas diperbarui',
            ])
            ->assertRedirect();
        $this->assertSame(
            1,
            $akunPengawas->notifikasiPengguna()->where('judul', 'Tugas pengawas ujian baru')->count(),
        );
        $ruangOperasional = $paket->ruangUjianCbt()->firstOrFail();
        $pesertaPantauanPanitia = $ruangOperasional->pesertaUjianCbt()->firstOrFail();

        $this->actingAs($akunPanitia)
            ->get(route('presensi-ujian-cbt.index'))
            ->assertOk()
            ->assertSeeText('Pantau kelengkapan presensi seluruh ruang')
            ->assertSeeText('Ruang 1')
            ->assertSeeText('Lihat rincian presensi');
        $this->actingAs($akunPanitia)
            ->get(route('presensi-ujian-cbt.show', [$paket, $ruangOperasional]))
            ->assertOk()
            ->assertSeeText('Mode pantauan panitia')
            ->assertSeeText('Daftar peserta ruang')
            ->assertDontSeeText('Kamera pemindai')
            ->assertDontSeeText('Scanner USB atau input NISN');
        $this->actingAs($akunPanitia)
            ->postJson(route('presensi-ujian-cbt.scan', [$paket, $ruangOperasional]), [
                'isi_scan' => $pesertaPantauanPanitia->anggotaKelas?->siswa?->nisn,
            ])
            ->assertForbidden();
        $this->actingAs($akunPanitia)
            ->putJson(route('presensi-ujian-cbt.manual', [$paket, $ruangOperasional, $pesertaPantauanPanitia]), [
                'status_kehadiran_ujian' => 'hadir',
            ])
            ->assertForbidden();

        $halamanDaftarTugas = $this->actingAs($akunPengawas)
            ->get(route('tugas-pengawas-ujian.index'))
            ->assertOk()
            ->assertSeeText('Tugas Pengawas Saya')
            ->assertSeeText('Ruang 1');
        if (getenv('CBT_SUPERVISOR_FIXTURE')) {
            file_put_contents(storage_path('logs/cbt-supervisor-index.html'), $halamanDaftarTugas->getContent());
        }
        $this->actingAs($akunPengawas)
            ->get(route('tugas-pengawas-ujian.show', $ruangOperasional))
            ->assertOk()
            ->assertSeeText('Ruang pengawas')
            ->assertSeeText('Token ujian')
            ->assertSeeText('Buka presensi ruang')
            ->assertDontSeeText('Unggah bukti');
        foreach (['persiapan', 'pantau', 'bukti'] as $tahap) {
            $halaman = $this->actingAs($akunPengawas)
                ->get(route('tugas-pengawas-ujian.show', [$ruangOperasional, 'tahap' => $tahap]))
                ->assertOk();
            if ($tahap === 'pantau') {
                $halaman->assertSeeText('Soal dengan jawaban tersimpan')
                    ->assertDontSeeText('Koreksi otomatis')
                    ->assertViewHas('pesertaPantau', fn ($peserta) => $peserta->count() === 2 && $peserta->every(fn ($item) => $item->ruang_ujian_cbt_id === $ruangOperasional->id));
            }
            if (getenv('CBT_SUPERVISOR_FIXTURE')) {
                file_put_contents(storage_path('logs/cbt-supervisor-'.$tahap.'.html'), $halaman->getContent());
            }
        }
        $halamanPresensi = $this->actingAs($akunPengawas)
            ->get(route('presensi-ujian-cbt.show', [$paket, $ruangOperasional]))
            ->assertOk()
            ->assertSeeText('Presensi Ujian CBT')
            ->assertSeeText('Kamera pemindai')
            ->assertSeeText('Scanner USB atau input NISN')
            ->assertSeeText('Daftar peserta ruang');
        if (getenv('CBT_SUPERVISOR_FIXTURE')) {
            file_put_contents(storage_path('logs/cbt-supervisor-attendance.html'), $halamanPresensi->getContent());
        }
        $this->actingAs($akunPengawas)
            ->get(route('tugas-pengawas-ujian.show', [$ruangOperasional, 'tahap' => 'bukti']))
            ->assertOk()
            ->assertSeeText('Ambil foto atau pilih berkas')
            ->assertSeeText('Setelah tombol ditekan, tunggu sampai proses dinyatakan berhasil')
            ->assertSeeText('Sedang mengunggah dokumen')
            ->assertSee('data-proof-status', false)
            ->assertSeeText('Kirim ke panitia');
        $this->actingAs($data['akun_guru'])
            ->get(route('tugas-pengawas-ujian.show', $ruangOperasional))
            ->assertForbidden();

        $pesertaDitahan = $ruangOperasional->pesertaUjianCbt()->firstOrFail();
        $pesertaDitahan->update([
            'status' => 'terblokir',
            'ditahan_mode_aman_pada' => now(),
            'jumlah_pindah_aplikasi' => 3,
            'durasi_di_luar_aplikasi_detik' => 12,
        ]);
        AktivitasKeamananUjianCbt::create([
            'peserta_ujian_cbt_id' => $pesertaDitahan->id,
            'jenis' => 'keluar_aplikasi',
            'mulai_pada' => now()->subMinutes(2),
            'selesai_pada' => now()->subMinutes(2)->addSeconds(4),
            'durasi_detik' => 4,
            'dihitung' => true,
            'metadata' => ['pemicu' => 'window-blur', 'layar_ganda' => true],
        ]);
        AktivitasKeamananUjianCbt::create([
            'peserta_ujian_cbt_id' => $pesertaDitahan->id,
            'jenis' => 'keluar_aplikasi',
            'mulai_pada' => now()->subMinute(),
            'selesai_pada' => now()->subMinute()->addSeconds(2),
            'durasi_detik' => 2,
            'dihitung' => false,
            'metadata' => ['bagian_pola_keluar_singkat' => true],
        ]);
        AktivitasKeamananUjianCbt::create([
            'peserta_ujian_cbt_id' => $pesertaDitahan->id,
            'jenis' => 'pola_keluar_singkat',
            'mulai_pada' => now()->subSeconds(30),
            'selesai_pada' => now()->subSeconds(25),
            'durasi_detik' => 3,
            'dihitung' => true,
            'metadata' => [
                'jumlah_aktivitas_singkat' => 3,
                'jendela_detik' => 60,
            ],
        ]);
        AktivitasKeamananUjianCbt::create([
            'peserta_ujian_cbt_id' => $pesertaDitahan->id, 'jenis' => 'pemilih_berkas',
            'mulai_pada' => now()->subSeconds(20), 'selesai_pada' => now()->subSeconds(15),
            'metadata' => ['soal_id' => 123, 'hasil' => 'dibatalkan', 'sesi_hash' => 'hash-internal-tidak-untuk-ditampilkan'],
        ]);
        AktivitasKeamananUjianCbt::create([
            'peserta_ujian_cbt_id' => $pesertaDitahan->id, 'jenis' => 'pemulihan_koneksi',
            'mulai_pada' => now()->subSeconds(10), 'selesai_pada' => now()->subSeconds(10),
            'metadata' => ['pemicu' => 'proteksi-layar-gagal'],
        ]);
        $ruteBukaModeAman = route('tugas-pengawas-ujian.mode-aman.buka', [$ruangOperasional, $pesertaDitahan]);
        $ruteRiwayatModeAman = route('tugas-pengawas-ujian.mode-aman.riwayat', [$ruangOperasional, $pesertaDitahan]);
        $halamanDitahan = $this->actingAs($akunPengawas)
            ->get(route('tugas-pengawas-ujian.show', [$ruangOperasional, 'tahap' => 'pantau']))
            ->assertOk()
            ->assertSeeText('Tinjau & buka')
            ->assertSeeText('3 kejadian dihitung')
            ->assertSee($ruteRiwayatModeAman, false);
        if (getenv('CBT_SUPERVISOR_FIXTURE')) {
            file_put_contents(storage_path('logs/cbt-supervisor-pantau-held.html'), $halamanDitahan->getContent());
        }
        $halamanRiwayat = $this->actingAs($akunPengawas)
            ->get($ruteRiwayatModeAman)
            ->assertOk()
            ->assertSeeText('Riwayat Mode Aman')
            ->assertSeeText('3 kali')
            ->assertSeeText('12 detik')
            ->assertSeeText('Bagian dari pola keluar singkat berulang')
            ->assertSeeText('Dihitung sebagai kejadian')
            ->assertSeeText('Pola keluar singkat berulang')
            ->assertSeeText('Dihitung sebagai 1 kejadian Mode Aman')
            ->assertSeeText('Fokus berpindah ke jendela atau layar lain')
            ->assertSeeText('Perangkat terdeteksi memakai lebih dari satu layar')
            ->assertSeeText('Pemilih berkas jawaban')->assertSeeText('dibatalkan')
            ->assertSeeText('Proteksi layar Android tidak dapat dikonfirmasi.')
            ->assertDontSee('hash-internal-tidak-untuk-ditampilkan')
            ->assertSee($ruteBukaModeAman, false);
        if (getenv('CBT_SUPERVISOR_FIXTURE')) {
            file_put_contents(storage_path('logs/cbt-supervisor-mode-aman-history.html'), $halamanRiwayat->getContent());
        }
        $this->actingAs($data['akun_guru'])
            ->get($ruteRiwayatModeAman)
            ->assertForbidden();
        $this->actingAs($data['akun_guru'])
            ->post($ruteBukaModeAman)
            ->assertForbidden();
        $this->assertSame('terblokir', $pesertaDitahan->fresh()->status);
        $this->actingAs($akunPengawas)
            ->post($ruteBukaModeAman)
            ->assertSessionHasErrors('alasan_pembukaan');
        $this->actingAs($akunPengawas)
            ->post($ruteBukaModeAman, ['alasan_pembukaan' => 'Singkat'])
            ->assertSessionHasErrors('alasan_pembukaan');
        $this->assertSame('terblokir', $pesertaDitahan->fresh()->status);
        $this->actingAs($akunPengawas)
            ->post($ruteBukaModeAman, ['alasan_pembukaan' => 'Aplikasi tertutup saat ada panggilan masuk.'])
            ->assertRedirect($ruteRiwayatModeAman);
        $this->assertDatabaseHas('peserta_ujian_cbt', [
            'id' => $pesertaDitahan->id,
            'status' => 'sedang_mengerjakan',
            'dibuka_mode_aman_oleh_pengguna_id' => $akunPengawas->id,
        ]);
        $this->assertDatabaseHas('aktivitas_keamanan_ujian_cbt', [
            'peserta_ujian_cbt_id' => $pesertaDitahan->id,
            'jenis' => 'buka_mode_aman',
            'oleh_pengguna_id' => $akunPengawas->id,
            'catatan' => 'Aplikasi tertutup saat ada panggilan masuk.',
        ]);
        $this->actingAs($akunPengawas)
            ->get($ruteRiwayatModeAman)
            ->assertOk()
            ->assertSeeText('Aplikasi tertutup saat ada panggilan masuk.');
        $this->actingAs($akunPengawas)
            ->post($ruteBukaModeAman, ['alasan_pembukaan' => 'Mencoba membuka ulang tanpa tahanan.'])
            ->assertSessionHasErrors('peserta');
        $this->assertSame(1, $pesertaDitahan->aktivitasKeamananUjianCbt()->where('jenis', 'buka_mode_aman')->count());

        foreach (['daftar-hadir-1.jpg', 'daftar-hadir-2.jpg'] as $namaFile) {
            $this->actingAs($akunPengawas)
                ->post(route('tugas-pengawas-ujian.bukti.store', $ruangOperasional), [
                    'jenis' => BuktiRuangUjianCbt::JENIS_DAFTAR_HADIR,
                    'berkas' => UploadedFile::fake()->create($namaFile, 350, 'image/jpeg'),
                ])
                ->assertRedirect();
        }
        $this->actingAs($akunPengawas)
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post(route('tugas-pengawas-ujian.bukti.store', $ruangOperasional), [
                'jenis' => BuktiRuangUjianCbt::JENIS_BERITA_ACARA,
                'berkas' => UploadedFile::fake()->create('berita-acara.jpg', 350, 'image/jpeg'),
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Bukti berhasil ditambahkan. Periksa pratinjau sebelum dikirim ke panitia.');
        $this->flushHeaders();

        $this->assertDatabaseCount('bukti_ruang_ujian_cbt', 3);
        $this->assertSame('siap_dikirim', $ruangOperasional->fresh()->status_bukti);
        $this->actingAs($akunPengawas)
            ->patch(route('tugas-pengawas-ujian.kirim', $ruangOperasional))
            ->assertRedirect();
        $this->assertSame('menunggu_pemeriksaan', $ruangOperasional->fresh()->status_bukti);
        $this->assertDatabaseHas('notifikasi_pengguna', [
            'pengguna_id' => $akunPanitia->id,
            'jenis' => 'penting',
            'judul' => 'Bukti ruang menunggu pemeriksaan',
            'tautan' => route('tugas-pengawas-ujian.show', [
                'ruangUjianCbt' => $ruangOperasional,
                'kembali' => 'panitia',
            ], false),
        ]);
        $this->actingAs($akunPengawas)
            ->post(route('tugas-pengawas-ujian.bukti.store', $ruangOperasional), [
                'jenis' => BuktiRuangUjianCbt::JENIS_DAFTAR_HADIR,
                'berkas' => UploadedFile::fake()->create('tambahan.jpg', 350, 'image/jpeg'),
            ])
            ->assertStatus(422);

        $this->actingAs($data['admin'])
            ->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
            ->assertOk()
            ->assertSeeText('Cetak hadir & berita acara')
            ->assertSeeText('Menunggu pemeriksaan')
            ->assertSeeText('2 hadir · 1 BA')
            ->assertSeeText('Periksa bukti');

        $this->actingAs($akunPanitia)
            ->patch(route('tugas-pengawas-ujian.periksa', $ruangOperasional), [
                'hasil' => 'perlu_diulang',
                'catatan' => 'Foto daftar hadir halaman kedua kurang jelas.',
            ])
            ->assertRedirect();
        $this->assertSame('perlu_diulang', $ruangOperasional->fresh()->status_bukti);
        $this->assertDatabaseHas('notifikasi_pengguna', [
            'pengguna_id' => $akunPengawas->id,
            'jenis' => 'peringatan',
            'judul' => 'Bukti ujian perlu difoto ulang',
            'tautan' => route('tugas-pengawas-ujian.show', $ruangOperasional, false),
        ]);

        $this->actingAs($akunPengawas)
            ->patch(route('tugas-pengawas-ujian.kirim', $ruangOperasional))
            ->assertRedirect();
        $this->actingAs($data['admin'])
            ->patch(route('tugas-pengawas-ujian.periksa', $ruangOperasional), [
                'hasil' => 'valid',
            ])
            ->assertRedirect();
        $this->assertSame('valid', $ruangOperasional->fresh()->status_bukti);

        $this->actingAs($data['admin'])
            ->get(route('ujian-terpusat.dokumen-ruang.cetak', [
                $data['kegiatan'],
                $data['jadwal'],
                $data['ruang'],
            ]))
            ->assertOk()
            ->assertSeeText('Daftar Hadir Peserta Ujian CBT')
            ->assertSeeText('Berita Acara Ujian CBT')
            ->assertSeeText('Guru Pengawas Ruang')
            ->assertSeeText('Ruang 1')
            ->assertSeeText('Kode Meja');

        $pengawasPengganti = Pegawai::create([
            'nama_lengkap' => 'Guru Pengawas Pengganti',
            'nip' => '198811112020121003',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);
        $akunPengganti = Pengguna::create([
            'pegawai_id' => $pengawasPengganti->id,
            'nama' => $pengawasPengganti->nama_lengkap,
            'username' => $pengawasPengganti->nip,
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'pegawai',
            'aktif' => true,
            'akun_sistem' => false,
        ]);

        $this->actingAs($data['admin'])
            ->put(route('ujian-terpusat.pengawas.update', [
                $data['kegiatan'],
                $data['jadwal'],
                $data['ruang'],
            ]), [
                'pengawas_utama_pegawai_id' => $pengawasPengganti->id,
            ])
            ->assertSessionHasErrors('pengawas_utama_pegawai_id');
        $this->assertDatabaseMissing('riwayat_pergantian_pengawas_ujian', [
            'pegawai_baru_id' => $pengawasPengganti->id,
        ]);

        $this->actingAs($data['admin'])
            ->patch(route('ujian-terpusat.pengawas.ganti', [
                $data['kegiatan'],
                $data['jadwal'],
                $data['ruang'],
            ]), [
                'peran_pengawas' => 'utama',
                'pegawai_pengganti_id' => $pengawasPengganti->id,
                'alasan' => 'Pengawas utama sakit pada hari pelaksanaan ujian.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('riwayat_pergantian_pengawas_ujian', [
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'peran_pengawas' => 'utama',
            'pegawai_lama_id' => $pengawas->id,
            'pegawai_baru_id' => $pengawasPengganti->id,
            'alasan' => 'Pengawas utama sakit pada hari pelaksanaan ujian.',
            'diganti_oleh_pengguna_id' => $data['admin']->id,
        ]);
        $this->assertDatabaseHas('pengawas_ruang_ujian_terpusat', [
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'pengawas_utama_pegawai_id' => $pengawasPengganti->id,
        ]);
        $this->assertDatabaseHas('ruang_ujian_cbt', [
            'id' => $ruangOperasional->id,
            'pengawas_utama_pegawai_id' => $pengawasPengganti->id,
        ]);
        $this->assertDatabaseHas('notifikasi_pengguna', [
            'pengguna_id' => $akunPengganti->id,
            'jenis' => 'penting',
            'judul' => 'Tugas sebagai pengawas pengganti',
            'tautan' => route('tugas-pengawas-ujian.index', absolute: false),
        ]);
        $this->assertDatabaseHas('notifikasi_pengguna', [
            'pengguna_id' => $akunPengawas->id,
            'jenis' => 'informasi',
            'judul' => 'Tugas pengawas telah dialihkan',
        ]);

        $this->actingAs($akunPengawas)
            ->get(route('tugas-pengawas-ujian.show', $ruangOperasional))
            ->assertForbidden();
        $this->actingAs($akunPengganti)
            ->get(route('tugas-pengawas-ujian.show', $ruangOperasional))
            ->assertOk()
            ->assertSeeText('Guru Pengawas Pengganti');
        $pesertaDitahan->refresh()->update([
            'status' => 'terblokir',
            'ditahan_mode_aman_pada' => now(),
        ]);
        $this->actingAs($akunPengawas)
            ->post($ruteBukaModeAman, ['alasan_pembukaan' => 'Pengawas lama tidak lagi bertugas.'])
            ->assertForbidden();
        $this->actingAs($akunPengawas)
            ->get($ruteRiwayatModeAman)
            ->assertForbidden();
        $this->actingAs($akunPengganti)
            ->get($ruteRiwayatModeAman)
            ->assertOk()
            ->assertSeeText('Buka kembali ujian');
        $this->actingAs($akunPengganti)
            ->post($ruteBukaModeAman, ['alasan_pembukaan' => 'Sudah diperiksa oleh pengawas pengganti.'])
            ->assertRedirect($ruteRiwayatModeAman);
        $this->assertSame($akunPengganti->id, $pesertaDitahan->fresh()->dibuka_mode_aman_oleh_pengguna_id);
        $this->assertSame(2, $pesertaDitahan->aktivitasKeamananUjianCbt()->where('jenis', 'buka_mode_aman')->count());
        $this->assertDatabaseHas('aktivitas_keamanan_ujian_cbt', [
            'peserta_ujian_cbt_id' => $pesertaDitahan->id,
            'jenis' => 'buka_mode_aman',
            'oleh_pengguna_id' => $akunPengganti->id,
            'catatan' => 'Sudah diperiksa oleh pengawas pengganti.',
        ]);
        $this->actingAs($data['admin'])
            ->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
            ->assertOk()
            ->assertSeeText('Ganti pengawas mendadak')
            ->assertSeeText('Pengawas utama sakit pada hari pelaksanaan ujian.')
            ->assertSeeText('Guru Pengawas Ruang → Guru Pengawas Pengganti');
    }

    public function test_tugas_pengawas_berpindah_ke_riwayat_setelah_ujian_dan_bukti_selesai(): void
    {
        $data = $this->buatFondasi();
        $paket = UjianCbt::create([
            'alur' => 'terpusat',
            'jenis_ujian_cbt_id' => $data['kegiatan']->jenis_ujian_cbt_id,
            'tahun_pelajaran_id' => $data['tahun']->id,
            'mata_pelajaran_id' => $data['mapel']->id,
            'kode' => 'UT-RIWAYAT-PENGAWAS',
            'nama' => 'STS Matematika Tingkat 7',
            'semester' => 'ganjil',
            'tingkat' => 7,
            'tanggal_mulai' => '2026-09-15 07:30:00',
            'tanggal_selesai' => '2026-09-15 09:00:00',
            'durasi_menit' => 90,
            'jumlah_soal' => 0,
            'status' => 'terjadwal',
        ]);
        $data['jadwal']->update(['ujian_cbt_id' => $paket->id, 'status' => 'siap']);
        PengawasRuangUjianTerpusat::create([
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
            'ditugaskan_oleh_pengguna_id' => $data['admin']->id,
        ]);
        $ruang = RuangUjianCbt::create([
            'ujian_cbt_id' => $paket->id,
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'kode' => 'R01',
            'nama' => 'Ruang 1',
            'kapasitas' => 20,
            'status' => 'siap',
            'status_bukti' => 'menunggu_pemeriksaan',
        ]);

        try {
            Carbon::setTestNow('2026-09-15 08:30:00');
            $this->actingAs($data['akun_guru'])
                ->get(route('tugas-pengawas-ujian.index'))
                ->assertOk()
                ->assertViewHas('tugas', fn ($items) => $items->count() === 1)
                ->assertViewHas('ringkasan', fn ($nilai) => $nilai['perlu'] === 1 && $nilai['riwayat'] === 0);

            Carbon::setTestNow('2026-09-15 09:05:00');
            $this->get(route('tugas-pengawas-ujian.index'))
                ->assertOk()
                ->assertViewHas('tugas', fn ($items) => $items->isEmpty())
                ->assertViewHas('ringkasan', fn ($nilai) => $nilai['perlu'] === 0 && $nilai['riwayat'] === 1)
                ->assertSeeText('Lihat riwayat tugas');
            $this->get(route('tugas-pengawas-ujian.index', ['tab' => 'riwayat']))
                ->assertOk()
                ->assertViewHas('tugas', fn ($items) => $items->count() === 1)
                ->assertSeeText('Menunggu pemeriksaan')
                ->assertSeeText('Lihat tugas');

            $ruang->update(['status_bukti' => 'perlu_diulang']);
            $this->get(route('tugas-pengawas-ujian.index'))
                ->assertOk()
                ->assertViewHas('tugas', fn ($items) => $items->count() === 1)
                ->assertViewHas('ringkasan', fn ($nilai) => $nilai['perlu_bukti'] === 1 && $nilai['riwayat'] === 0);

            $ruang->update(['status_bukti' => 'valid']);
            $this->get(route('tugas-pengawas-ujian.index', ['tab' => 'riwayat']))
                ->assertOk()
                ->assertViewHas('tugas', fn ($items) => $items->count() === 1)
                ->assertSeeText('Lengkap dan valid');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pengawas_seluruh_ruang_dapat_disimpan_sekaligus_secara_atomic(): void
    {
        $data = $this->buatFondasi();
        $kelompok = $data['kegiatan']->kelompokPesertaKegiatanUjianCbt()
            ->where('tingkat', 7)
            ->firstOrFail();
        $ruangKedua = RuangKegiatanUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
            'kode' => 'R02',
            'nama' => 'Ruang 2',
            'lokasi' => 'Lantai 1',
            'kapasitas' => 20,
            'urutan' => 2,
            'aktif' => true,
        ]);
        $kelompok->ruangKegiatanUjianCbt()->attach($ruangKedua->id, ['urutan' => 2]);

        $pengawasKedua = Pegawai::create([
            'nama_lengkap' => 'Guru Pengawas Kedua',
            'nip' => '198811112020121004',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);
        $akunPengawasKedua = Pengguna::create([
            'pegawai_id' => $pengawasKedua->id,
            'nama' => $pengawasKedua->nama_lengkap,
            'username' => $pengawasKedua->nip,
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'pegawai',
            'aktif' => true,
            'akun_sistem' => false,
        ]);
        $route = route('ujian-terpusat.pengawas.massal', [$data['kegiatan'], $data['jadwal']]);

        $this->actingAs($data['admin'])
            ->put($route, [
                'jadwal_form_id' => $data['jadwal']->id,
                'ruang' => [
                    $data['ruang']->id => ['pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id],
                    $ruangKedua->id => ['pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id],
                ],
            ])
            ->assertSessionHasErrors("ruang.{$ruangKedua->id}.pengawas_utama_pegawai_id");
        $this->assertDatabaseCount('pengawas_ruang_ujian_terpusat', 0);

        $respons = $this->put($route, [
            'jadwal_form_id' => $data['jadwal']->id,
            'ruang' => [
                $data['ruang']->id => [
                    'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
                    'catatan' => 'Koordinator ruang pertama.',
                ],
                $ruangKedua->id => [
                    'pengawas_utama_pegawai_id' => $pengawasKedua->id,
                    'catatan' => 'Koordinator ruang kedua.',
                ],
            ],
        ]);
        $respons->assertRedirect(
            route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan'])
            .'#pengawas-jadwal-'.$data['jadwal']->id,
        )->assertSessionHas('pengawas_jadwal_terbuka', $data['jadwal']->id);

        $this->assertDatabaseHas('pengawas_ruang_ujian_terpusat', [
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
            'catatan' => 'Koordinator ruang pertama.',
        ]);
        $this->assertDatabaseHas('pengawas_ruang_ujian_terpusat', [
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $ruangKedua->id,
            'pengawas_utama_pegawai_id' => $pengawasKedua->id,
            'catatan' => 'Koordinator ruang kedua.',
        ]);
        $this->assertDatabaseHas('notifikasi_pengguna', [
            'pengguna_id' => $akunPengawasKedua->id,
            'judul' => 'Tugas pengawas ujian baru',
        ]);

        $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
            ->assertOk()
            ->assertSeeText('2 dari 2 siap')
            ->assertSeeText('Simpan semua penugasan')
            ->assertSee('data-auto-focus="true"', false);

        $this->put($route, [
            'jadwal_form_id' => $data['jadwal']->id,
            'only_room' => $data['ruang']->id,
            'ruang' => [
                $data['ruang']->id => ['pengawas_utama_pegawai_id' => $pengawasKedua->id],
            ],
        ])->assertSessionHasErrors("ruang.{$data['ruang']->id}.pengawas_utama_pegawai_id");
        $this->assertDatabaseHas('pengawas_ruang_ujian_terpusat', [
            'jadwal_ujian_cbt_id' => $data['jadwal']->id,
            'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
            'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
        ]);
    }

    public function test_perubahan_jadwal_memperbarui_paket_sebelum_ujian_dan_dikunci_setelah_mulai(): void
    {
        $data = $this->buatFondasi();
        $soal = SoalCbt::create([
            'tahun_pelajaran_id' => $data['tahun']->id,
            'mata_pelajaran_id' => $data['mapel']->id,
            'tingkat' => 7,
            'kode' => 'SOAL-SINKRON-JADWAL',
            'jenis_soal' => 'pilihan_ganda',
            'tingkat_kesulitan' => 'mudah',
            'kategori' => 'lots',
            'pertanyaan' => 'Hasil dari 1 + 1 adalah ....',
            'opsi' => ['pilihan' => ['A' => '1', 'B' => '2']],
            'kunci_jawaban' => ['jawaban' => 'B'],
            'skor_maksimal' => 1,
            'status' => 'siap',
            'aktif' => true,
        ]);

        $this->actingAs($data['admin'])
            ->put(route('paket-soal-terpusat.update', $data['jadwal']), [
                'aksi' => 'terbitkan',
                'soal' => [$soal->id => ['dipilih' => '1']],
            ])
            ->assertRedirect();

        $paket = $data['jadwal']->fresh()->ujianCbt;
        $paketId = $paket->id;
        $token = $paket->token;

        $this->actingAs($data['admin'])
            ->put(route('ujian-terpusat.jadwal.update', [$data['kegiatan'], $data['jadwal']]), [
                'tanggal' => '2026-09-16',
                'mata_pelajaran_id' => $data['mapel']->id,
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '10:00',
                'keterangan' => 'Jadwal diperbarui sebelum ujian',
            ])
            ->assertRedirect();

        $paket->refresh();
        $sesiOperasional = $paket->sesiUjianCbt()->firstOrFail();
        $this->assertSame($paketId, $paket->id);
        $this->assertSame($token, $paket->token);
        $this->assertSame('2026-09-16 08:00', $paket->tanggal_mulai?->format('Y-m-d H:i'));
        $this->assertSame('2026-09-16 10:00', $paket->tanggal_selesai?->format('Y-m-d H:i'));
        $this->assertSame(120, $paket->durasi_menit);
        $this->assertSame(1, $paket->soalUjianCbt()->count());
        $this->assertSame('2026-09-16 08:00', $sesiOperasional->waktu_mulai?->format('Y-m-d H:i'));
        $this->assertSame('2026-09-16 10:00', $sesiOperasional->waktu_selesai?->format('Y-m-d H:i'));

        $peserta = $paket->pesertaUjianCbt()->firstOrFail();
        $peserta->update([
            'status' => 'sedang_mengerjakan',
            'waktu_mulai' => '2026-09-16 08:05:00',
        ]);

        $this->actingAs($data['admin'])
            ->from(route('ujian-terpusat.pelaksanaan.index', [$data['kegiatan'], 'tahap' => 7]))
            ->put(route('ujian-terpusat.jadwal.update', [$data['kegiatan'], $data['jadwal']]), [
                'tanggal' => '2026-09-16',
                'mata_pelajaran_id' => $data['mapel']->id,
                'waktu_mulai' => '08:15',
                'waktu_selesai' => '10:15',
            ])
            ->assertSessionHasErrors('jadwal');

        $paket->refresh();
        $this->assertSame('2026-09-16 08:00', $paket->tanggal_mulai?->format('Y-m-d H:i'));
        $this->assertSame('2026-09-16 10:00', $paket->tanggal_selesai?->format('Y-m-d H:i'));
    }

    public function test_penilaian_pgk_mengikuti_kegiatan_dan_dikunci_setelah_mulai(): void
    {
        $data = $this->buatFondasi();
        $kegiatan = $data['kegiatan'];
        $payload = $kegiatan->only(['jenis_ujian_cbt_id', 'tahun_pelajaran_id', 'nama', 'semester', 'status']);
        $payload += ['tanggal_mulai' => '2026-09-15', 'tanggal_selesai' => '2026-09-20'];
        $this->assertSame('dikotomi', $kegiatan->fresh()->penilaian_pgk);
        $this->actingAs($data['akun_guru'])->put(route('ujian-terpusat.update', $kegiatan), [...$payload, 'penilaian_pgk' => 'parsial'])->assertForbidden();
        $this->actingAs($data['admin'])->put(route('ujian-terpusat.update', $kegiatan), [...$payload, 'penilaian_pgk' => 'invalid'])->assertSessionHasErrors('penilaian_pgk');
        $soal = SoalCbt::create([
            'mata_pelajaran_id' => $data['mapel']->id, 'tahun_pelajaran_id' => $data['tahun']->id,
            'tingkat' => 7, 'kode' => 'PGK-MODE', 'jenis_soal' => 'pilihan_ganda_kompleks',
            'tingkat_kesulitan' => 'sulit', 'kategori' => 'mots', 'pertanyaan' => 'Pilih yang benar',
            'opsi' => ['pilihan' => ['A' => 'Satu', 'B' => 'Dua', 'C' => 'Tiga', 'D' => 'Empat']],
            'kunci_jawaban' => ['jawaban' => ['A', 'C']], 'skor_maksimal' => 3, 'status' => 'siap', 'aktif' => true,
        ]);
        $this->put(route('paket-soal-terpusat.update', $data['jadwal']), [
            'aksi' => 'terbitkan', 'soal' => [$soal->id => ['dipilih' => '1', 'bobot' => 3]],
        ])->assertRedirect();
        $paket = $data['jadwal']->fresh()->ujianCbt;
        $peserta = $paket->pesertaUjianCbt()->firstOrFail();
        $relasi = $paket->soalUjianCbt()->firstOrFail();
        foreach (['dikotomi', 'parsial'] as $mode) {
            $this->put(route('ujian-terpusat.update', $kegiatan), [...$payload, 'penilaian_pgk' => $mode])->assertSessionHasNoErrors()->assertRedirect();
            foreach ([[['A', 'C'], 3], [['A'], 1.5], [['A', 'C', 'D'], 1.5], [['A', 'B'], 0], [['B', 'D'], 0], [[], 0], [['A', 'A'], 1.5]] as [$pilihan, $skorParsial]) {
                $jawaban = JawabanPesertaUjianCbt::updateOrCreate([
                    'peserta_ujian_cbt_id' => $peserta->id, 'soal_ujian_cbt_id' => $relasi->id,
                ], ['soal_cbt_id' => $soal->id, 'jawaban' => $pilihan]);
                app(KoreksiOtomatisCbtService::class)->koreksiPeserta($peserta);
                $expected = $mode === 'parsial' ? $skorParsial : ($pilihan === ['A', 'C'] ? 3 : 0);
                $this->assertEquals($expected, (float) $jawaban->fresh()->skor);
            }
        }
        $peserta->update(['waktu_mulai' => now(), 'status' => 'sedang_mengerjakan']);
        $this->assertNotNull($kegiatan->fresh()->penilaian_pgk_dikunci_pada);
        $peserta->update(['waktu_mulai' => null, 'status' => 'aktif']);
        $this->put(route('ujian-terpusat.update', $kegiatan), [...$payload, 'penilaian_pgk' => 'dikotomi'])->assertSessionHasErrors('penilaian_pgk');
        $this->assertSame('parsial', $kegiatan->fresh()->penilaian_pgk);
        $this->put(route('ujian-terpusat.update', $kegiatan), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('parsial', $kegiatan->fresh()->penilaian_pgk);
        $this->get(route('ujian-terpusat.edit', $kegiatan))->assertOk()->assertSee('Pengaturan dikunci');
        $this->actingAs($data['akun_guru'])->get(route('paket-soal-terpusat.show', $data['jadwal']))->assertOk()->assertSee('Parsial - benar dikurangi salah');
    }

    public function test_pengawas_tidak_dapat_ditugaskan_pada_jadwal_yang_bertumpang_tindih(): void
    {
        $data = $this->buatFondasi();
        $ruangKedua = RuangKegiatanUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
            'kode' => 'R02',
            'nama' => 'Ruang 2',
            'lokasi' => 'Lantai 1',
            'kapasitas' => 20,
            'urutan' => 2,
            'aktif' => true,
        ]);
        $kelasDelapan = Kelas::create([
            'tahun_pelajaran_id' => $data['tahun']->id,
            'nama' => 'VIII.A',
            'tingkat' => 8,
            'kapasitas' => 32,
            'aktif' => true,
        ]);
        $siswa = Siswa::create([
            'nama_lengkap' => 'Siswa Tingkat Delapan',
            'nis' => '28001',
            'nisn' => '0130008001',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        AnggotaKelas::create([
            'tahun_pelajaran_id' => $data['tahun']->id,
            'kelas_id' => $kelasDelapan->id,
            'siswa_id' => $siswa->id,
            'nomor_absen' => 1,
            'status_keanggotaan' => 'aktif',
        ]);
        app(BagiPesertaUjianTerpusat::class)->bagi(
            $data['kegiatan'],
            8,
            $data['sesi']->id,
            [$kelasDelapan->id],
            [$ruangKedua->id],
            $data['admin'],
        );
        $jadwalKedua = JadwalUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
            'sesi_kegiatan_ujian_cbt_id' => $data['sesi']->id,
            'mata_pelajaran_id' => $data['mapel']->id,
            'tanggal' => '2026-09-15',
            'waktu_mulai' => '08:30',
            'waktu_selesai' => '10:00',
            'label_sesi' => 'Sesi Pagi',
            'tingkat' => 8,
            'urutan' => 2,
            'status' => 'draft',
        ]);
        $jadwalKedua->kelas()->sync([$kelasDelapan->id]);
        $pengawas = Pegawai::create([
            'nama_lengkap' => 'Guru Pengawas Rangkap',
            'nip' => '198811112020129999',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);

        $this->actingAs($data['admin'])
            ->put(route('ujian-terpusat.pengawas.update', [
                $data['kegiatan'],
                $data['jadwal'],
                $data['ruang'],
            ]), ['pengawas_utama_pegawai_id' => $pengawas->id])
            ->assertRedirect();

        $this->actingAs($data['admin'])
            ->from(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
            ->put(route('ujian-terpusat.pengawas.update', [
                $data['kegiatan'],
                $jadwalKedua,
                $ruangKedua,
            ]), ['pengawas_utama_pegawai_id' => $pengawas->id])
            ->assertSessionHasErrors('pengawas_utama_pegawai_id');

        $jadwalKedua->update([
            'waktu_mulai' => '09:00',
            'waktu_selesai' => '10:30',
        ]);
        $this->actingAs($data['admin'])
            ->put(route('ujian-terpusat.pengawas.update', [
                $data['kegiatan'],
                $jadwalKedua,
                $ruangKedua,
            ]), ['pengawas_utama_pegawai_id' => $pengawas->id])
            ->assertRedirect();

        $this->assertDatabaseHas('pengawas_ruang_ujian_terpusat', [
            'jadwal_ujian_cbt_id' => $jadwalKedua->id,
            'ruang_kegiatan_ujian_cbt_id' => $ruangKedua->id,
            'pengawas_utama_pegawai_id' => $pengawas->id,
        ]);
    }

    public function test_paket_simulasi_memiliki_dua_soal_per_jenis_dan_tidak_masuk_nilai(): void
    {
        Storage::fake('public');
        $data = $this->buatFondasi();
        $this->actingAs($data['admin']);
        $this->get(route('simulasi-cbt.index'))->assertOk()->assertSee('Simulasi CBT')->assertSee('Soal 12')->assertDontSee('Kenali Jenis Soal');
        $this->put(route('paket-soal-terpusat.update', $data['jadwal']), ['aksi' => 'terbitkan', 'gunakan_paket_simulasi' => true])->assertStatus(422);
        $data['kegiatan']->update(['jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'SIMULASI_CBT')->value('id')]);
        foreach (range(1, 2) as $_) {
            $this->put(route('paket-soal-terpusat.update', $data['jadwal']), ['aksi' => 'terbitkan', 'gunakan_paket_simulasi' => true, 'acak_soal' => false, 'acak_jawaban' => false])->assertSessionHasNoErrors()->assertRedirect();
        }
        $paket = $data['jadwal']->fresh()->ujianCbt;
        $this->assertSame('Simulasi CBT', $paket->nama);
        $this->assertSame(20, $paket->durasi_menit);
        $this->assertSame(12, $paket->soalUjianCbt()->count());
        $this->assertDatabaseCount('soal_cbt', 12);
        $this->assertDatabaseCount('komponen_nilai', 0);
        $this->assertDatabaseCount('nilai_siswa', 0);
        Storage::disk('public')->assertExists('cbt/simulasi/lingkungan-sekolah.jpg');
        $jumlah = $paket->soalUjianCbt()->with('soalCbt')->get()->groupBy('soalCbt.jenis_soal')->map->count();
        $this->assertCount(6, $jumlah);
        $this->assertSame([2], $jumlah->unique()->values()->all());
        $peserta = $paket->pesertaUjianCbt()->firstOrFail();
        $data['jadwal']->update([
            'tanggal' => today()->toDateString(),
            'waktu_mulai' => now()->subMinutes(5)->format('H:i'),
            'waktu_selesai' => now()->addMinutes(30)->format('H:i'),
        ]);
        $paket->update([
            'tanggal_mulai' => now()->subMinutes(5),
            'tanggal_selesai' => now()->addMinutes(30),
            'status' => 'berlangsung',
        ]);
        $peserta->sesiUjianCbt()->update([
            'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => now()->addMinutes(30),
            'status' => 'aktif',
        ]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $paket->token);
        $this->actingAs($data['admin'])
            ->get(route('paket-soal-terpusat.show', $data['jadwal']))
            ->assertOk()
            ->assertSeeText('Token otomatis')
            ->assertSeeText($paket->token);
        $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
            ->assertOk()
            ->assertSeeText('Token ujian')
            ->assertSeeText($paket->token);
        $this->actingAs($data['akun_siswa'])
            ->get(route('ujian-saya.index'))
            ->assertOk()
            ->assertSeeText('Token dari pengawas')
            ->assertSee('name="token"', false);
        $this->actingAs($data['akun_siswa'])
            ->post(route('ujian-saya.masuk', $peserta), ['token' => 'SALAH'])
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('cbt_peserta_ujian_id');
        $this->post(route('ujian-saya.masuk', $peserta), ['token' => $paket->token])
            ->assertRedirect(route('cbt.ujian.show'))
            ->assertSessionHas('cbt_peserta_ujian_id', $peserta->id);
        $this->post(route('cbt.ujian.mulai'))
            ->assertRedirect(route('cbt.ujian.kerjakan'));
        $this->get(route('cbt.ujian.kerjakan'))
            ->assertOk()
            ->assertSeeText('Pilihan Ganda')
            ->assertSeeText('Pilihan Ganda Kompleks')
            ->assertSeeText('Benar-Salah')
            ->assertSeeText('Menjodohkan')
            ->assertSeeText('Isian Singkat')
            ->assertSeeText('Numerik')
            ->assertSeeText('Lingkungan sekolah yang perlu dijaga bersama.')
            ->assertSeeText('Menyiram tanaman')
            ->assertSeeText('Buku di rak kelas');
        foreach ($paket->soalUjianCbt()->with('soalCbt')->get() as $relasi) {
            $kunci = $relasi->soalCbt->kunci_jawaban['jawaban'];
            $jawaban = is_array($kunci) ? $kunci : [trim(explode('|', $kunci)[0])];
            JawabanPesertaUjianCbt::create(['peserta_ujian_cbt_id' => $peserta->id, 'soal_ujian_cbt_id' => $relasi->id, 'soal_cbt_id' => $relasi->soal_cbt_id, 'jawaban' => $jawaban]);
        }
        $hasil = app(KoreksiOtomatisCbtService::class)->koreksiPeserta($peserta);
        $this->assertEquals(12, $hasil['skor_total']);
        $this->assertEquals(12, $hasil['benar']);
        if (getenv('CBT_PHONE_FIXTURE')) {
            $soalUjian = $paket->soalUjianCbt()->with('soalCbt')->orderBy('nomor_urut')->get();
            $jawabanTersimpan = collect();
            $pilihanJawaban = $soalUjian->mapWithKeys(fn ($relasi) => [$relasi->id => app(PengacakPenyajianCbt::class)->pilihanJawaban($paket, $peserta, $relasi)]);
            $sisaDetik = 1200;
            $kelayakanPenyelesaian = app(KelayakanPenyelesaianUjianCbtService::class);
            $statusJawaban = $soalUjian->mapWithKeys(fn ($relasi) => [
                $relasi->id => $kelayakanPenyelesaian->statusJawaban($relasi, null),
            ]);
            $kelayakanSelesai = $kelayakanPenyelesaian->ringkasan($peserta, $soalUjian, $sisaDetik);
            session()->forget('berhasil');
            file_put_contents(storage_path('logs/cbt-phone-audit.html'), view('cbt.kerjakan', compact('peserta', 'soalUjian', 'jawabanTersimpan', 'pilihanJawaban', 'statusJawaban', 'sisaDetik', 'kelayakanSelesai'))->render());
        }
        $this->actingAs($data['akun_siswa'])->get(route('ujian-saya.index'))->assertOk()->assertSee('Simulasi CBT');
        $this->get(route('simulasi-cbt.index'))->assertForbidden();
        $this->expectException(ValidationException::class);
        app(TerapkanNilaiCbtService::class)->terapkan($paket, $data['admin']->id);
    }

    public function test_panitia_dapat_menjadwalkan_susulan_dan_siswa_mengerjakan_paket_utama(): void
    {
        Carbon::setTestNow('2026-09-22 08:00:00');

        try {
            $data = $this->buatFondasi();
            $soal = SoalCbt::create([
                'tahun_pelajaran_id' => $data['tahun']->id,
                'mata_pelajaran_id' => $data['mapel']->id,
                'tingkat' => 7,
                'kode' => 'SOAL-SUSULAN-001',
                'jenis_soal' => 'pilihan_ganda',
                'tingkat_kesulitan' => 'mudah',
                'kategori' => 'lots',
                'pertanyaan' => 'Hasil dari 1 + 1 adalah ....',
                'opsi' => ['pilihan' => ['A' => '1', 'B' => '2']],
                'kunci_jawaban' => ['jawaban' => 'B'],
                'skor_maksimal' => 1,
                'status' => 'siap',
                'aktif' => true,
            ]);

            $this->actingAs($data['admin'])
                ->put(route('paket-soal-terpusat.update', $data['jadwal']), [
                    'aksi' => 'terbitkan',
                    'soal' => [$soal->id => ['dipilih' => '1', 'bobot' => 1]],
                ])
                ->assertRedirect();

            $jadwal = $data['jadwal']->fresh();
            $paket = $jadwal->ujianCbt;
            $peserta = $paket->pesertaUjianCbt()
                ->where('anggota_kelas_id', $data['anggota'][0]->id)
                ->firstOrFail();
            $peserta->update(['status_kehadiran_ujian' => 'sakit']);
            $paket->pesertaUjianCbt()
                ->whereKeyNot($peserta->id)
                ->update(['status_kehadiran_ujian' => 'alfa']);
            $paket->update(['status' => 'selesai']);

            $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
                ->assertOk()
                ->assertSeeText('Ketidakhadiran & ujian susulan')
                ->assertSeeText('Alya')
                ->assertSeeText('Sakit');

            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), [
                'peserta_ids' => [$peserta->id],
                'susulan_mulai' => '2026-09-22 08:30:00',
                'susulan_selesai' => '2026-09-22 09:30:00',
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
                'catatan_susulan' => 'Surat keterangan sakit sudah diterima.',
            ])->assertSessionHasNoErrors()->assertRedirect();

            $peserta->refresh();
            $this->assertSame('dijadwalkan', $peserta->status_susulan);
            $this->assertNotNull($peserta->kelompok_susulan);
            $this->assertSame('sakit', $peserta->status_kehadiran_ujian);
            $this->assertSame('Ruang 1', $peserta->ruang_susulan);
            $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $peserta->token_susulan);
            $this->assertDatabaseHas('notifikasi_pengguna', [
                'pengguna_id' => $data['akun_siswa']->id,
                'judul' => 'Jadwal ujian susulan',
            ]);
            $this->assertDatabaseHas('notifikasi_pengguna', [
                'pengguna_id' => $data['akun_guru']->id,
                'judul' => 'Tugas pengawas ujian susulan',
                'tautan' => parse_url(route('tugas-pengawas-ujian.susulan.show', $peserta->kelompok_susulan), PHP_URL_PATH),
            ]);

            $this->actingAs($data['akun_guru'])
                ->get(route('tugas-pengawas-ujian.index'))
                ->assertOk()
                ->assertSeeText('Tugas ujian susulan')
                ->assertSeeText('Ruang 1')
                ->assertSeeText('Buka tugas susulan');
            $this->get(route('tugas-pengawas-ujian.susulan.show', $peserta->kelompok_susulan))
                ->assertOk()
                ->assertSeeText('Tugas Pengawas Susulan')
                ->assertSeeText('Token ujian susulan')
                ->assertSeeText($peserta->token_susulan)
                ->assertSeeText('Alya')
                ->assertSeeText('Ketidakhadiran awal')
                ->assertSeeText('Jawaban tersimpan');
            $this->actingAs($data['akun_siswa'])
                ->get(route('tugas-pengawas-ujian.susulan.show', $peserta->kelompok_susulan))
                ->assertForbidden();
            $this->actingAs($data['admin'])
                ->get(route('tugas-pengawas-ujian.susulan.show', $peserta->kelompok_susulan))
                ->assertOk();

            $kesiapanSebelum = app(FinalisasiHasilUjianTerpusatService::class)
                ->ringkasan($data['admin'], $paket->fresh());
            $this->assertTrue($kesiapanSebelum['siap_difinalisasi']);
            $this->assertSame(0, $kesiapanSebelum['kesiapan']['peserta_belum_selesai']);
            $this->assertSame(1, $kesiapanSebelum['kesiapan']['peserta_susulan_tertunda']);

            $this->actingAs($data['akun_siswa'])
                ->get(route('ujian-saya.index'))
                ->assertOk()
                ->assertSeeText('Ujian susulan')
                ->assertSeeText('Susulan terjadwal')
                ->assertSeeText('Ruang 1')
                ->assertSeeText('Nilai susulan akan masuk ke komponen nilai ujian yang sama.');

            Carbon::setTestNow('2026-09-22 08:45:00');
            $this->post(route('ujian-saya.masuk', $peserta), ['token' => $paket->token])
                ->assertSessionHasErrors('token');
            $this->post(route('ujian-saya.masuk', $peserta), ['token' => $peserta->token_susulan])
                ->assertRedirect(route('cbt.ujian.show'));
            $this->post(route('cbt.ujian.mulai'))
                ->assertRedirect(route('cbt.ujian.kerjakan'));

            $relasiSoal = $paket->soalUjianCbt()->firstOrFail();
            Carbon::setTestNow('2026-09-22 09:15:00');
            $this->post(route('cbt.ujian.simpan'), [
                'jawaban' => [$relasiSoal->id => ['B']],
                'aksi' => 'selesai',
            ])->assertRedirect(route('cbt.ujian.selesai'));

            $peserta->refresh();
            $this->assertSame('selesai', $peserta->status);
            $this->assertSame('selesai', $peserta->status_susulan);
            $this->assertSame('sakit', $peserta->status_kehadiran_ujian);
            $this->assertSame($paket->id, $peserta->ujian_cbt_id);
            $this->actingAs($data['akun_guru'])
                ->get(route('tugas-pengawas-ujian.index'))
                ->assertOk()
                ->assertViewHas('tugasSusulan', fn ($items) => $items->isEmpty());
            $this->get(route('tugas-pengawas-ujian.index', ['tab' => 'riwayat']))
                ->assertOk()
                ->assertViewHas('tugasSusulan', fn ($items) => $items->count() === 1)
                ->assertSeeText('Lihat tugas susulan');
            $this->actingAs($data['akun_guru'])
                ->get(route('tugas-pengawas-ujian.susulan.show', $peserta->kelompok_susulan))
                ->assertOk()
                ->assertSeeText('Selesai')
                ->assertSeeText('1 / 1');
            $kesiapanSesudah = app(FinalisasiHasilUjianTerpusatService::class)
                ->ringkasan($data['admin'], $paket->fresh());
            $this->assertTrue($kesiapanSesudah['siap_difinalisasi']);
            $this->assertSame(2, $kesiapanSesudah['kesiapan']['peserta_tidak_hadir']);

            $hasilPenerapan = app(TerapkanNilaiCbtService::class)
                ->terapkan($paket->fresh(), $data['admin']->id);
            $this->assertSame(1, $hasilPenerapan['ringkasan']['diterapkan']);
            $this->assertEquals(100, (float) $peserta->fresh()->nilaiSiswa?->nilai);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_panitia_dapat_menambahkan_calon_susulan_manual_yang_belum_memulai(): void
    {
        Carbon::setTestNow('2026-09-15 06:30:00');

        try {
            $data = $this->buatFondasi();
            $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-SUSULAN-MANUAL-001');
            $paket = $jadwal->ujianCbt;
            $peserta = $paket->pesertaUjianCbt()
                ->where('anggota_kelas_id', $data['anggota'][0]->id)
                ->firstOrFail();
            $pesertaSudahMulai = $paket->pesertaUjianCbt()
                ->where('anggota_kelas_id', $data['anggota'][1]->id)
                ->firstOrFail();

            $this->actingAs($data['admin'])
                ->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
                ->assertOk()
                ->assertSeeText('Tambahkan calon secara manual')
                ->assertSeeText('Alya');

            $this->post(route('ujian-terpusat.susulan.calon-manual', [$data['kegiatan'], $jadwal]), [
                'peserta_manual_ids' => [$peserta->id],
                'alasan_manual' => 'izin',
                'catatan_manual' => 'Disetujui panitia untuk mengikuti susulan.',
            ])->assertSessionHasNoErrors()
                ->assertSessionHas('berhasil')
                ->assertRedirect();

            $peserta->refresh();
            $this->assertSame('izin', $peserta->status_kehadiran_ujian);
            $this->assertSame('menunggu_jadwal', $peserta->status_susulan);
            $this->assertStringContainsString('Disetujui panitia', (string) $peserta->catatan_kehadiran_ujian);
            $this->assertStringContainsString('Ditambahkan manual', (string) $peserta->catatan_kehadiran_ujian);

            $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
                ->assertOk()
                ->assertSeeText('1 belum dijadwalkan')
                ->assertSeeText('Menunggu jadwal susulan');

            $pesertaSudahMulai->update([
                'status' => 'sedang_mengerjakan',
                'waktu_mulai' => now(),
            ]);

            $this->post(route('ujian-terpusat.susulan.calon-manual', [$data['kegiatan'], $jadwal]), [
                'peserta_manual_ids' => [$pesertaSudahMulai->id],
                'alasan_manual' => 'gangguan_perangkat',
            ])->assertSessionHasErrors('peserta_manual_ids');

            $this->assertNull($pesertaSudahMulai->fresh()->status_susulan);

            $relasiSoal = $paket->soalUjianCbt()->firstOrFail();
            $pesertaSudahMulai->update([
                'status' => 'selesai',
                'status_kehadiran_ujian' => 'hadir',
                'waktu_selesai' => now(),
                'menit_tersisa' => 0,
                'selesai_otomatis_pada' => now(),
                'cara_selesai' => 'waktu_habis',
            ]);
            JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $pesertaSudahMulai->id,
                'soal_ujian_cbt_id' => $relasiSoal->id,
                'soal_cbt_id' => $relasiSoal->soal_cbt_id,
                'jawaban' => ['B'],
                'skor' => 1,
                'benar' => true,
                'waktu_dijawab' => now(),
            ]);

            $this->post(route('ujian-terpusat.susulan.calon-manual', [$data['kegiatan'], $jadwal]), [
                'peserta_manual_ids' => [$pesertaSudahMulai->id],
                'alasan_manual' => 'gangguan_perangkat',
                'catatan_manual' => 'HP berhenti merespons saat ujian utama.',
            ])->assertSessionHasNoErrors()
                ->assertRedirect();

            $pesertaSudahMulai->refresh();
            $this->assertSame('hadir', $pesertaSudahMulai->status_kehadiran_ujian);
            $this->assertSame('menunggu_jadwal', $pesertaSudahMulai->status_susulan);

            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), [
                'peserta_ids' => [$pesertaSudahMulai->id],
                'susulan_mulai' => '2026-09-15 09:15:00',
                'susulan_selesai' => '2026-09-15 10:15:00',
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertSessionHasNoErrors()
                ->assertRedirect();

            $pesertaSudahMulai->refresh();
            $this->assertSame('aktif', $pesertaSudahMulai->status);
            $this->assertSame('dijadwalkan', $pesertaSudahMulai->status_susulan);
            $this->assertNull($pesertaSudahMulai->waktu_mulai);
            $this->assertNull($pesertaSudahMulai->cara_selesai);
            $this->assertSame(['B'], $pesertaSudahMulai->jawabanPesertaUjianCbt()->firstOrFail()->jawaban);
            $this->assertNull($pesertaSudahMulai->jawabanPesertaUjianCbt()->firstOrFail()->skor);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_susulan_hanya_untuk_siswa_tidak_hadir_dan_dapat_dibatalkan_sebelum_dimulai(): void
    {
        Carbon::setTestNow('2026-09-22 08:00:00');

        try {
            $data = $this->buatFondasi();
            $soal = SoalCbt::create([
                'tahun_pelajaran_id' => $data['tahun']->id,
                'mata_pelajaran_id' => $data['mapel']->id,
                'tingkat' => 7,
                'kode' => 'SOAL-SUSULAN-002',
                'jenis_soal' => 'pilihan_ganda',
                'tingkat_kesulitan' => 'mudah',
                'kategori' => 'lots',
                'pertanyaan' => 'Bilangan genap adalah ....',
                'opsi' => ['pilihan' => ['A' => '1', 'B' => '2']],
                'kunci_jawaban' => ['jawaban' => 'B'],
                'skor_maksimal' => 1,
                'status' => 'siap',
                'aktif' => true,
            ]);
            $this->actingAs($data['admin'])->put(route('paket-soal-terpusat.update', $data['jadwal']), [
                'aksi' => 'terbitkan',
                'soal' => [$soal->id => ['dipilih' => '1', 'bobot' => 1]],
            ])->assertRedirect();

            $jadwal = $data['jadwal']->fresh();
            $peserta = $jadwal->ujianCbt->pesertaUjianCbt()->orderBy('id')->get();
            $peserta[0]->update(['status_kehadiran_ujian' => 'izin']);
            $peserta[1]->update(['status_kehadiran_ujian' => 'hadir']);
            $payload = [
                'susulan_mulai' => '2026-09-22 10:00:00',
                'susulan_selesai' => '2026-09-22 11:00:00',
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ];

            $this->actingAs($data['akun_guru'])
                ->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payload + [
                    'peserta_ids' => [$peserta[0]->id],
                ])->assertForbidden();

            $this->actingAs($data['admin'])
                ->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payload + [
                    'peserta_ids' => [$peserta[1]->id],
                ])->assertSessionHasErrors('peserta_ids');
            $this->assertNull($peserta[1]->fresh()->status_susulan);

            $peserta[1]->update(['status_kehadiran_ujian' => 'sakit']);
            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payload + [
                'peserta_ids' => $peserta->pluck('id')->all(),
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertSessionHasNoErrors();
            $kelompokSusulan = $peserta[0]->fresh()->kelompok_susulan;
            $this->patch(route('ujian-terpusat.susulan.batalkan', [
                $data['kegiatan'],
                $jadwal,
                $peserta[0],
            ]))->assertSessionHasNoErrors()->assertRedirect();

            $peserta[0]->refresh();
            $this->assertSame('dibatalkan', $peserta[0]->status_susulan);
            $this->assertNull($peserta[0]->token_susulan);
            $this->assertSame('izin', $peserta[0]->status_kehadiran_ujian);
            $peserta[1]->refresh();
            $this->assertSame('dijadwalkan', $peserta[1]->status_susulan);
            $this->assertSame($kelompokSusulan, $peserta[1]->kelompok_susulan);
            $this->assertDatabaseHas('notifikasi_pengguna', [
                'pengguna_id' => $data['akun_guru']->id,
                'judul' => 'Perubahan peserta ujian susulan',
                'tautan' => parse_url(route('tugas-pengawas-ujian.susulan.show', $kelompokSusulan), PHP_URL_PATH),
            ]);

            $this->patch(route('ujian-terpusat.susulan.batalkan', [
                $data['kegiatan'],
                $jadwal,
                $peserta[1],
            ]))->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame('dibatalkan', $peserta[1]->fresh()->status_susulan);
            $this->assertDatabaseHas('notifikasi_pengguna', [
                'pengguna_id' => $data['akun_guru']->id,
                'judul' => 'Jadwal pengawasan susulan dibatalkan',
                'tautan' => parse_url(route('tugas-pengawas-ujian.index'), PHP_URL_PATH),
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_jadwal_susulan_menolak_bentrok_ruang_dan_pengawas_dengan_ujian_utama(): void
    {
        Carbon::setTestNow('2026-09-22 08:00:00');

        try {
            $data = $this->buatFondasi();
            $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-SUSULAN-BENTROK-UTAMA');
            $jadwal->update([
                'tanggal' => '2026-09-22',
                'waktu_mulai' => '10:00',
                'waktu_selesai' => '11:00',
            ]);
            $peserta = $jadwal->ujianCbt->pesertaUjianCbt()->firstOrFail();
            $peserta->update(['status_kehadiran_ujian' => 'sakit']);

            $ruangKedua = RuangKegiatanUjianCbt::create([
                'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
                'kode' => 'R02',
                'nama' => 'Ruang 2',
                'lokasi' => 'Lantai 1',
                'kapasitas' => 20,
                'urutan' => 2,
                'aktif' => true,
            ]);
            $pengawasKedua = Pegawai::create([
                'nama_lengkap' => 'Pengawas Kedua',
                'nip' => '198800012020121002',
                'jenis_kelamin' => 'P',
                'jenis_pegawai' => 'Guru',
                'aktif' => true,
            ]);
            PengawasRuangUjianTerpusat::create([
                'jadwal_ujian_cbt_id' => $jadwal->id,
                'ruang_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
                'ditugaskan_oleh_pengguna_id' => $data['admin']->id,
            ]);

            $payload = [
                'peserta_ids' => [$peserta->id],
                'susulan_mulai' => '2026-09-22 10:15:00',
                'susulan_selesai' => '2026-09-22 11:15:00',
            ];

            $this->actingAs($data['admin'])
                ->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payload + [
                    'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                    'pengawas_susulan_pegawai_id' => $pengawasKedua->id,
                ])
                ->assertSessionHasErrors('ruang_susulan_kegiatan_ujian_cbt_id');

            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payload + [
                'ruang_susulan_kegiatan_ujian_cbt_id' => $ruangKedua->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertSessionHasErrors('pengawas_susulan_pegawai_id');

            $this->assertNull($peserta->fresh()->status_susulan);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_finalisasi_menutup_pengerjaan_kadaluarsa_dan_mengarahkan_peserta_yang_belum_mulai(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');

        try {
            $data = $this->buatFondasi();
            $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-FINALISASI-KADALUARSA');
            $paket = $jadwal->ujianCbt;
            $peserta = $paket->pesertaUjianCbt()->orderBy('id')->get();
            $relasiSoal = $paket->soalUjianCbt()->firstOrFail();

            $peserta[0]->update([
                'status' => 'sedang_mengerjakan',
                'status_kehadiran_ujian' => 'hadir',
                'waktu_mulai' => '2026-09-15 08:00:00',
                'menit_tersisa' => 30,
            ]);
            JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $peserta[0]->id,
                'soal_ujian_cbt_id' => $relasiSoal->id,
                'soal_cbt_id' => $relasiSoal->soal_cbt_id,
                'jawaban' => ['B'],
                'waktu_dijawab' => '2026-09-15 08:15:00',
            ]);

            $this->actingAs($data['admin'])
                ->get(route('ujian-cbt.hasil.index', $paket))
                ->assertOk()
                ->assertSeeText('100,00')
                ->assertSeeText('1 peserta masih menunggu penyelesaian ujian susulan.')
                ->assertSeeText('Kelola ujian susulan');

            $this->assertSame('selesai', $peserta[0]->fresh()->status);
            $this->assertSame('waktu_habis', $peserta[0]->fresh()->cara_selesai);
            $this->assertNotNull($peserta[0]->fresh()->selesai_otomatis_pada);
            $this->assertEquals(1.0, (float) JawabanPesertaUjianCbt::query()
                ->where('peserta_ujian_cbt_id', $peserta[0]->id)
                ->where('soal_ujian_cbt_id', $relasiSoal->id)
                ->value('skor'));

            $this->assertSame('alfa', $peserta[1]->fresh()->status_kehadiran_ujian);
            $this->assertSame('menunggu_jadwal', $peserta[1]->fresh()->status_susulan);
            $this->assertStringContainsString('Otomatis Alfa', (string) $peserta[1]->fresh()->catatan_kehadiran_ujian);

            $ringkasanBelumSiap = app(FinalisasiHasilUjianTerpusatService::class)
                ->ringkasan($data['admin'], $paket->fresh());
            $this->assertTrue($ringkasanBelumSiap['siap_difinalisasi']);
            $this->assertSame(0, $ringkasanBelumSiap['kesiapan']['peserta_dapat_diselesaikan_otomatis']);
            $this->assertSame(1, $ringkasanBelumSiap['kesiapan']['peserta_menunggu_susulan']);
            $this->assertSame(1, $ringkasanBelumSiap['kesiapan']['peserta_susulan_tertunda']);
            $this->assertSame(0, $ringkasanBelumSiap['kesiapan']['peserta_belum_mulai']);

            $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
                ->assertOk()
                ->assertSeeText('1 belum dijadwalkan')
                ->assertSeeText('Alfa')
                ->assertSee('value="'.$peserta[1]->id.'" checked', false);

            $this->patch(route('ujian-cbt.hasil.finalisasi', $paket))
                ->assertRedirect()
                ->assertSessionHas('berhasil', fn ($pesan) => str_contains(
                    $pesan,
                    '1 peserta menunggu atau sedang dijadwalkan susulan dan tidak diberi nilai 0.',
                ));

            $this->assertSame('selesai', $peserta[0]->fresh()->status);
            $this->assertSame(0, $peserta[0]->fresh()->menit_tersisa);
            $this->assertSame('alfa', $peserta[1]->fresh()->status_kehadiran_ujian);
            $this->assertSame('menunggu_jadwal', $peserta[1]->fresh()->status_susulan);
            $this->assertFalse($peserta[1]->jawabanPesertaUjianCbt()->exists());
            $this->assertEquals(1.0, (float) JawabanPesertaUjianCbt::query()
                ->where('peserta_ujian_cbt_id', $peserta[0]->id)
                ->where('soal_ujian_cbt_id', $relasiSoal->id)
                ->value('skor'));
            $this->assertNotNull($paket->fresh()->hasil_difinalisasi_pada);
            $this->get(route('ujian-cbt.hasil.index', $paket))
                ->assertOk()
                ->assertSeeText('Final sebagian')
                ->assertSeeText('Mereka tidak menghambat finalisasi peserta lain');

            JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $peserta[1]->id,
                'soal_ujian_cbt_id' => $relasiSoal->id,
                'soal_cbt_id' => $relasiSoal->soal_cbt_id,
                'jawaban' => null,
                'skor' => 0,
            ]);
            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), [
                'peserta_ids' => [$peserta[1]->id],
                'susulan_mulai' => '2026-09-15 10:30:00',
                'susulan_selesai' => '2026-09-15 11:30:00',
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertSessionHasNoErrors()->assertRedirect();

            $peserta[1]->refresh();
            $this->assertSame('dijadwalkan', $peserta[1]->status_susulan);
            $this->assertFalse($peserta[1]->jawabanPesertaUjianCbt()->exists());

            $akunSusulan = Pengguna::create([
                'siswa_id' => $data['anggota'][1]->siswa_id,
                'nama' => 'Bima',
                'username' => '0130000001',
                'kata_sandi' => 'rahasia123',
                'wajib_ganti_kata_sandi' => false,
                'peran' => 'siswa',
                'aktif' => true,
            ]);
            Carbon::setTestNow('2026-09-15 10:45:00');
            $this->actingAs($akunSusulan)
                ->post(route('ujian-saya.masuk', $peserta[1]), ['token' => $peserta[1]->token_susulan])
                ->assertRedirect(route('cbt.ujian.show'));
            $this->post(route('cbt.ujian.mulai'))
                ->assertRedirect(route('cbt.ujian.kerjakan'));
            Carbon::setTestNow('2026-09-15 11:15:00');
            $this->post(route('cbt.ujian.simpan'), [
                'jawaban' => [$relasiSoal->id => ['B']],
                'aksi' => 'selesai',
            ])->assertRedirect(route('cbt.ujian.selesai'));

            $this->assertSame('selesai', $peserta[1]->fresh()->status);
            $this->assertSame('selesai', $peserta[1]->fresh()->status_susulan);
            $ringkasanLengkap = app(FinalisasiHasilUjianTerpusatService::class)
                ->ringkasan($data['admin'], $paket->fresh());
            $this->assertFalse($ringkasanLengkap['final_sebagian']);
            $this->assertSame('Final', $ringkasanLengkap['label_status']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_waktu_habis_menilai_jawaban_sebagian_dan_panitia_dapat_memberi_waktu_tambahan(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');

        try {
            $data = $this->buatFondasi();
            $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-WAKTU-TAMBAHAN-1');
            $paket = $jadwal->ujianCbt;
            $peserta = $paket->pesertaUjianCbt()->orderBy('id')->firstOrFail();
            $soalPertama = $paket->soalUjianCbt()->firstOrFail();
            $soalKedua = SoalCbt::create([
                'tahun_pelajaran_id' => $data['tahun']->id,
                'mata_pelajaran_id' => $data['mapel']->id,
                'tingkat' => 7,
                'kode' => 'SOAL-WAKTU-TAMBAHAN-2',
                'jenis_soal' => 'pilihan_ganda',
                'tingkat_kesulitan' => 'mudah',
                'kategori' => 'lots',
                'pertanyaan' => 'Hasil dari 3 + 3 adalah ....',
                'opsi' => ['pilihan' => ['A' => '5', 'B' => '6']],
                'kunci_jawaban' => ['jawaban' => 'B'],
                'skor_maksimal' => 1,
                'status' => 'siap',
                'aktif' => true,
            ]);
            SoalUjianCbt::create([
                'ujian_cbt_id' => $paket->id,
                'soal_cbt_id' => $soalKedua->id,
                'nomor_urut' => 2,
                'bobot' => 1,
            ]);
            $paket->update(['jumlah_soal' => 2]);

            $peserta->update([
                'status' => 'sedang_mengerjakan',
                'status_kehadiran_ujian' => 'alfa',
                'status_susulan' => 'menunggu_jadwal',
                'waktu_mulai' => '2026-09-15 08:00:00',
                'menit_tersisa' => 0,
            ]);
            $jawaban = JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $peserta->id,
                'soal_ujian_cbt_id' => $soalPertama->id,
                'soal_cbt_id' => $soalPertama->soal_cbt_id,
                'jawaban' => ['B'],
                'waktu_dijawab' => '2026-09-15 08:15:00',
            ]);

            $this->actingAs($data['admin'])
                ->get(route('ujian-cbt.monitoring.index', $paket))
                ->assertOk()
                ->assertSeeText('Selesai otomatis')
                ->assertSeeText('Berikan waktu tambahan');

            $peserta->refresh();
            $this->assertSame('selesai', $peserta->status);
            $this->assertSame('hadir', $peserta->status_kehadiran_ujian);
            $this->assertNull($peserta->status_susulan);
            $this->assertSame('waktu_habis', $peserta->cara_selesai);
            $this->assertNotNull($peserta->selesai_otomatis_pada);
            $this->assertEquals(1.0, (float) $jawaban->fresh()->skor);
            $this->assertEquals(0.0, (float) JawabanPesertaUjianCbt::query()
                ->where('peserta_ujian_cbt_id', $peserta->id)
                ->where('soal_ujian_cbt_id', '!=', $soalPertama->id)
                ->value('skor'));

            $this->get(route('ujian-cbt.hasil.index', $paket))
                ->assertOk()
                ->assertSeeText('50,00');

            $this->actingAs($data['akun_guru'])
                ->patch(route('ujian-cbt.waktu-tambahan.update', [$paket, $peserta]), [
                    'menit_tambahan' => 15,
                    'alasan' => 'HP siswa berhenti merespons saat waktu ujian berakhir.',
                ])->assertForbidden();

            $this->actingAs($data['admin']);
            $this->patch(route('ujian-cbt.waktu-tambahan.update', [$paket, $peserta]), [
                'menit_tambahan' => 15,
                'alasan' => 'HP siswa berhenti merespons saat waktu ujian berakhir.',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $peserta->refresh();
            $this->assertSame('sedang_mengerjakan', $peserta->status);
            $this->assertSame('2026-09-15 10:15', $peserta->waktu_tambahan_sampai?->format('Y-m-d H:i'));
            $this->assertNull($peserta->waktu_selesai);
            $this->assertNull($jawaban->fresh()->skor);
            $this->assertSame(['B'], $jawaban->fresh()->jawaban);
            $this->assertDatabaseHas('riwayat_waktu_tambahan_ujian_cbt', [
                'peserta_ujian_cbt_id' => $peserta->id,
                'menit_tambahan' => 15,
                'diberikan_oleh_pengguna_id' => $data['admin']->id,
            ]);

            $this->actingAs($data['akun_siswa'])
                ->get(route('ujian-saya.index'))
                ->assertOk()
                ->assertSeeText('Waktu tambahan aktif');
            $this->post(route('ujian-saya.masuk', $peserta), [])
                ->assertRedirect(route('cbt.ujian.status'));
            $this->get(route('cbt.ujian.status'))
                ->assertOk()
                ->assertSee('data-seconds="900"', false);
            $this->post(route('cbt.ujian.periksa-status'))
                ->assertRedirect(route('cbt.ujian.kerjakan'));
            $this->get(route('cbt.ujian.kerjakan'))
                ->assertOk()
                ->assertSeeText('Sisa waktu');

            Carbon::setTestNow('2026-09-15 10:16:01');
            $this->artisan('cbt:selesaikan-kedaluwarsa')
                ->expectsOutput('1 pengerjaan CBT kedaluwarsa ditutup dan dikoreksi otomatis.')
                ->assertSuccessful();

            $this->assertSame('selesai', $peserta->fresh()->status);
            $this->assertSame('waktu_habis', $peserta->fresh()->cara_selesai);
            $this->assertEquals(1.0, (float) $jawaban->fresh()->skor);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_koreksi_manual_susulan_tetap_terbuka_setelah_finalisasi_sebagian(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');

        try {
            $data = $this->buatFondasi();
            $soal = SoalCbt::create([
                'tahun_pelajaran_id' => $data['tahun']->id,
                'mata_pelajaran_id' => $data['mapel']->id,
                'tingkat' => 7,
                'kode' => 'SOAL-SUSULAN-URAIAN',
                'jenis_soal' => 'uraian',
                'tingkat_kesulitan' => 'sedang',
                'kategori' => 'mots',
                'pertanyaan' => 'Jelaskan alasan jawabanmu.',
                'rubrik' => ['catatan' => 'Jawaban logis dan lengkap.'],
                'skor_maksimal' => 2,
                'status' => 'siap',
                'aktif' => true,
            ]);
            $this->actingAs($data['admin'])
                ->put(route('paket-soal-terpusat.update', $data['jadwal']), [
                    'aksi' => 'terbitkan',
                    'soal' => [$soal->id => ['dipilih' => '1', 'bobot' => 2]],
                ])
                ->assertRedirect();

            $jadwal = $data['jadwal']->fresh();
            $paket = $jadwal->ujianCbt;
            $peserta = $paket->pesertaUjianCbt()->orderBy('id')->get();
            $relasiSoal = $paket->soalUjianCbt()->firstOrFail();
            $peserta[0]->update([
                'status' => 'selesai',
                'status_kehadiran_ujian' => 'hadir',
                'waktu_mulai' => '2026-09-15 07:00:00',
                'waktu_selesai' => '2026-09-15 07:30:00',
            ]);
            $jawabanUtama = JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $peserta[0]->id,
                'soal_ujian_cbt_id' => $relasiSoal->id,
                'soal_cbt_id' => $relasiSoal->soal_cbt_id,
                'jawaban' => ['Jawaban peserta utama.'],
                'skor' => 2,
                'benar' => true,
                'waktu_dijawab' => '2026-09-15 07:20:00',
            ]);

            $this->get(route('ujian-cbt.hasil.index', $paket))->assertOk();
            $this->patch(route('ujian-cbt.hasil.finalisasi', $paket))
                ->assertSessionHasNoErrors()
                ->assertRedirect();

            $paket->refresh();
            $peserta[1]->update([
                'status' => 'selesai',
                'status_kehadiran_ujian' => 'alfa',
                'status_susulan' => 'selesai',
                'waktu_mulai' => '2026-09-15 10:15:00',
                'waktu_selesai' => '2026-09-15 10:30:00',
            ]);
            $jawabanSusulan = JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $peserta[1]->id,
                'soal_ujian_cbt_id' => $relasiSoal->id,
                'soal_cbt_id' => $relasiSoal->soal_cbt_id,
                'jawaban' => ['Jawaban peserta susulan.'],
                'waktu_dijawab' => '2026-09-15 10:25:00',
            ]);

            $this->get(route('ujian-cbt.koreksi-manual.index', $paket))
                ->assertOk()
                ->assertSee('name="skor['.$jawabanSusulan->id.']"', false)
                ->assertSeeText('Skor dikunci');

            $this->from(route('ujian-cbt.koreksi-manual.index', $paket))
                ->put(route('ujian-cbt.koreksi-manual.update', $paket), [
                    'skor' => [$jawabanUtama->id => 1],
                ])
                ->assertSessionHasErrors('skor.'.$jawabanUtama->id);
            $this->put(route('ujian-cbt.koreksi-manual.update', $paket), [
                'skor' => [$jawabanSusulan->id => 1.5],
            ])->assertSessionHasNoErrors()->assertRedirect();

            $this->assertEquals(2.0, (float) $jawabanUtama->fresh()->skor);
            $this->assertEquals(1.5, (float) $jawabanSusulan->fresh()->skor);
            $ringkasan = app(FinalisasiHasilUjianTerpusatService::class)
                ->ringkasan($data['admin'], $paket->fresh());
            $this->assertFalse($ringkasan['final_sebagian']);
            $this->assertSame('Final', $ringkasan['label_status']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_jadwal_susulan_menolak_bentrok_susulan_lain_dan_mengizinkan_waktu_bersambung(): void
    {
        Carbon::setTestNow('2026-09-22 08:00:00');

        try {
            $data = $this->buatFondasi();
            $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-SUSULAN-BENTROK-SUSULAN');
            $peserta = $jadwal->ujianCbt->pesertaUjianCbt()->orderBy('id')->get();
            $peserta->each->update(['status_kehadiran_ujian' => 'sakit']);

            $ruangKedua = RuangKegiatanUjianCbt::create([
                'kegiatan_ujian_cbt_id' => $data['kegiatan']->id,
                'kode' => 'R02',
                'nama' => 'Ruang 2',
                'lokasi' => 'Lantai 1',
                'kapasitas' => 20,
                'urutan' => 2,
                'aktif' => true,
            ]);
            $pengawasKedua = Pegawai::create([
                'nama_lengkap' => 'Pengawas Kedua',
                'nip' => '198800012020121002',
                'jenis_kelamin' => 'P',
                'jenis_pegawai' => 'Guru',
                'aktif' => true,
            ]);

            $this->actingAs($data['admin'])
                ->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), [
                    'peserta_ids' => [$peserta[0]->id],
                    'susulan_mulai' => '2026-09-22 10:00:00',
                    'susulan_selesai' => '2026-09-22 11:00:00',
                    'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                    'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
                ])
                ->assertSessionHasNoErrors();

            $data['kegiatan']->update(['tanggal_selesai' => '2026-09-30']);
            try {
                app(KelolaJadwalUjianTerpusat::class)->ubah($data['kegiatan']->fresh(), $jadwal, [
                    'tanggal' => '2026-09-22',
                    'mata_pelajaran_id' => $data['mapel']->id,
                    'waktu_mulai' => '10:30',
                    'waktu_selesai' => '11:30',
                    'keterangan' => null,
                ], $data['admin']);
                $this->fail('Jadwal utama yang berbenturan dengan ruang susulan seharusnya ditolak.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('waktu_mulai', $exception->errors());
            }

            $jadwal->update([
                'tanggal' => '2026-09-22',
                'waktu_mulai' => '10:30',
                'waktu_selesai' => '10:45',
            ]);
            $this->put(route('ujian-terpusat.pengawas.update', [$data['kegiatan'], $jadwal, $data['ruang']]), [
                'pengawas_utama_pegawai_id' => $data['akun_guru']->pegawai_id,
                'pengawas_pendamping_pegawai_id' => null,
            ])->assertSessionHasErrors('pengawas_utama_pegawai_id');
            $jadwal->update([
                'tanggal' => '2026-09-15',
                'waktu_mulai' => '07:30',
                'waktu_selesai' => '09:00',
            ]);

            $payloadBentrok = [
                'peserta_ids' => [$peserta[1]->id],
                'susulan_mulai' => '2026-09-22 10:30:00',
                'susulan_selesai' => '2026-09-22 11:30:00',
            ];
            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payloadBentrok + [
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $pengawasKedua->id,
            ])->assertSessionHasErrors('ruang_susulan_kegiatan_ujian_cbt_id');

            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), $payloadBentrok + [
                'ruang_susulan_kegiatan_ujian_cbt_id' => $ruangKedua->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertSessionHasErrors('pengawas_susulan_pegawai_id');

            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $jadwal]), [
                'peserta_ids' => [$peserta[1]->id],
                'susulan_mulai' => '2026-09-22 11:00:00',
                'susulan_selesai' => '2026-09-22 12:00:00',
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertSessionHasNoErrors();

            $this->assertSame('dijadwalkan', $peserta[1]->fresh()->status_susulan);
            $this->assertSame($data['ruang']->id, $peserta[1]->fresh()->ruang_susulan_kegiatan_ujian_cbt_id);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_halaman_hasil_saat_ujian_berlangsung_menampilkan_peringatan_tanpa_error(): void
    {
        Carbon::setTestNow('2026-09-15 08:00:00');

        try {
            $data = $this->buatFondasi();
            $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-HASIL-BERLANGSUNG');
            $paket = $jadwal->ujianCbt;
            $peserta = $paket->pesertaUjianCbt()->orderBy('id')->firstOrFail();

            $peserta->update([
                'status' => 'sedang_mengerjakan',
                'status_kehadiran_ujian' => 'hadir',
                'waktu_mulai' => '2026-09-15 07:45:00',
                'menit_tersisa' => 75,
            ]);

            $this->actingAs($data['admin'])
                ->get(route('ujian-cbt.hasil.index', $paket))
                ->assertOk()
                ->assertViewHas('ujianSedangBerlangsung', true)
                ->assertSeeText('Ujian masih berlangsung')
                ->assertSeeText('Hasil pada halaman ini masih bersifat sementara')
                ->assertSeeText('Buka monitoring');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_export_excel_hasil_dibatasi_per_kelas_yang_diampu_guru_mapel(): void
    {
        $data = $this->buatFondasi();
        $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-EXPORT-HASIL');
        $paket = $jadwal->ujianCbt;
        $peserta = $paket->pesertaUjianCbt()->orderBy('id')->firstOrFail();
        $soalUjian = $paket->soalUjianCbt()->firstOrFail();

        $peserta->update([
            'status' => 'selesai',
            'status_kehadiran_ujian' => 'hadir',
            'waktu_mulai' => '2026-09-15 07:30:00',
            'waktu_selesai' => '2026-09-15 08:00:00',
            'cara_selesai' => 'manual',
        ]);
        JawabanPesertaUjianCbt::create([
            'peserta_ujian_cbt_id' => $peserta->id,
            'soal_ujian_cbt_id' => $soalUjian->id,
            'soal_cbt_id' => $soalUjian->soal_cbt_id,
            'jawaban' => ['B'],
            'skor' => 1,
            'benar' => true,
            'waktu_dijawab' => '2026-09-15 07:55:00',
        ]);

        $kelasLain = Kelas::create([
            'tahun_pelajaran_id' => $data['tahun']->id,
            'nama' => 'VII.B',
            'tingkat' => 7,
            'kapasitas' => 32,
            'aktif' => true,
        ]);
        KelasUjianCbt::create([
            'ujian_cbt_id' => $paket->id,
            'kelas_id' => $kelasLain->id,
        ]);

        $this->actingAs($data['akun_guru'])
            ->get(route('ujian-cbt.hasil.index', $paket))
            ->assertOk()
            ->assertSeeText('Export hasil per kelas')
            ->assertSeeText('Excel VII.A')
            ->assertDontSeeText('Excel VII.B');

        $responsGuru = $this->get(route('ujian-cbt.hasil.export-excel', [
            'ujianCbt' => $paket,
            'kelas_id' => $data['kelas']->id,
        ]));
        $responsGuru->assertOk();
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $responsGuru->headers->get('content-type'),
        );
        $this->assertStringContainsString(
            'hasil-cbt-matematika-vii-a',
            (string) $responsGuru->headers->get('content-disposition'),
        );

        $this->get(route('ujian-cbt.hasil.export-excel', [
            'ujianCbt' => $paket,
            'kelas_id' => $kelasLain->id,
        ]))->assertForbidden();

        $this->actingAs($data['admin'])
            ->get(route('ujian-cbt.hasil.export-excel', [
                'ujianCbt' => $paket,
                'kelas_id' => $kelasLain->id,
            ]))
            ->assertOk();
    }

    public function test_buka_susulan_membatalkan_nilai_satu_siswa_dengan_audit_dan_tetap_bisa_ujian_setelah_finalisasi(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        try {
            $data = $this->hasilDiterapkanUntukSusulan();
            [$peserta, $pesertaLain] = $data['peserta'];
            $nilaiId = $peserta->nilai_siswa_id;
            $nilaiLain = $pesertaLain->nilaiSiswa->only(['nilai', 'predikat', 'catatan']);
            $peserta->update(['perangkat_terakhir' => 'HP-rusak']);

            $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
                ->assertOk()->assertSeeText('Buka untuk Susulan');
            $this->post(route('ujian-terpusat.susulan.buka', [$data['kegiatan'], $data['jadwal']]), [
                'peserta_buka_id' => $peserta->id,
                'alasan' => 'HP siswa bermasalah dan jawaban tidak tersimpan.',
                'konfirmasi' => '1',
            ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('berhasil');

            $peserta->refresh();
            $this->assertSame('menunggu_jadwal', $peserta->status_susulan);
            $this->assertNull($peserta->nilai_siswa_id);
            $this->assertNull($peserta->perangkat_terakhir);
            $this->assertNull(NilaiSiswa::findOrFail($nilaiId)->nilai);
            $this->assertSame($nilaiLain, $pesertaLain->nilaiSiswa()->firstOrFail()->only(['nilai', 'predikat', 'catatan']));
            $riwayat = $peserta->riwayatPembukaanSusulanCbt()->firstOrFail();
            $this->assertSame('0.00', $riwayat->nilai_sebelumnya['nilai']);
            $this->assertSame('HP-rusak', $riwayat->keadaan_peserta_sebelumnya['perangkat_terakhir']);
            $this->assertSame($data['admin']->id, $riwayat->dibuka_oleh_pengguna_id);
            $this->assertSame(['A'], $peserta->jawabanPesertaUjianCbt()->firstOrFail()->jawaban);
            $this->assertNotNull($data['paket']->fresh()->hasil_difinalisasi_pada);

            $this->get(route('ujian-terpusat.pelaksanaan-nilai.index', $data['kegiatan']))
                ->assertOk()->assertSeeText('1 belum dijadwalkan')->assertSeeText('Riwayat pembukaan susulan');
            $this->get(route('ujian-cbt.hasil.index', $data['paket']))
                ->assertOk()->assertSeeText('Final sebagian')->assertSeeText('Menunggu jadwal susulan');
            $hasil = app(TerapkanNilaiCbtService::class)->terapkan($data['paket'], $data['admin']->id);
            $this->assertSame(1, $hasil['ringkasan']['susulan_tertunda']);
            $this->assertNull(NilaiSiswa::findOrFail($nilaiId)->nilai);

            $this->post(route('ujian-terpusat.susulan.store', [$data['kegiatan'], $data['jadwal']]), [
                'peserta_ids' => [$peserta->id],
                'susulan_mulai' => '2026-09-15 10:30:00',
                'susulan_selesai' => '2026-09-15 11:30:00',
                'ruang_susulan_kegiatan_ujian_cbt_id' => $data['ruang']->id,
                'pengawas_susulan_pegawai_id' => $data['akun_guru']->pegawai_id,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $peserta->refresh();
            $this->assertSame('dijadwalkan', $peserta->status_susulan);
            $this->assertSame(['A'], $peserta->jawabanPesertaUjianCbt()->firstOrFail()->jawaban);

            Carbon::setTestNow('2026-09-15 10:45:00');
            $this->actingAs($data['akun_siswa'])
                ->post(route('ujian-saya.masuk', $peserta), ['token' => $peserta->token_susulan])
                ->assertRedirect(route('cbt.ujian.show'));
            $this->post(route('cbt.ujian.mulai'))->assertRedirect(route('cbt.ujian.kerjakan'));
            Carbon::setTestNow('2026-09-15 11:15:00');
            $this->post(route('cbt.ujian.simpan'), [
                'jawaban' => [$data['soal']->id => ['B']], 'aksi' => 'selesai',
            ])->assertRedirect(route('cbt.ujian.selesai'));
            $this->assertSame('selesai', $peserta->fresh()->status_susulan);

            $hasil = app(TerapkanNilaiCbtService::class)->terapkan($data['paket'], $data['admin']->id);
            $this->assertSame(2, $hasil['ringkasan']['diterapkan']);
            $this->assertSame($nilaiId, $peserta->fresh()->nilai_siswa_id);
            $this->assertSame('100.00', NilaiSiswa::findOrFail($nilaiId)->nilai);
            $this->assertSame('0.00', $riwayat->fresh()->nilai_sebelumnya['nilai']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_buka_susulan_memerlukan_izin_alasan_konfirmasi_dan_tidak_boleh_diulang(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        try {
            $data = $this->hasilDiterapkanUntukSusulan();
            $peserta = $data['peserta'][0];
            $route = route('ujian-terpusat.susulan.buka', [$data['kegiatan'], $data['jadwal']]);
            $input = ['peserta_buka_id' => $peserta->id, 'alasan' => 'HP bermasalah saat ujian utama.', 'konfirmasi' => 1];
            $this->actingAs($data['akun_guru'])->post($route, $input)->assertForbidden();
            $this->actingAs($data['admin'])->post($route, ['peserta_buka_id' => $peserta->id])
                ->assertSessionHasErrors(['alasan', 'konfirmasi']);
            $this->assertNotNull($peserta->fresh()->nilai_siswa_id);
            // Bahkan ujian yang dikumpulkan sendiri membutuhkan persetujuan panitia, bukan nilai 0 otomatis.
            $peserta->update(['cara_selesai' => 'dikumpulkan']);
            $this->post($route, $input)->assertSessionHasNoErrors();
            $this->assertTrue($peserta->fresh()->susulanLanjutanMenungguJadwal());
            $this->post($route, $input)->assertSessionHasErrors('susulan');
            $this->assertSame(1, $peserta->riwayatPembukaanSusulanCbt()->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_buka_susulan_menolak_nilai_yang_diubah_manual_dan_peserta_lintas_paket(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        try {
            $data = $this->hasilDiterapkanUntukSusulan();
            $peserta = $data['peserta'][0];
            $input = ['peserta_buka_id' => $peserta->id, 'alasan' => 'HP bermasalah saat ujian utama.', 'konfirmasi' => 1];
            $peserta->nilaiSiswa->update(['nilai' => 75]);
            $this->post(route('ujian-terpusat.susulan.buka', [$data['kegiatan'], $data['jadwal']]), $input)
                ->assertSessionHasErrors('susulan');
            $this->assertSame('75.00', $peserta->nilaiSiswa->fresh()->nilai);
            $this->assertNotNull($peserta->fresh()->nilai_siswa_id);
            $this->assertSame(0, $peserta->riwayatPembukaanSusulanCbt()->count());
            $jadwalLain = $data['jadwal']->replicate();
            $jadwalLain->ujian_cbt_id = null;
            $jadwalLain->waktu_mulai = '12:00';
            $jadwalLain->waktu_selesai = '13:00';
            $jadwalLain->save();
            $this->post(route('ujian-terpusat.susulan.buka', [$data['kegiatan'], $jadwalLain]), $input)->assertNotFound();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_penerapan_nilai_melewati_peserta_waktu_habis_yang_menunggu_susulan(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        try {
            $data = $this->hasilDiterapkanUntukSusulan(false);
            $peserta = $data['peserta'][0];
            $peserta->update(['status_susulan' => 'menunggu_jadwal']);
            $hasil = app(TerapkanNilaiCbtService::class)->terapkan($data['paket'], $data['admin']->id);
            $this->assertSame(1, $hasil['ringkasan']['diterapkan']);
            $this->assertSame(1, $hasil['ringkasan']['susulan_tertunda']);
            $this->assertNull($peserta->fresh()->nilai_siswa_id);
            $this->assertDatabaseMissing('nilai_siswa', ['siswa_id' => $data['anggota'][0]->siswa_id]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_api_mobile_dapat_membuka_susulan_dan_menolak_akun_siswa(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        try {
            $data = $this->hasilDiterapkanUntukSusulan();
            $peserta = $data['peserta'][0];
            $route = route('api.v1.pelaksanaan-ujian-terpusat.susulan.buka', [$data['kegiatan'], $data['jadwal'], $peserta]);
            Sanctum::actingAs($data['akun_siswa'], ['mobile']);
            $this->postJson($route, ['alasan' => 'HP rusak saat ujian berlangsung.', 'konfirmasi' => true])->assertForbidden();
            Sanctum::actingAs($data['admin'], ['mobile']);
            $this->getJson(route('api.v1.pelaksanaan-ujian-terpusat.show', $data['kegiatan']))
                ->assertOk()->assertJsonPath('data.peserta.items.0.dapat_dibuka_susulan', true);
            $this->postJson($route, ['alasan' => 'HP rusak saat ujian berlangsung.', 'konfirmasi' => true])
                ->assertOk()->assertJsonPath('data.status_susulan', 'menunggu_jadwal');
            $this->postJson($route, ['alasan' => 'HP rusak saat ujian berlangsung.', 'konfirmasi' => true])->assertUnprocessable();
            $this->getJson(route('api.v1.hasil-ujian-terpusat.show', [$data['kegiatan'], 'jadwal_id' => $data['jadwal']->id]))
                ->assertOk()->assertJsonPath('data.hasil.items.0.nilai', null)
                ->assertJsonPath('data.hasil.items.0.label_status', 'Menunggu jadwal susulan');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_buka_susulan_memulihkan_peserta_menunggu_yang_terlanjur_diterapkan(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        try {
            $data = $this->hasilDiterapkanUntukSusulan();
            $peserta = $data['peserta'][0];
            $peserta->update(['status_susulan' => 'menunggu_jadwal']);
            $this->assertTrue($peserta->dapatDibukaUntukSusulan());
            $this->post(route('ujian-terpusat.susulan.buka', [$data['kegiatan'], $data['jadwal']]), [
                'peserta_buka_id' => $peserta->id,
                'alasan' => 'Gangguan HP; nilai terlanjur diterapkan sebelum susulan.',
                'konfirmasi' => 1,
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertNull($peserta->fresh()->nilai_siswa_id);
            $this->assertSame(1, $peserta->riwayatPembukaanSusulanCbt()->count());
            $data['paket']->update(['tampilkan_hasil' => true]);
            $hasil = app(UjianSayaMobileService::class)->hasil($data['akun_siswa'], $peserta->fresh());
            $this->assertFalse($hasil['hasil']['ditampilkan']);
            $this->assertNull($hasil['hasil']['nilai']);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function hasilDiterapkanUntukSusulan(bool $terapkan = true): array
    {
        $data = $this->buatFondasi();
        $jadwal = $this->terbitkanPaketUntukSusulan($data, 'SOAL-BUKA-SUSULAN');
        $paket = $jadwal->ujianCbt;
        $soal = $paket->soalUjianCbt()->firstOrFail();
        $peserta = $paket->pesertaUjianCbt()->orderBy('id')->get();
        foreach ($peserta as $index => $item) {
            $item->update([
                'status' => 'selesai', 'status_kehadiran_ujian' => 'hadir', 'cara_selesai' => 'waktu_habis',
                'waktu_mulai' => '2026-09-15 08:00:00', 'waktu_selesai' => '2026-09-15 09:00:00',
            ]);
            JawabanPesertaUjianCbt::create([
                'peserta_ujian_cbt_id' => $item->id, 'soal_ujian_cbt_id' => $soal->id,
                'soal_cbt_id' => $soal->soal_cbt_id, 'jawaban' => [$index ? 'B' : 'A'],
                'skor' => $index ? 1 : 0, 'benar' => (bool) $index, 'waktu_dijawab' => '2026-09-15 08:30:00',
            ]);
        }
        app(FinalisasiHasilUjianTerpusatService::class)->finalisasi($data['admin'], $data['kegiatan'], $jadwal);
        if ($terapkan) {
            $hasil = app(TerapkanNilaiCbtService::class)->terapkan($paket, $data['admin']->id);
            $this->assertSame(2, $hasil['ringkasan']['diterapkan']);
        }

        return array_merge($data, compact('jadwal', 'paket', 'soal'), ['peserta' => $peserta->map->fresh()]);
    }

    private function terbitkanPaketUntukSusulan(array $data, string $kodeSoal): JadwalUjianCbt
    {
        $soal = SoalCbt::create([
            'tahun_pelajaran_id' => $data['tahun']->id,
            'mata_pelajaran_id' => $data['mapel']->id,
            'tingkat' => 7,
            'kode' => $kodeSoal,
            'jenis_soal' => 'pilihan_ganda',
            'tingkat_kesulitan' => 'mudah',
            'kategori' => 'lots',
            'pertanyaan' => 'Hasil dari 2 + 2 adalah ....',
            'opsi' => ['pilihan' => ['A' => '3', 'B' => '4']],
            'kunci_jawaban' => ['jawaban' => 'B'],
            'skor_maksimal' => 1,
            'status' => 'siap',
            'aktif' => true,
        ]);

        $this->actingAs($data['admin'])
            ->put(route('paket-soal-terpusat.update', $data['jadwal']), [
                'aksi' => 'terbitkan',
                'soal' => [$soal->id => ['dipilih' => '1', 'bobot' => 1]],
            ])
            ->assertRedirect();

        return $data['jadwal']->fresh();
    }

    private function buatFondasi(): array
    {
        $admin = Pengguna::create([
            'nama' => 'Administrator Tahap Tujuh',
            'username' => 'admin-tahap-tujuh',
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'administrator',
            'aktif' => true,
            'akun_sistem' => true,
        ]);
        $tahun = TahunPelajaran::create([
            'nama' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'aktif' => true,
        ]);
        $jenis = JenisUjianCbt::query()->where('kode', 'STS')->firstOrFail();
        $kegiatan = KegiatanUjianCbt::create([
            'jenis_ujian_cbt_id' => $jenis->id,
            'tahun_pelajaran_id' => $tahun->id,
            'kode' => 'UT-TAHAP-7',
            'nama' => 'STS Tahap Tujuh',
            'semester' => 'ganjil',
            'tanggal_mulai' => '2026-09-15',
            'tanggal_selesai' => '2026-09-20',
            'status' => 'aktif',
            'dibuat_oleh_pengguna_id' => $admin->id,
        ]);
        $sesi = SesiKegiatanUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $kegiatan->id,
            'kode' => 'S01',
            'nama' => 'Sesi Pagi',
            'waktu_mulai' => '07:30',
            'waktu_selesai' => '09:00',
            'urutan' => 1,
            'aktif' => true,
        ]);
        $ruang = RuangKegiatanUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $kegiatan->id,
            'kode' => 'R01',
            'nama' => 'Ruang 1',
            'lokasi' => 'Lantai 1',
            'kapasitas' => 20,
            'urutan' => 1,
            'aktif' => true,
        ]);
        $kelas = Kelas::create([
            'tahun_pelajaran_id' => $tahun->id,
            'nama' => 'VII.A',
            'tingkat' => 7,
            'kapasitas' => 32,
            'aktif' => true,
        ]);
        $anggota = collect(['Alya', 'Bima'])->map(function (string $nama, int $index) use ($tahun, $kelas) {
            $siswa = Siswa::create([
                'nama_lengkap' => $nama,
                'nis' => '2600'.$index,
                'nisn' => '013000000'.$index,
                'jenis_kelamin' => $index ? 'L' : 'P',
                'aktif' => true,
            ]);

            return AnggotaKelas::create([
                'tahun_pelajaran_id' => $tahun->id,
                'kelas_id' => $kelas->id,
                'siswa_id' => $siswa->id,
                'nomor_absen' => $index + 1,
                'status_keanggotaan' => 'aktif',
            ]);
        });
        $akunSiswa = Pengguna::create([
            'siswa_id' => $anggota[0]->siswa_id,
            'nama' => 'Alya',
            'username' => '0130000000',
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'siswa',
            'aktif' => true,
            'akun_sistem' => false,
        ]);
        $mapel = MataPelajaran::create([
            'kode' => 'MTK7',
            'nama' => 'Matematika',
            'tingkat' => 7,
            'kkm' => 75,
            'aktif' => true,
        ]);
        $guru = Pegawai::create([
            'nama_lengkap' => 'Guru Matematika',
            'nip' => '198800012020121001',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);
        $akunGuru = Pengguna::create([
            'pegawai_id' => $guru->id,
            'nama' => $guru->nama_lengkap,
            'username' => $guru->nip,
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'pegawai',
            'aktif' => true,
            'akun_sistem' => false,
        ]);
        $akunGuru->daftarPeran()->sync([Peran::query()->where('kode', 'guru_mapel')->value('id')]);
        GuruMataPelajaran::create([
            'tahun_pelajaran_id' => $tahun->id,
            'kelas_id' => $kelas->id,
            'mata_pelajaran_id' => $mapel->id,
            'pegawai_id' => $guru->id,
            'jenis_penugasan' => 'pengampu',
            'aktif' => true,
        ]);

        app(BagiPesertaUjianTerpusat::class)->bagi(
            $kegiatan,
            7,
            $sesi->id,
            [$kelas->id],
            [$ruang->id],
            $admin,
        );

        $jadwal = JadwalUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $kegiatan->id,
            'sesi_kegiatan_ujian_cbt_id' => $sesi->id,
            'mata_pelajaran_id' => $mapel->id,
            'tanggal' => '2026-09-15',
            'waktu_mulai' => '07:30',
            'waktu_selesai' => '09:00',
            'label_sesi' => 'Sesi Pagi',
            'tingkat' => 7,
            'urutan' => 1,
            'status' => 'draft',
        ]);
        $jadwal->kelas()->sync([$kelas->id]);

        return compact('admin', 'tahun', 'kegiatan', 'sesi', 'ruang', 'kelas', 'anggota', 'akunSiswa', 'akunGuru', 'mapel', 'jadwal') + [
            'akun_siswa' => $akunSiswa,
            'akun_guru' => $akunGuru,
        ];
    }
}
