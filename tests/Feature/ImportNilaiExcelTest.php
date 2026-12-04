<?php

namespace Tests\Feature;

use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\JenisUjianCbt;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PublikasiNilaiSiswa;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class ImportNilaiExcelTest extends TestCase
{
    use RefreshDatabase;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function test_ekspor_dapat_diimpor_dengan_identitas_baris_nol_dan_catatan_yang_tetap_utuh(): void
    {
        $d = $this->data();
        $publikasi = PublikasiNilaiSiswa::create([
            'guru_mata_pelajaran_id' => $d['penugasan']->id, 'semester' => 'ganjil',
            'dipublikasikan' => true, 'dipublikasikan_pada' => now(),
        ]);
        $parameter = $this->parameter($d);
        $this->get(route('input-nilai.kolektif', [...$parameter, 'kelas_id' => $d['kelas']->id]))->assertOk()->assertSeeText('Impor Excel');
        $this->capture('impor', $this->get(route('input-nilai.impor.create', $parameter))->assertOk()->getContent());

        $unggah = $this->unggah($d, $this->ekspor($d), function (DOMDocument $doc, ZipArchive $zip) {
            $this->isi($doc, 'D6', '0', 's');
            $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="'.self::NS.'"><si><r><t>87,</t></r><r><t>25</t></r></si></sst>');
            $this->isi($doc, 'D7', '0');
            $this->isi($doc, 'E6', null);
            $this->isi($doc, 'E7', '92.450000000000003');
            $this->isi($doc, 'F6', '100', 'n', '100');
            $this->tukarBaris($doc, 6, 7);
        });
        $pratinjau = $unggah->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->assertDatabaseCount('nilai_siswa', 2);
        $this->assertTrue($publikasi->fresh()->dipublikasikan);
        $respons = $this->get($pratinjau)->assertOk()->assertSee('Alya Contoh')->assertSee('Bima Contoh')
            ->assertSee('87,25')->assertSee('92,45')->assertSee('0,00')->assertSeeText('Simpan sebagai draf');
        $this->capture('impor-pratinjau', $respons->getContent());

        $simpan = $this->post($pratinjau)->assertRedirect()->assertSessionHasNoErrors();
        $this->get($simpan->headers->get('Location'))->assertOk()->assertSeeText('3 nilai dari Excel disimpan sebagai draf.')
            ->assertSeeText('perlu dipublikasikan ulang');
        $this->assertNilai($d['formatif'], $d['siswa'][0], 87.25, 'Catatan guru');
        $this->assertNilai($d['formatif'], $d['siswa'][1], 0);
        $this->assertNilai($d['sumatif'], $d['siswa'][0], 76);
        $this->assertNilai($d['sumatif'], $d['siswa'][1], 92.45);
        $this->assertDatabaseCount('nilai_siswa', 4);
        $this->assertFalse($publikasi->fresh()->dipublikasikan);
        $this->post($pratinjau)->assertRedirect(route('input-nilai.kolektif'))->assertSessionHasErrors('berkas_excel');
    }

    public function test_impor_menolak_file_lama_salah_semester_dan_komponen_di_luar_cakupan(): void
    {
        $d = $this->data();
        $ekspor = $this->ekspor($d);
        $this->unggah($d, $ekspor, fn ($doc, $zip) => $zip->deleteName('xl/worksheets/sheet3.xml'))
            ->assertSessionHasErrors('berkas_excel');
        $this->unggah($d, $ekspor, fn () => null, ['semester' => 'genap'])
            ->assertSessionHasErrors(['berkas_excel' => 'Kelas, mata pelajaran, tahun pelajaran, semester, atau jenis penilaian pada file tidak sesuai dengan pilihan ini.']);
        $kelasLain = Kelas::create(['tahun_pelajaran_id' => $d['tahun']->id, 'nama' => 'VIII.B', 'tingkat' => 8, 'aktif' => true]);
        $lain = $d['penugasan']->replicate()->fill(['kelas_id' => $kelasLain->id]);
        $lain->save();
        $this->unggah($d, $ekspor, fn () => null, ['guru_mata_pelajaran_id' => $lain->id])->assertSessionHasErrors('berkas_excel');

        $this->actingAs($this->guru('guru-lain'));
        $this->get(route('input-nilai.impor.create', $this->parameter($d)))->assertNotFound();
        $this->unggah($d, $ekspor, fn () => null)->assertNotFound();
        $this->assertDatabaseCount('nilai_siswa', 2);
    }

    public function test_impor_excel_lama_dan_baru_tetap_membaca_id_komponen_setelah_diurutkan(): void
    {
        $d = $this->data();
        $d['formatif']->update(['tanggal_penilaian' => '2026-09-12']);
        $kedua = $this->komponen($d['penugasan'], 'formatif', 'Formatif berikutnya');
        $kedua->update(['tanggal_penilaian' => '2026-09-13']);
        $lama = $this->ekspor($d);
        $params = [...$this->parameter($d), 'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelas']->id];
        $sidik = $this->get(route('input-nilai.kolektif', $params))->assertOk()->viewData('sidikUrutan');
        $this->patch(route('input-nilai.kolektif.urutan'), [...$params, 'sidik' => $sidik,
            'urutan' => [$kedua->id, $d['formatif']->id, $d['sumatif']->id]])->assertSessionHasNoErrors();

        $pratinjau = $this->unggah($d, $lama, fn ($doc) => $this->isi($doc, 'D6', '89,50'))
            ->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->post($pratinjau)->assertSessionHasNoErrors();
        $this->assertNilai($d['formatif'], $d['siswa'][0], 89.5, 'Catatan guru');
        $this->assertDatabaseMissing('nilai_siswa', ['komponen_nilai_id' => $kedua->id]);

        $pratinjau = $this->unggah($d, $this->ekspor($d), fn ($doc) => $this->isi($doc, 'D6', '93'))
            ->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->post($pratinjau)->assertSessionHasNoErrors();
        $this->assertNilai($kedua, $d['siswa'][0], 93);
        $this->assertNilai($d['formatif'], $d['siswa'][0], 89.5, 'Catatan guru');
    }

    public function test_kesalahan_nilai_rumus_cbt_dan_sts_final_menahan_seluruh_impor(): void
    {
        $d = $this->data();
        $sts = $this->komponen($d['penugasan'], 'sts', 'STS final');
        $sts->forceFill(['sts_manual_difinalisasi_pada' => now()])->save();
        $sas = $this->komponen($d['penugasan'], 'sas_saj', 'SAS CBT');
        $ujian = UjianCbt::create([
            'jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'SAS')->value('id'), 'tahun_pelajaran_id' => $d['tahun']->id,
            'mata_pelajaran_id' => $d['penugasan']->mata_pelajaran_id, 'kode' => 'UJI-IMPOR', 'nama' => 'SAS',
            'semester' => 'ganjil', 'alur' => 'terpusat', 'tingkat' => 8, 'status' => 'terjadwal',
        ]);
        $ujian->kelasUjianCbt()->create(['kelas_id' => $d['kelas']->id, 'komponen_nilai_id' => $sas->id]);
        $pratinjau = $this->unggah($d, $this->ekspor($d), function (DOMDocument $doc) {
            $this->isi($doc, 'D6', '100.01');
            $this->isi($doc, 'D7', '90');
            $this->isi($doc, 'E6', '80', 'n', '40+40');
            $this->isi($doc, 'F6', '88');
            $this->isi($doc, 'G6', '99');
        })->assertRedirect()->headers->get('Location');
        $respons = $this->get($pratinjau)->assertOk()->assertSeeText('D6')->assertSeeText('maksimal dua angka desimal')
            ->assertSeeText('bukan rumus')->assertSeeText('STS sudah final')->assertSeeText('Dikelola melalui CBT');
        $this->capture('impor-kesalahan', $respons->getContent());
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');
        $this->assertDatabaseCount('nilai_siswa', 2);
        $this->assertNilai($d['formatif'], $d['siswa'][0], 80, 'Catatan guru');
    }

    public function test_nilai_asesmen_kelas_cbt_tetap_tidak_bisa_diimpor_dari_excel(): void
    {
        $d = $this->data();
        $ujian = UjianCbt::create([
            'jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'ASESMEN_KELAS')->value('id'),
            'tahun_pelajaran_id' => $d['tahun']->id, 'mata_pelajaran_id' => $d['penugasan']->mata_pelajaran_id,
            'kode' => 'ASESMEN-IMPOR', 'nama' => 'Asesmen Kelas CBT', 'semester' => 'ganjil',
            'alur' => 'kelas', 'tingkat' => 8, 'status' => 'selesai', 'tanggal_selesai' => now()->subDay(),
        ]);
        $ujian->kelasUjianCbt()->create(['kelas_id' => $d['kelas']->id, 'komponen_nilai_id' => $d['sumatif']->id]);
        $pratinjau = $this->unggah($d, $this->ekspor($d), fn ($doc) => $this->isi($doc, 'E6', '98'))
            ->assertRedirect()->headers->get('Location');
        $this->get($pratinjau)->assertOk()->assertSeeText('Dikelola melalui CBT. Nilai tidak dapat diimpor.');
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');
        $this->assertDatabaseMissing('nilai_siswa', ['komponen_nilai_id' => $d['sumatif']->id, 'nilai' => 98]);
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 0);
    }

    public function test_file_lama_tidak_menimpa_nilai_yang_berubah_sebelum_atau_setelah_pratinjau(): void
    {
        $d = $this->data();
        $ekspor = $this->ekspor($d);
        $nilai = $d['formatif']->nilaiSiswa()->firstOrFail();
        $nilai->update(['nilai' => 85]);
        $pratinjau = $this->unggah($d, $ekspor, fn ($doc) => $this->isi($doc, 'D6', '89'))
            ->assertRedirect()->headers->get('Location');
        $this->get($pratinjau)->assertOk()->assertSeeText('sudah berubah sejak file diunduh');
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');

        $pratinjau = $this->unggah($d, $ekspor, function ($doc) {
            $this->isi($doc, 'D7', '92');
            $this->isi($doc, 'E6', '95');
        })->assertRedirect()->headers->get('Location');
        $this->get($pratinjau)->assertOk()->assertSeeText('92,00')->assertDontSeeText('sudah berubah sejak file diunduh');
        $d['sumatif']->nilaiSiswa()->firstOrFail()->update(['nilai' => 90]);
        $this->post($pratinjau)->assertSessionHasErrors('sel.0');
        $this->assertDatabaseCount('nilai_siswa', 2);
        $this->assertNilai($d['formatif'], $d['siswa'][0], 85, 'Catatan guru');
        $this->assertNilai($d['sumatif'], $d['siswa'][0], 90);
    }

    public function test_komponen_cbt_tanpa_tautan_ditolak_saat_pratinjau_dan_konfirmasi_excel(): void
    {
        $d = $this->data();
        $sas = $this->komponen($d['penugasan'], 'sas_saj', 'SAS lama');
        $berkas = $this->ekspor($d);
        $isiSas = fn ($doc) => $this->isi($doc, 'F6', '88');
        $pratinjauLama = $this->unggah($d, $berkas, $isiSas)->assertRedirect()->headers->get('Location');
        $this->get($pratinjauLama)->assertOk()->assertSeeText('88,00');
        $sas->forceFill(['dikelola_cbt_terpusat' => true])->save();

        $this->post($pratinjauLama)->assertSessionHasErrors('sel.0');
        $pratinjauBaru = $this->unggah($d, $berkas, $isiSas)->assertRedirect()->headers->get('Location');
        $this->get($pratinjauBaru)->assertOk()->assertSeeText(KomponenNilai::CBT_BELUM_TERTAUT);
        $this->post($pratinjauBaru)->assertSessionHasErrors('berkas_excel');
        $this->assertDatabaseMissing('nilai_siswa', ['komponen_nilai_id' => $sas->id]);
    }

    public function test_kolom_berubah_dan_identitas_utama_yang_salah_ditolak(): void
    {
        $d = $this->data();
        $ekspor = $this->ekspor($d);
        $this->unggah($d, $ekspor, fn ($doc) => $this->isi($doc, 'D8', (string) $d['sumatif']->id))
            ->assertSessionHasErrors(['berkas_excel' => 'Urutan kolom komponen berubah. Gunakan susunan asli file ekspor NUSA.']);
        $pratinjau = $this->unggah($d, $ekspor, fn ($doc) => $this->isi($doc, 'B6', 'Siswa lain', 'inlineStr'))
            ->assertRedirect()->headers->get('Location');
        $this->get($pratinjau)->assertOk()->assertSeeText('Identitas siswa tidak cocok');
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');
        $this->assertDatabaseCount('nilai_siswa', 2);
    }

    public function test_pratinjau_hanya_untuk_akun_asal_dan_kedaluwarsa(): void
    {
        $d = $this->data();
        $pratinjau = $this->unggah($d, $this->ekspor($d), fn ($doc) => $this->isi($doc, 'D6', '92'))
            ->assertRedirect()->headers->get('Location');
        $this->actingAs($this->guru('guru-lain'));
        $this->get($pratinjau)->assertRedirect(route('input-nilai.kolektif'));
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');
        $this->actingAs($d['guru']);
        $this->travel(31)->minutes();
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');
        $this->assertDatabaseCount('nilai_siswa', 2);
    }

    public function test_mapel_predikat_dapat_diimpor_dan_file_tanpa_perubahan_tidak_disimpan(): void
    {
        $d = $this->data();
        $d['penugasan']->mataPelajaran->update(['kelompok' => 'Pengembangan Diri']);
        $d['formatif']->nilaiSiswa()->update(['nilai' => null, 'predikat' => 'B']);
        $d['sumatif']->nilaiSiswa()->delete();
        $ekspor = $this->ekspor($d);
        $pratinjau = $this->unggah($d, $ekspor, fn () => null)->assertRedirect()->headers->get('Location');
        $this->get($pratinjau)->assertOk()->assertSeeText('Tidak ada perubahan nilai yang dapat diimpor.');
        $this->post($pratinjau)->assertSessionHasErrors('berkas_excel');

        $pratinjau = $this->unggah($d, $ekspor, fn ($doc) => $this->isi($doc, 'D6', 'sb', 'inlineStr'))
            ->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->post($pratinjau)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('nilai_siswa', [
            'komponen_nilai_id' => $d['formatif']->id, 'siswa_id' => $d['siswa'][0]->id,
            'nilai' => null, 'predikat' => 'SB', 'catatan' => 'Catatan guru',
        ]);
    }

    private function data(): array
    {
        $guru = $this->guru('guru-impor-nilai');
        $this->actingAs($guru);
        $tahun = TahunPelajaran::create(['nama' => '2026/2027', 'aktif' => true]);
        $kelas = Kelas::create(['tahun_pelajaran_id' => $tahun->id, 'nama' => 'VIII.A Bilingual', 'tingkat' => 8, 'aktif' => true]);
        $mapel = MataPelajaran::create(['nama' => 'Informatika', 'aktif' => true]);
        $penugasan = GuruMataPelajaran::create([
            'kelas_id' => $kelas->id, 'tahun_pelajaran_id' => $tahun->id, 'pegawai_id' => $guru->pegawai_id,
            'mata_pelajaran_id' => $mapel->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true,
        ]);
        $formatif = $this->komponen($penugasan, 'formatif', 'Penerapan bilangan biner dalam sistem komputer');
        $sumatif = $this->komponen($penugasan, 'sumatif', 'Sumatif harian 1');
        $siswa = [];
        foreach (['Alya Contoh', 'Bima Contoh'] as $i => $nama) {
            $murid = Siswa::create(['nama_lengkap' => $nama, 'nis' => 'IMP-0'.$i, 'aktif' => true]);
            AnggotaKelas::create(['kelas_id' => $kelas->id, 'tahun_pelajaran_id' => $tahun->id, 'siswa_id' => $murid->id, 'nomor_absen' => $i + 1, 'status_keanggotaan' => 'aktif']);
            $siswa[] = $murid;
        }
        $formatif->nilaiSiswa()->create(['siswa_id' => $siswa[0]->id, 'nilai' => 80, 'catatan' => 'Catatan guru']);
        $sumatif->nilaiSiswa()->create(['siswa_id' => $siswa[0]->id, 'nilai' => 76]);

        return compact('guru', 'tahun', 'kelas', 'penugasan', 'formatif', 'sumatif', 'siswa');
    }

    private function guru(string $username): Pengguna
    {
        $pegawai = Pegawai::create(['nama_lengkap' => 'Guru Uji Excel', 'aktif' => true]);
        $guru = Pengguna::create(['pegawai_id' => $pegawai->id, 'nama' => $pegawai->nama_lengkap, 'username' => $username,
            'kata_sandi' => 'test-pass', 'peran' => 'pegawai', 'aktif' => true, 'wajib_ganti_kata_sandi' => false]);
        $guru->daftarPeran()->attach(Peran::where('kode', 'guru_mapel')->firstOrFail());

        return $guru;
    }

    private function komponen(GuruMataPelajaran $penugasan, string $jenis, string $nama): KomponenNilai
    {
        return $penugasan->komponenNilai()->create(['nama' => $nama, 'jenis_komponen' => $jenis, 'semester' => 'ganjil', 'aktif' => true]);
    }

    private function parameter(array $d): array
    {
        return ['guru_mata_pelajaran_id' => $d['penugasan']->id, 'semester' => 'ganjil'];
    }

    private function ekspor(array $d): string
    {
        return $this->get(route('input-nilai.kolektif.export', $this->parameter($d)))->assertOk()->streamedContent();
    }

    private function unggah(array $d, string $berkas, callable $edit, array $opsi = []): TestResponse
    {
        $nama = tempnam(sys_get_temp_dir(), 'uji-impor-');
        file_put_contents($nama, $berkas);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($nama));
            $doc = new DOMDocument;
            $doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));
            $edit($doc, $zip);
            $zip->addFromString('xl/worksheets/sheet1.xml', $doc->saveXML());
            $this->assertTrue($zip->close());
            $parameter = array_replace($this->parameter($d), $opsi);

            return $this->from(route('input-nilai.impor.create', $parameter))->post(route('input-nilai.impor.unggah'), [
                ...$parameter, 'berkas_excel' => new UploadedFile($nama, 'nilai-ujian.xlsx', test: true),
            ]);
        } finally {
            unlink($nama);
        }
    }

    private function isi(DOMDocument $doc, string $alamat, ?string $nilai, string $tipe = 'n', ?string $rumus = null): void
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('x', self::NS);
        $sel = $xpath->query('//x:c[@r="'.$alamat.'"]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $sel, $alamat);
        $sel->setAttribute('t', $tipe);
        while ($sel->firstChild) {
            $sel->removeChild($sel->firstChild);
        }
        if ($rumus !== null) {
            $sel->appendChild($doc->createElementNS(self::NS, 'f', $rumus));
        }
        if ($nilai !== null && $tipe === 'inlineStr') {
            $sel->appendChild($doc->createElementNS(self::NS, 'is'))->appendChild($doc->createElementNS(self::NS, 't', $nilai));
        } elseif ($nilai !== null) {
            $sel->appendChild($doc->createElementNS(self::NS, 'v', $nilai));
        }
    }

    private function tukarBaris(DOMDocument $doc, int $satu, int $dua): void
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('x', self::NS);
        $atas = $xpath->query('//x:row[@r="'.$satu.'"]')->item(0);
        $bawah = $xpath->query('//x:row[@r="'.$dua.'"]')->item(0);
        foreach ([[$atas, $dua], [$bawah, $satu]] as [$row, $nomor]) {
            $row->setAttribute('r', (string) $nomor);
            foreach ($xpath->query('x:c', $row) as $sel) {
                $sel->setAttribute('r', rtrim($sel->getAttribute('r'), '0123456789').$nomor);
            }
        }
        $atas->parentNode->insertBefore($bawah, $atas);
    }

    private function assertNilai(KomponenNilai $komponen, Siswa $siswa, float $nilai, ?string $catatan = null): void
    {
        $this->assertDatabaseHas('nilai_siswa', ['komponen_nilai_id' => $komponen->id, 'siswa_id' => $siswa->id, 'nilai' => $nilai, 'catatan' => $catatan]);
    }

    private function capture(string $nama, string $html): void
    {
        if (getenv('NUSA_CAPTURE_NILAI_UI')) {
            $dir = storage_path('framework/testing/input-nilai');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/'.$nama.'.html', $html);
        }
    }
}
