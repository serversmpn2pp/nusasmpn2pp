<?php

namespace Tests\Feature\Api;

use App\Models\AnggotaKelas;
use App\Models\JadwalUjianCbt;
use App\Models\JenisUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Models\Kelas;
use App\Models\KelasUjianCbt;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\PengawasRuangUjianTerpusat;
use App\Models\Pengguna;
use App\Models\PesertaUjianCbt;
use App\Models\RuangKegiatanUjianCbt;
use App\Models\RuangUjianCbt;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TugasPengawasUjianApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tugas_pengawas_memerlukan_token_mobile(): void
    {
        $this->getJson(route('api.v1.tugas-pengawas-ujian.index'))->assertUnauthorized();
        $this->getJson(route('api.v1.tugas-pengawas-ujian.show', 1))->assertUnauthorized();
    }

    public function test_pengawas_hanya_mengakses_ruang_tugasnya_dan_dapat_menjalankan_operasional(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setTime(8, 0));
        $data = $this->fondasi();
        $token = $this->token($data['akun_pengawas']);

        $this->withToken($token)
            ->getJson(route('api.v1.tugas-pengawas-ujian.index'))
            ->assertOk()
            ->assertJsonPath('data.ringkasan.jumlah', 1)
            ->assertJsonPath('data.items.0.ruang_id', $data['ruang_operasional']->id)
            ->assertJsonPath('data.items.0.dapat_dibuka', true)
            ->assertJsonPath('data.items.0.peran', 'Pengawas utama')
            ->assertDontSee($data['paket']->token);

        $detail = $this->withToken($token)
            ->getJson(route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']))
            ->assertOk()
            ->assertJsonPath('data.ruang.nama', 'Labor Komputer 1')
            ->assertJsonPath('data.ruang.peran_saya', 'Pengawas utama')
            ->assertJsonPath('data.token_ujian.memerlukan_token', true)
            ->assertJsonPath('data.token_ujian.kode', $data['paket']->token)
            ->assertJsonPath('data.ringkasan.total', 1)
            ->assertJsonPath('data.peserta.0.nama', 'Siswa Pengawas Mobile')
            ->assertJsonPath('data.peserta.0.perangkat_terikat', true)
            ->assertJsonPath('data.kemampuan.mengelola_ruang', true);
        $this->assertStringContainsString('no-store', (string) $detail->headers->get('Cache-Control'));

        $this->withToken($token)
            ->patchJson(route('api.v1.tugas-pengawas-ujian.status', $data['ruang_operasional']), [
                'aksi' => 'mulai',
            ])
            ->assertOk()
            ->assertJsonPath('data.ruang.status', 'berlangsung')
            ->assertDontSee($data['paket']->token);

        $this->withToken($token)
            ->patchJson(route('api.v1.tugas-pengawas-ujian.kehadiran', [
                $data['ruang_operasional'],
                $data['peserta'],
            ]), [
                'status' => 'terlambat',
                'catatan' => 'Datang setelah bel masuk.',
            ])
            ->assertOk()
            ->assertJsonPath('data.peserta.0.kehadiran', 'terlambat')
            ->assertJsonPath('data.peserta.0.catatan_kehadiran', 'Datang setelah bel masuk.');

        $this->withToken($token)
            ->postJson(route('api.v1.tugas-pengawas-ujian.reset-perangkat', [
                $data['ruang_operasional'],
                $data['peserta'],
            ]))
            ->assertOk()
            ->assertJsonPath('data.peserta.0.perangkat_terikat', false);

        $this->withToken($token)
            ->patchJson(route('api.v1.tugas-pengawas-ujian.catatan', $data['ruang_operasional']), [
                'berita_acara' => 'Ujian berjalan tertib.',
                'hambatan' => 'Satu perangkat perlu diganti.',
                'tindak_lanjut' => 'Perangkat pengganti sudah disiapkan.',
                'catatan' => 'Pengawas hadir lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.ruang.berita_acara', 'Ujian berjalan tertib.');

        foreach (['daftar_hadir', 'berita_acara'] as $jenis) {
            $this->withToken($token)
                ->post(route('api.v1.tugas-pengawas-ujian.bukti.store', $data['ruang_operasional']), [
                    'jenis' => $jenis,
                    'berkas' => UploadedFile::fake()->create($jenis.'.jpg', 350, 'image/jpeg'),
                ], ['Accept' => 'application/json'])
                ->assertOk();
        }

        $this->withToken($token)
            ->patchJson(route('api.v1.tugas-pengawas-ujian.bukti.kirim', $data['ruang_operasional']))
            ->assertOk()
            ->assertJsonPath('data.ruang.status_bukti', 'menunggu_pemeriksaan')
            ->assertJsonPath('data.kemampuan.mengubah_bukti', false);

        $data['peserta']->update(['status' => 'selesai']);
        $this->withToken($token)
            ->patchJson(route('api.v1.tugas-pengawas-ujian.status', $data['ruang_operasional']), [
                'aksi' => 'selesai',
            ])
            ->assertOk()
            ->assertJsonPath('data.ruang.status', 'selesai')
            ->assertJsonPath('data.kemampuan.mengubah_kehadiran', false);

        $this->assertDatabaseHas('peserta_ujian_cbt', [
            'id' => $data['peserta']->id,
            'status_kehadiran_ujian' => 'terlambat',
            'perangkat_terakhir' => null,
        ]);
        $this->assertDatabaseHas('ruang_ujian_cbt', [
            'id' => $data['ruang_operasional']->id,
            'status' => 'selesai',
            'status_bukti' => 'menunggu_pemeriksaan',
        ]);
    }

    public function test_pegawai_yang_tidak_ditugaskan_ditolak_dari_detail_ruang(): void
    {
        $data = $this->fondasi();

        $this->withToken($this->token($data['akun_lain']))
            ->getJson(route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']))
            ->assertForbidden()
            ->assertDontSee($data['paket']->token);
    }

    public function test_pengawas_pendamping_melihat_token_sebelum_memulai_ruang(): void
    {
        $this->travelTo(now()->setTime(6, 0));
        $data = $this->fondasi();
        $pendamping = ['pengawas_pendamping_pegawai_id' => $data['akun_lain']->pegawai_id];
        $data['penugasan']->update($pendamping);
        $data['ruang_operasional']->update($pendamping);

        $this->withToken($this->token($data['akun_lain']))
            ->getJson(route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']))
            ->assertOk()
            ->assertJsonPath('data.ruang.peran_saya', 'Pengawas pendamping')
            ->assertJsonPath('data.ruang.status', 'siap')
            ->assertJsonPath('data.token_ujian.kode', $data['paket']->token);
    }

    public function test_token_tidak_terkirim_ketika_penugasan_ruang_belum_tersinkron_setelah_diganti(): void
    {
        $data = $this->fondasi();
        $data['penugasan']->update(['pengawas_utama_pegawai_id' => $data['akun_lain']->pegawai_id]);

        $this->withToken($this->token($data['akun_pengawas']))
            ->getJson(route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']))
            ->assertOk()
            ->assertJsonPath('data.token_ujian', null)
            ->assertDontSee($data['paket']->token);
    }

    public function test_token_hanya_tersedia_untuk_paket_dan_ruang_yang_masih_berlaku(): void
    {
        $data = $this->fondasi();
        $url = route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']);
        $this->withToken($this->token($data['akun_pengawas']));

        $data['paket']->update(['status' => 'draft']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.token_ujian', null);

        $data['paket']->update(['status' => 'terjadwal']);
        $data['jadwal']->update(['status' => 'dibatalkan']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.token_ujian', null);

        $data['jadwal']->update(['status' => 'siap']);
        $data['ruang_operasional']->update(['status' => 'selesai']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.token_ujian', null);
    }

    public function test_paket_tanpa_token_tidak_mengirimkan_kode_lama(): void
    {
        $data = $this->fondasi();
        $data['paket']->jenisUjianCbt->update(['memerlukan_token' => false]);

        $this->withToken($this->token($data['akun_pengawas']))
            ->getJson(route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']))
            ->assertOk()
            ->assertJsonPath('data.token_ujian.memerlukan_token', false)
            ->assertJsonPath('data.token_ujian.kode', null)
            ->assertDontSee($data['paket']->token);
    }

    public function test_ruang_tidak_dapat_diselesaikan_saat_peserta_masih_mengerjakan(): void
    {
        $data = $this->fondasi();
        $data['ruang_operasional']->update(['status' => 'berlangsung']);
        $data['peserta']->update(['status' => 'sedang_mengerjakan']);

        $this->withToken($this->token($data['akun_pengawas']))
            ->patchJson(route('api.v1.tugas-pengawas-ujian.status', $data['ruang_operasional']), [
                'aksi' => 'selesai',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.aksi.0', 'Masih ada peserta yang mengerjakan atau ditahan Mode Aman.');
    }

    public function test_presensi_pengawas_mengikuti_jendela_yang_sama_dan_bisa_membatalkan_catatan_salah(): void
    {
        $this->travelTo(now()->setTime(6, 29, 59));
        $data = $this->fondasi();
        $this->withToken($this->token($data['akun_pengawas']));
        $detail = route('api.v1.tugas-pengawas-ujian.show', $data['ruang_operasional']);
        $presensi = route('api.v1.tugas-pengawas-ujian.kehadiran', [$data['ruang_operasional'], $data['peserta']]);

        $this->getJson($detail)
            ->assertOk()
            ->assertJsonPath('data.jendela_presensi.dibuka', false)
            ->assertJsonPath('data.kemampuan.membuka_scan_kehadiran', false);
        $this->patchJson($presensi, ['status' => 'hadir'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->assertSame('belum_absen', $data['peserta']->fresh()->status_kehadiran_ujian);

        $data['peserta']->update([
            'status_kehadiran_ujian' => 'hadir',
            'absen_ujian_pada' => now(),
            'absen_ujian_oleh_pengguna_id' => $data['akun_pengawas']->id,
        ]);
        $this->patchJson($presensi, ['status' => 'belum_absen'])
            ->assertOk()
            ->assertJsonPath('data.peserta.0.kehadiran', 'belum_absen');
        $this->assertNull($data['peserta']->fresh()->absen_ujian_pada);

        $this->travelTo(now()->setTime(6, 30));
        $this->patchJson($presensi, ['status' => 'hadir'])
            ->assertOk()
            ->assertJsonPath('data.jendela_presensi.dibuka', true)
            ->assertJsonPath('data.peserta.0.kehadiran', 'hadir');
    }

    public function test_ruang_tidak_ditutup_sebelum_jadwal_dan_selama_peserta_hadir_masih_bisa_mulai(): void
    {
        $this->travelTo(now()->setTime(7, 15));
        $data = $this->fondasi();
        $ruang = $data['ruang_operasional'];
        $url = route('api.v1.tugas-pengawas-ujian.status', $ruang);
        $this->withToken($this->token($data['akun_pengawas']));

        $this->patchJson($url, ['aksi' => 'mulai'])->assertOk();
        $this->patchJson($url, ['aksi' => 'selesai'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.aksi.0', 'Ruang belum masuk waktu pelaksanaan ujian.');

        $this->travelTo(now()->setTime(8, 0));
        $data['peserta']->update(['status_kehadiran_ujian' => 'terlambat']);
        $alasan = 'Masih ada 1 peserta hadir yang belum mulai dan waktu ujian masih terbuka.';
        $this->getJson(route('api.v1.tugas-pengawas-ujian.show', $ruang))
            ->assertOk()
            ->assertJsonPath('data.alasan_belum_bisa_selesai', $alasan)
            ->assertJsonPath('data.token_ujian.kode', $data['paket']->token);
        $this->patchJson($url, ['aksi' => 'selesai'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.aksi.0', $alasan);
        $this->assertSame('berlangsung', $ruang->fresh()->status);
        $this->assertNull($ruang->fresh()->waktu_selesai_aktual);

        $this->travelTo(now()->setTime(9, 0, 1));
        $this->patchJson($url, ['aksi' => 'selesai'])
            ->assertOk()
            ->assertJsonPath('data.ruang.status', 'selesai');
        $this->assertSame('aktif', $data['peserta']->fresh()->status);
    }

    public function test_daftar_tugas_memprioritaskan_hari_ini_dan_memuat_tingkat_sesi(): void
    {
        $this->travelTo(now()->setTime(8, 0));
        $data = $this->fondasi();

        $tambahTugas = function (string $tanggal, string $mulai, int $tingkat, string $sesi) use ($data) {
            $jadwal = $data['jadwal']->replicate(['ujian_cbt_id']);
            $jadwal->fill(['tanggal' => $tanggal, 'waktu_mulai' => $mulai, 'tingkat' => $tingkat, 'label_sesi' => $sesi])->save();

            return PengawasRuangUjianTerpusat::create([
                'jadwal_ujian_cbt_id' => $jadwal->id,
                'ruang_kegiatan_ujian_cbt_id' => $data['penugasan']->ruang_kegiatan_ujian_cbt_id,
                'pengawas_utama_pegawai_id' => $data['akun_pengawas']->pegawai_id,
            ]);
        };
        $riwayat = $tambahTugas(now()->subDay()->toDateString(), '07:00', 9, 'Sesi Lalu');
        $mendatang = $tambahTugas(now()->addDay()->toDateString(), '07:00', 8, 'Sesi Besok');
        $pagi = $tambahTugas(now()->toDateString(), '07:00', 8, 'Sesi 1');
        $this->withToken($this->token($data['akun_pengawas']));

        foreach ([
            ['api.v1.tugas-pengawas-ujian.index', 'data'],
            ['api.v1.pusat-cbt', 'data.pengawas'],
        ] as [$route, $path]) {
            $this->getJson(route($route))
                ->assertOk()
                ->assertJsonPath("{$path}.ringkasan.hari_ini", 2)
                ->assertJsonPath("{$path}.items.0.id", $pagi->id)
                ->assertJsonPath("{$path}.items.0.kelompok_jadwal", 'hari_ini')
                ->assertJsonPath("{$path}.items.0.tingkat", 8)
                ->assertJsonPath("{$path}.items.0.label_sesi", 'Sesi 1')
                ->assertJsonPath("{$path}.items.1.id", $data['penugasan']->id)
                ->assertJsonPath("{$path}.items.2.id", $mendatang->id)
                ->assertJsonPath("{$path}.items.2.kelompok_jadwal", 'mendatang')
                ->assertJsonPath("{$path}.items.3.id", $riwayat->id)
                ->assertJsonPath("{$path}.items.3.kelompok_jadwal", 'riwayat')
                ->assertDontSee($data['paket']->token);
        }
    }

    private function fondasi(): array
    {
        $admin = Pengguna::where('username', 'administrator')->firstOrFail();
        $tahun = TahunPelajaran::create([
            'nama' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'aktif' => true,
        ]);
        $jenis = JenisUjianCbt::query()->firstOrFail();
        $jenis->update(['memerlukan_token' => true]);
        $mapel = MataPelajaran::create([
            'kode' => 'MTK-PENGAWAS',
            'nama' => 'Matematika',
            'tingkat' => 9,
            'kkm' => 75,
            'aktif' => true,
        ]);
        $kegiatan = KegiatanUjianCbt::create([
            'jenis_ujian_cbt_id' => $jenis->id,
            'tahun_pelajaran_id' => $tahun->id,
            'kode' => 'UT-PENGAWAS-MOBILE',
            'nama' => 'Ujian Sekolah Mobile',
            'semester' => 'ganjil',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->toDateString(),
            'status' => 'aktif',
            'dibuat_oleh_pengguna_id' => $admin->id,
        ]);
        $jadwal = JadwalUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $kegiatan->id,
            'mata_pelajaran_id' => $mapel->id,
            'tanggal' => now()->toDateString(),
            'waktu_mulai' => '07:30',
            'waktu_selesai' => '09:00',
            'label_sesi' => 'Sesi Pagi',
            'tingkat' => 9,
            'urutan' => 1,
            'status' => 'siap',
        ]);
        $ruangKegiatan = RuangKegiatanUjianCbt::create([
            'kegiatan_ujian_cbt_id' => $kegiatan->id,
            'kode' => 'LAB-1',
            'nama' => 'Labor Komputer 1',
            'lokasi' => 'Lantai 1',
            'kapasitas' => 30,
            'urutan' => 1,
            'aktif' => true,
        ]);
        $ujian = UjianCbt::create([
            'alur' => 'terpusat',
            'jenis_ujian_cbt_id' => $jenis->id,
            'tahun_pelajaran_id' => $tahun->id,
            'mata_pelajaran_id' => $mapel->id,
            'kode' => 'PAKET-PENGAWAS-MOBILE',
            'nama' => 'Paket Matematika',
            'semester' => 'ganjil',
            'tingkat' => 9,
            'tanggal_mulai' => now()->startOfDay()->addHours(7),
            'tanggal_selesai' => now()->startOfDay()->addHours(9),
            'durasi_menit' => 90,
            'jumlah_soal' => 20,
            'token' => '001234',
            'status' => 'terjadwal',
        ]);
        $jadwal->update(['ujian_cbt_id' => $ujian->id]);
        $kelas = Kelas::create([
            'tahun_pelajaran_id' => $tahun->id,
            'nama' => 'IX.A',
            'tingkat' => 9,
            'kapasitas' => 32,
            'aktif' => true,
        ]);
        $kelasUjian = KelasUjianCbt::create(['ujian_cbt_id' => $ujian->id, 'kelas_id' => $kelas->id]);
        $siswa = Siswa::create([
            'nama_lengkap' => 'Siswa Pengawas Mobile',
            'nis' => '2609001',
            'nisn' => '0099009001',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $anggota = AnggotaKelas::create([
            'tahun_pelajaran_id' => $tahun->id,
            'kelas_id' => $kelas->id,
            'siswa_id' => $siswa->id,
            'nomor_absen' => 1,
            'status_keanggotaan' => 'aktif',
        ]);
        $pengawas = Pegawai::create([
            'nama_lengkap' => 'Guru Pengawas Mobile',
            'nip' => '198801012026091001',
            'jenis_kelamin' => 'L',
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
        $pegawaiLain = Pegawai::create([
            'nama_lengkap' => 'Guru Bukan Pengawas',
            'nip' => '198801012026091002',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'Guru',
            'aktif' => true,
        ]);
        $akunLain = Pengguna::create([
            'pegawai_id' => $pegawaiLain->id,
            'nama' => $pegawaiLain->nama_lengkap,
            'username' => $pegawaiLain->nip,
            'kata_sandi' => 'rahasia123',
            'wajib_ganti_kata_sandi' => false,
            'peran' => 'pegawai',
            'aktif' => true,
            'akun_sistem' => false,
        ]);
        $penugasan = PengawasRuangUjianTerpusat::create([
            'jadwal_ujian_cbt_id' => $jadwal->id,
            'ruang_kegiatan_ujian_cbt_id' => $ruangKegiatan->id,
            'pengawas_utama_pegawai_id' => $pengawas->id,
            'ditugaskan_oleh_pengguna_id' => $admin->id,
        ]);
        $ruangOperasional = RuangUjianCbt::create([
            'ujian_cbt_id' => $ujian->id,
            'jadwal_ujian_cbt_id' => $jadwal->id,
            'ruang_kegiatan_ujian_cbt_id' => $ruangKegiatan->id,
            'kode' => 'LAB-1',
            'nama' => 'Labor Komputer 1',
            'lokasi' => 'Lantai 1',
            'kapasitas' => 30,
            'pengawas_utama_pegawai_id' => $pengawas->id,
            'status_bukti' => 'belum_diunggah',
            'status' => 'siap',
        ]);
        $peserta = PesertaUjianCbt::create([
            'ujian_cbt_id' => $ujian->id,
            'kelas_ujian_cbt_id' => $kelasUjian->id,
            'ruang_ujian_cbt_id' => $ruangOperasional->id,
            'anggota_kelas_id' => $anggota->id,
            'nomor_peserta' => 'UT-26001',
            'nomor_meja' => 1,
            'status' => 'aktif',
            'status_kehadiran_ujian' => 'belum_absen',
            'menit_tersisa' => 90,
            'perangkat_terakhir' => 'android-device-001',
        ]);

        return [
            'akun_pengawas' => $akunPengawas,
            'akun_lain' => $akunLain,
            'jadwal' => $jadwal,
            'paket' => $ujian,
            'penugasan' => $penugasan,
            'ruang_operasional' => $ruangOperasional,
            'peserta' => $peserta,
        ];
    }

    private function token(Pengguna $pengguna): string
    {
        return $pengguna->createToken('Pixel Pengawas', ['mobile'])->plainTextToken;
    }
}
