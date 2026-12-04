<?php

namespace Tests\Feature;

use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\JenisUjianCbt;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\RiwayatRemedialAsesmenKelas;
use App\Models\Siswa;
use App\Models\SkemaBobotNilai;
use App\Models\SoalCbt;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use App\Services\Cbt\TerapkanNilaiCbtService;
use App\Services\Nilai\RekapNilaiRaporService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class RemedialAsesmenKelasTest extends TestCase
{
    use RefreshDatabase;

    public function test_remedial_asesmen_kelas_kolektif_memakai_nilai_tertinggi_di_rekap_dan_excel(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $halaman = $this->halaman($d);
        $baris = $halaman->assertSeeText('Remedial Asesmen Kelas CBT')
            ->assertSeeText('Sumatif Bangun Ruang Sisi Lengkung')
            ->assertSeeText('CBT terverifikasi')->assertSeeText('Nilai CBT belum masuk ke komponen.')
            ->assertSeeText('Nilai ini belum terverifikasi sebagai hasil CBT asesmen ini.')->viewData('baris');
        $this->assertCount(2, $baris->where('boleh', true));
        $this->assertFalse($baris[2]['boleh']);
        $this->assertFalse($baris[3]['boleh']);
        $this->capture('remedial-asesmen-kelas', $halaman->getContent());
        $nilaiAsli = $d['peserta'][0]->fresh()->nilaiSiswa;
        $awal = $nilaiAsli->updated_at->toISOString();

        $this->simpan($d, [
            $d['anggota'][0]->id => ['sidik' => $baris[0]['sidik'], 'nilai_remedial' => '82,25'],
            $d['anggota'][1]->id => ['sidik' => $baris[1]['sidik'], 'nilai_remedial' => '60'],
        ])->assertSessionHasNoErrors()->assertSessionHas('berhasil', fn ($pesan) => str_contains($pesan, '1 nilai yang dipakai berubah'));
        $this->capture('remedial-asesmen-kelas-tersimpan', $this->halaman($d)->getContent());
        $this->assertSame('68.00', $nilaiAsli->fresh()->nilai);
        $this->assertSame($awal, $nilaiAsli->fresh()->updated_at->toISOString());
        $this->assertSame('82.25', $nilaiAsli->fresh()->nilaiAkademik());
        $this->assertSame('84.00', $d['peserta'][1]->fresh()->nilaiSiswa->nilaiAkademik());
        $this->assertFalse($d['publikasi']->fresh()->dipublikasikan);
        $this->assertDatabaseHas('riwayat_remedial_asesmen_kelas', [
            'nilai_siswa_id' => $nilaiAsli->id, 'peserta_ujian_cbt_id' => $d['peserta'][0]->id,
            'dicatat_oleh_pengguna_id' => $d['guru']->id, 'nilai_cbt' => 68, 'nilai_remedial' => 82.25,
            'nilai_dipakai' => 82.25, 'alasan' => 'Remedial tertulis di kelas.',
        ]);
        $this->assertSame('2026-12-04', RiwayatRemedialAsesmenKelas::where('nilai_siswa_id', $nilaiAsli->id)->firstOrFail()->tanggal_remedial->toDateString());
        $this->assertDatabaseCount('riwayat_remedial_asesmen_kelas', 2);
        $this->assertDatabaseCount('riwayat_remedial_sts', 0);

        $rekap = app(RekapNilaiRaporService::class)->untukPenugasan($d['penugasan'], 'ganjil')['rekapNilai'];
        $this->assertSame(82.25, $rekap[0]['kategori']['sumatif']['rata']);
        $this->assertSame(82.25, $rekap[0]['nilai_akhir']);
        $this->assertSame(84.0, $rekap[1]['nilai_akhir']);
        $ekspor = $this->get(route('input-nilai.kolektif.export', ['guru_mata_pelajaran_id' => $d['penugasan']->id, 'semester' => 'ganjil']))->assertOk();
        $this->cekExcel($ekspor->streamedContent());

        $this->get(route('input-nilai.kolektif', [
            'kelas_id' => $d['kelas']->id, 'semester' => 'ganjil', 'guru_mata_pelajaran_id' => $d['penugasan']->id,
            'komponen' => [$d['komponen']->id],
        ]))->assertOk()->assertSeeText('82,25')->assertSeeText('Awal 68,00')
            ->assertSee(route('input-nilai.remedial-asesmen-kelas.index', $d['komponen']), false);
    }

    public function test_remedial_asesmen_kelas_menolak_nilai_manual_acuan_ganda_dan_skor_tidak_cocok(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $baris = $this->halaman($d)->viewData('baris');
        $isi = $this->isi($d, $baris, 0, '90');
        foreach ([2, 3] as $i) {
            $this->simpan($d, $isi + [$d['anggota'][$i]->id => ['sidik' => str_repeat('a', 64), 'nilai_remedial' => '97']])
                ->assertSessionHasErrors('siswa.'.$d['anggota'][$i]->id.'.nilai_remedial');
        }
        $this->simpan($d, $isi, '2026-12-01')->assertSessionHasErrors('siswa.'.$d['anggota'][0]->id.'.nilai_remedial');

        $d['peserta'][0]->fresh()->nilaiSiswa->update(['nilai' => 76]);
        $this->halaman($d)->assertSeeText('Nilai awal berbeda dari hasil CBT.');
        $this->simpan($d, $isi)->assertSessionHasErrors('siswa.'.$d['anggota'][0]->id.'.nilai_remedial');
        $d['ujian']->update(['tanggal_selesai' => now()->addHour()]);
        $this->simpan($d, $isi)->assertSessionHasErrors('remedial');
        $d['ujian']->update(['tanggal_selesai' => now()->subHour()]);

        $duplikat = $d['ujian']->replicate(['kode']);
        $duplikat->fill(['kode' => 'REMEDIAL-ACUAN-GANDA'])->save();
        $duplikat->kelasUjianCbt()->create(['kelas_id' => $d['kelas']->id, 'komponen_nilai_id' => $d['komponen']->id]);
        $this->halaman($d)->assertSeeText('Beberapa asesmen memakai komponen ini.')->assertDontSee('data-remedial-kolektif-nilai data-nilai-awal', false);
        $this->simpan($d, $isi)->assertSessionHasErrors('remedial');
        $this->assertDatabaseCount('riwayat_remedial_asesmen_kelas', 0);
        $this->assertNull($d['peserta'][1]->fresh()->nilaiSiswa->nilai_remedial_asesmen_kelas);
        $this->assertTrue($d['publikasi']->fresh()->dipublikasikan);
    }

    public function test_remedial_asesmen_kelas_melindungi_riwayat_dari_form_basi_dan_penerapan_ulang(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $baris = $this->halaman($d)->viewData('baris');
        $this->simpan($d, $this->isi($d, $baris, 0, '0'))->assertSessionHasNoErrors();
        $this->assertTrue($d['publikasi']->fresh()->dipublikasikan);
        $this->assertSame('0.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilai_remedial_asesmen_kelas);
        $this->assertSame('68.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilaiAkademik());
        $this->simpan($d, $this->isi($d, $baris, 0, '93'))->assertSessionHasErrors('siswa.'.$d['anggota'][0]->id.'.nilai_remedial');

        $this->simpan($d, $this->isi($d, $this->halaman($d)->viewData('baris'), 0, '93'))->assertSessionHasNoErrors();
        app(TerapkanNilaiCbtService::class)->terapkan($d['ujian'], $d['guru']->id);
        $nilai = $d['peserta'][0]->fresh()->nilaiSiswa;
        $this->assertSame('68.00', $nilai->nilai);
        $this->assertSame('93.00', $nilai->nilaiAkademik());
        $d['publikasi']->fresh()->update(['dipublikasikan' => true, 'dipublikasikan_pada' => now()]);

        $anggotaId = $d['anggota'][0]->id;
        $riwayat = $this->halaman($d, $anggotaId)->assertSeeText('Riwayat remedial: Alya Contoh')->assertSeeText('93,00');
        $this->post(route('input-nilai.remedial-asesmen-kelas.batalkan', [$d['komponen'], $anggotaId]), [
            'sidik' => $riwayat->viewData('dipilih')['sidik'], 'alasan' => 'Entri remedial tertukar.',
        ])->assertSessionHasNoErrors();
        $this->assertNull($nilai->fresh()->nilai_remedial_asesmen_kelas);
        $this->assertSame('68.00', $nilai->fresh()->nilaiAkademik());
        $this->assertFalse($d['publikasi']->fresh()->dipublikasikan);
        $this->assertDatabaseHas('riwayat_remedial_asesmen_kelas', [
            'nilai_siswa_id' => $nilai->id, 'nilai_cbt' => 68, 'nilai_remedial_sebelum' => 93,
            'nilai_remedial' => null, 'nilai_dipakai' => 68, 'alasan' => 'Entri remedial tertukar.',
        ]);
        $this->halaman($d, $anggotaId)->assertSeeText('Dibatalkan');
    }

    public function test_remedial_asesmen_kelas_dibatasi_penugasan_dan_tetap_terkunci_jika_tautan_terlepas(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $isi = $this->isi($d, $this->halaman($d)->viewData('baris'), 0, '92');
        $this->actingAs($this->guru('guru-lain'))->get(route('input-nilai.remedial-asesmen-kelas.index', $d['komponen']))->assertNotFound();
        $this->simpan($d, $isi)->assertNotFound();
        $this->actingAs($d['guru']);
        $this->simpan($d, $isi)->assertSessionHasNoErrors();
        $d['ujian']->kelasUjianCbt()->update(['komponen_nilai_id' => null]);
        $siswaId = $d['anggota'][0]->siswa_id;
        $this->post(route('input-nilai.store'), [
            'komponen_nilai_id' => $d['komponen']->id, 'nilai' => [$siswaId => '88'],
        ])->assertSessionHasErrors('nilai.'.$siswaId);
        $this->postJson(route('input-nilai.kolektif.store'), [
            'guru_mata_pelajaran_id' => $d['penugasan']->id, 'semester' => 'ganjil',
            'perubahan' => [['komponen_nilai_id' => $d['komponen']->id, 'siswa_id' => $siswaId, 'nilai' => '88', 'nilai_awal' => '68.00']],
        ])->assertUnprocessable()->assertJsonValidationErrors('sel.0');
        $this->assertSame('92.00', $d['peserta'][0]->fresh()->nilaiSiswa->nilaiAkademik());
    }

    private function data(): array
    {
        $this->travelTo(now()->setDate(2026, 12, 4)->setTime(14, 0));
        $tahun = TahunPelajaran::create(['nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2027-06-30', 'aktif' => true]);
        $kelas = Kelas::create(['nama' => 'IX.D', 'tingkat' => 9, 'tahun_pelajaran_id' => $tahun->id, 'aktif' => true]);
        $mapel = MataPelajaran::create(['nama' => 'Matematika', 'kode' => 'MTK', 'kkm' => 90, 'aktif' => true]);
        $guru = $this->guru('guru-matematika');
        $penugasan = GuruMataPelajaran::create([
            'kelas_id' => $kelas->id, 'mata_pelajaran_id' => $mapel->id, 'pegawai_id' => $guru->pegawai_id,
            'tahun_pelajaran_id' => $tahun->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true,
        ]);
        $komponen = $penugasan->komponenNilai()->create(['nama' => 'Sumatif Bangun Ruang Sisi Lengkung', 'jenis_komponen' => 'sumatif', 'semester' => 'ganjil', 'aktif' => true]);
        SkemaBobotNilai::create([
            'tahun_pelajaran_id' => $tahun->id, 'semester' => 'ganjil', 'tingkat' => 9,
            'bobot_formatif' => 0, 'bobot_sumatif' => 100, 'bobot_sts' => 0, 'bobot_sas_saj' => 0, 'aktif' => true,
        ]);
        $ujian = UjianCbt::create([
            'jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'ASESMEN_KELAS')->value('id'),
            'tahun_pelajaran_id' => $tahun->id, 'mata_pelajaran_id' => $mapel->id, 'dibuat_oleh_pengguna_id' => $guru->id,
            'kode' => 'KELAS-REMEDIAL', 'nama' => $komponen->nama, 'semester' => 'ganjil', 'tingkat' => 9, 'alur' => 'kelas',
            'tanggal_mulai' => '2026-12-02 12:00:00', 'tanggal_selesai' => '2026-12-02 13:00:00', 'status' => 'selesai', 'jumlah_soal' => 1,
        ]);
        $tujuan = $ujian->kelasUjianCbt()->create(['kelas_id' => $kelas->id, 'komponen_nilai_id' => $komponen->id]);
        $soal = SoalCbt::create([
            'tahun_pelajaran_id' => $tahun->id, 'mata_pelajaran_id' => $mapel->id, 'tingkat' => 9, 'kode' => 'REMEDIAL-1',
            'jenis_soal' => 'uraian', 'pertanyaan' => 'Jelaskan hasil perhitungan volume.', 'skor_maksimal' => 100,
            'status' => 'siap', 'aktif' => true,
        ]);
        $soalUjian = $ujian->soalUjianCbt()->create(['soal_cbt_id' => $soal->id, 'nomor_urut' => 1, 'bobot' => 100]);
        $anggota = $peserta = [];
        foreach (['Alya Contoh', 'Bima Contoh', 'Citra Contoh', 'Dani Contoh'] as $i => $nama) {
            $siswa = Siswa::create(['nama_lengkap' => $nama, 'nis' => 'UJI-REMEDIAL-'.$i, 'aktif' => true]);
            $anggota[$i] = AnggotaKelas::create([
                'kelas_id' => $kelas->id, 'tahun_pelajaran_id' => $tahun->id, 'siswa_id' => $siswa->id,
                'nomor_absen' => $i + 1, 'status_keanggotaan' => 'aktif',
            ]);
            $peserta[$i] = $tujuan->pesertaUjianCbt()->create([
                'ujian_cbt_id' => $ujian->id, 'anggota_kelas_id' => $anggota[$i]->id, 'nomor_peserta' => 'UJIAN-'.$i,
                'status' => $i < 2 ? 'selesai' : 'aktif', 'waktu_selesai' => $i < 2 ? '2026-12-02 12:54:00' : null,
            ]);
            if ($i < 2) {
                $peserta[$i]->jawabanPesertaUjianCbt()->create([
                    'soal_ujian_cbt_id' => $soalUjian->id, 'soal_cbt_id' => $soal->id,
                    'jawaban' => ['teks' => 'Hasil pengerjaan simulasi.'], 'skor' => [68, 84][$i],
                ]);
            }
        }
        app(TerapkanNilaiCbtService::class)->terapkan($ujian, $guru->id);
        $komponen->nilaiSiswa()->create(['siswa_id' => $anggota[2]->siswa_id, 'nilai' => 70, 'catatan' => 'Ujian manual']);
        $peserta[3]->update(['status' => 'selesai']);
        $publikasi = $penugasan->publikasiNilaiSiswa()->create(['semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);

        return compact('guru', 'kelas', 'penugasan', 'komponen', 'ujian', 'anggota', 'peserta', 'publikasi');
    }

    private function guru(string $username): Pengguna
    {
        $pegawai = Pegawai::create(['nama_lengkap' => 'Guru Uji Matematika', 'aktif' => true]);
        $guru = Pengguna::create([
            'pegawai_id' => $pegawai->id, 'nama' => 'Guru Uji Matematika', 'username' => $username,
            'kata_sandi' => 'test-pass', 'peran' => 'pegawai', 'aktif' => true, 'wajib_ganti_kata_sandi' => false,
        ]);
        $guru->daftarPeran()->attach(Peran::where('kode', 'guru_mapel')->firstOrFail());

        return $guru;
    }

    private function halaman(array $d, ?int $anggotaId = null)
    {
        return $this->get(route('input-nilai.remedial-asesmen-kelas.index', [$d['komponen'], 'anggota_id' => $anggotaId]))->assertOk();
    }

    private function simpan(array $d, array $isi, string $tanggal = '2026-12-04')
    {
        return $this->post(route('input-nilai.remedial-asesmen-kelas.store', $d['komponen']), [
            'siswa' => $isi, 'tanggal_remedial' => $tanggal, 'alasan' => 'Remedial tertulis di kelas.',
        ]);
    }

    private function isi(array $d, $baris, int $index, string $nilai): array
    {
        return [$d['anggota'][$index]->id => ['sidik' => $baris[$index]['sidik'], 'nilai_remedial' => $nilai]];
    }

    private function capture(string $nama, string $html): void
    {
        if (getenv('NUSA_CAPTURE_NILAI_UI')) {
            $dir = storage_path('framework/testing/input-nilai');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/'.$nama.'.html', $html);
        }
    }

    private function cekExcel(string $isi): void
    {
        $nama = tempnam(sys_get_temp_dir(), 'asesmen-remedial-');
        file_put_contents($nama, $isi);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($nama));
            $lembar = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $lembar->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            foreach (['D6' => 82.25, 'E6' => 82.25, 'D7' => 84.0, 'E7' => 84.0] as $sel => $nilai) {
                $this->assertSame($nilai, (float) $lembar->xpath('//x:c[@r="'.$sel.'"]/x:v')[0], $sel);
            }
            $this->assertNotEmpty($lembar->xpath('//x:c[@r="E6"]/x:f'));
            $zip->close();
        } finally {
            unlink($nama);
        }
    }
}
