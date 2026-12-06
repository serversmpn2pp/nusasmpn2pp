<?php

namespace Tests\Feature;

use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\JenisUjianCbt;
use App\Models\Kelas;
use App\Models\KelasUjianCbt;
use App\Models\KomponenNilai;
use App\Models\MataPelajaran;
use App\Models\NilaiSiswa;
use App\Models\Pegawai;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PesertaUjianCbt;
use App\Models\PublikasiNilaiSiswa;
use App\Models\Siswa;
use App\Models\SkemaBobotNilai;
use App\Models\SoalCbt;
use App\Models\TahunPelajaran;
use App\Models\UjianCbt;
use App\Services\Cbt\TerapkanNilaiCbtService;
use App\Services\Nilai\RekapNilaiRaporService;
use App\Support\PenulisExcelNilaiRapor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use SimpleXMLElement;
use Tests\TestCase;
use ZipArchive;

class InputNilaiFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_awal_memilih_tahun_aktif_dan_semester_saat_ini_dalam_cakupan_guru(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index'))->assertOk()
            ->assertViewHas('filter', ['tahun_pelajaran_id' => $d['tahun']->id, 'semester' => 'ganjil', 'kelas_id' => null, 'jenis_komponen' => 'semua', 'urut_tanggal' => 'terbaru'])
            ->assertViewHas('daftarKomponenNilai', fn ($items) => $items->pluck('id')->sort()->values()->all() === collect([$d['formatif']->id, $d['sts']->id, $d['formatifB']->id])->sort()->values()->all())
            ->assertViewHas('kelas', fn ($items) => $items->pluck('id')->all() === [$d['kelasA']->id, $d['kelasB']->id])
            ->assertDontSee('Komponen guru lain')->assertDontSee('Komponen nonaktif')->assertDontSee('Penugasan nonaktif');
    }

    public function test_kelas_dan_jenis_menyaring_komponen_tanpa_membuka_nilai_secara_otomatis(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index', $this->filter($d)))->assertOk()
            ->assertViewHas('daftarKomponenNilai', fn ($items) => $items->pluck('id')->all() === [$d['formatif']->id])
            ->assertViewHas('komponenDipilih', null)->assertViewHas('anggotaKelas', fn ($items) => $items->isEmpty())
            ->assertSee('1 komponen tersedia')->assertDontSee('Nilai siswa B');
    }

    public function test_semua_tahun_semester_kelas_dan_jenis_tetap_dibatasi_penugasan_guru(): void
    {
        $d = $this->data();
        $response = $this->actingAs($d['guru'])->get(route('input-nilai.index', ['tahun_pelajaran_id' => '', 'semester' => 'semua', 'kelas_id' => '', 'jenis_komponen' => 'semua']));
        $response->assertOk()->assertViewHas('daftarKomponenNilai', fn ($items) => $items->count() === 5)
            ->assertViewHas('kelas', fn ($items) => $items->count() === 3)
            ->assertSee('Formatif tahun sebelumnya')->assertSee('Formatif genap')
            ->assertDontSee('Komponen guru lain')->assertDontSee('Penugasan nonaktif');
    }

    public function test_tautan_langsung_komponen_lama_mengisi_filter_dan_mempertahankan_siswa_yang_tepat(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index', ['komponen_nilai_id' => $d['lama']->id]))
            ->assertOk()->assertViewHas('komponenDipilih', fn ($item) => $item->id === $d['lama']->id)
            ->assertViewHas('filter', ['tahun_pelajaran_id' => $d['tahunLama']->id, 'semester' => 'genap', 'kelas_id' => $d['kelasLama']->id, 'jenis_komponen' => 'formatif', 'urut_tanggal' => 'terbaru']);
    }

    public function test_komponen_yang_tidak_cocok_dengan_filter_dikosongkan(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id, ...$this->filter($d, ['kelas_id' => $d['kelasB']->id])]))
            ->assertOk()->assertViewHas('komponenDipilih', null)->assertViewHas('komponenNilaiId', null)
            ->assertViewHas('daftarKomponenNilai', fn ($items) => $items->pluck('id')->all() === [$d['formatifB']->id])
            ->assertViewHas('anggotaKelas', fn ($items) => $items->isEmpty());
    }

    public function test_komponen_yang_masih_cocok_tetap_terpilih_saat_filter_diperluas(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id, ...$this->filter($d, ['kelas_id' => '', 'jenis_komponen' => 'semua'])]))
            ->assertOk()->assertViewHas('komponenDipilih', fn ($item) => $item->id === $d['formatif']->id)
            ->assertViewHas('anggotaKelas', fn ($items) => $items->pluck('siswa_id')->all() === [$d['siswa']->id]);
    }

    public function test_filter_dan_id_komponen_tidak_menembus_penugasan_guru(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index', $this->filter($d, ['kelas_id' => $d['kelasLain']->id])))->assertNotFound();
        $this->get(route('input-nilai.index', ['komponen_nilai_id' => $d['asing']->id]))->assertNotFound();
        $this->post(route('input-nilai.store'), ['komponen_nilai_id' => $d['asing']->id, 'nilai' => [$d['siswa']->id => '100']])->assertNotFound();
        $this->assertDatabaseCount('nilai_siswa', 1);
    }

    public function test_administrator_dapat_memfilter_penugasan_semua_guru(): void
    {
        $d = $this->data();
        $admin = Pengguna::create(['nama' => 'Admin Nilai', 'username' => 'admin-filter-nilai', 'kata_sandi' => 'rahasia', 'peran' => 'administrator', 'aktif' => true, 'wajib_ganti_kata_sandi' => false]);
        $this->actingAs($admin)->get(route('input-nilai.index', $this->filter($d, ['kelas_id' => $d['kelasLain']->id])))
            ->assertOk()->assertViewHas('daftarKomponenNilai', fn ($items) => $items->pluck('id')->all() === [$d['asing']->id]);
    }

    public function test_simpan_nilai_desimal_menjaga_seluruh_filter_dan_tidak_mengubah_kelas_lain(): void
    {
        $d = $this->data();
        $filter = $this->filter($d);
        $this->actingAs($d['guru'])->post(route('input-nilai.store'), ['komponen_nilai_id' => $d['formatif']->id, 'filter' => $filter, 'nilai' => [$d['siswa']->id => '87,50'], 'catatan' => [$d['siswa']->id => 'Baik']])
            ->assertSessionHasNoErrors()->assertRedirect(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id, ...$filter]));
        $this->assertDatabaseHas('nilai_siswa', ['komponen_nilai_id' => $d['formatif']->id, 'siswa_id' => $d['siswa']->id, 'nilai' => 87.5, 'catatan' => 'Baik']);
        $this->assertDatabaseMissing('nilai_siswa', ['siswa_id' => $d['siswaB']->id]);
    }

    public function test_pilihan_semua_tetap_semua_setelah_menyimpan(): void
    {
        $d = $this->data();
        $filter = ['tahun_pelajaran_id' => '', 'semester' => 'semua', 'kelas_id' => '', 'jenis_komponen' => 'semua'];
        $response = $this->actingAs($d['guru'])->post(route('input-nilai.store'), ['komponen_nilai_id' => $d['formatif']->id, 'filter' => $filter, 'nilai' => [$d['siswa']->id => '88.25']]);
        $response->assertRedirect(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id, ...$filter]));
        $this->get($response->headers->get('Location'))->assertOk()
            ->assertViewHas('filter', ['tahun_pelajaran_id' => null, 'semester' => 'semua', 'kelas_id' => null, 'jenis_komponen' => 'semua', 'urut_tanggal' => 'terbaru'])
            ->assertViewHas('daftarKomponenNilai', fn ($items) => $items->count() === 5);
    }

    public function test_filter_dan_isian_tetap_ada_setelah_validasi_nilai_gagal(): void
    {
        $d = $this->data();
        $filter = $this->filter($d, ['kelas_id' => '', 'jenis_komponen' => 'semua']);
        $this->actingAs($d['guru'])->from(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]))
            ->post(route('input-nilai.store'), ['komponen_nilai_id' => $d['formatif']->id, 'filter' => $filter, 'nilai' => [$d['siswa']->id => '101'], 'catatan' => [$d['siswa']->id => 'Belum disimpan']])
            ->assertSessionHasErrors('nilai.'.$d['siswa']->id);
        $response = $this->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]));
        $response->assertOk()->assertViewHas('filter', ['tahun_pelajaran_id' => $d['tahun']->id, 'semester' => 'ganjil', 'kelas_id' => null, 'jenis_komponen' => 'semua', 'urut_tanggal' => 'terbaru'])
            ->assertSee('value="101"', false)->assertSee('value="Belum disimpan"', false)->assertSee('data-saved-value="80,00"', false);
        $this->assertDatabaseHas('nilai_siswa', ['komponen_nilai_id' => $d['formatif']->id, 'siswa_id' => $d['siswa']->id, 'nilai' => 80]);
    }

    public function test_publikasi_dan_jadikan_draf_mempertahankan_filter(): void
    {
        $d = $this->data();
        $filter = $this->filter($d, ['kelas_id' => '', 'jenis_komponen' => 'semua']);
        $body = ['komponen_nilai_id' => $d['formatif']->id, 'filter' => $filter];
        foreach (['publikasikan', 'jadikan-draf'] as $action) {
            $this->actingAs($d['guru'])->patch(route('publikasi-nilai.'.$action, [$d['mapelA'], 'ganjil']), $body)
                ->assertSessionHasNoErrors()->assertRedirect(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id, ...$filter]));
        }
        $this->assertDatabaseHas('publikasi_nilai_siswa', ['guru_mata_pelajaran_id' => $d['mapelA']->id, 'dipublikasikan' => false]);
    }

    public function test_filter_tidak_valid_ditolak_sebelum_simpan_atau_publikasi(): void
    {
        $d = $this->data();
        foreach (['semester' => 'semester-3', 'jenis_komponen' => 'uraian', 'kelas_id' => ['bukan-id'], 'tahun_pelajaran_id' => 999999] as $key => $value) {
            $this->actingAs($d['guru'])->getJson(route('input-nilai.index', [$key => $value]))->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $body = ['komponen_nilai_id' => $d['formatif']->id, 'filter' => ['jenis_komponen' => 'uraian'], 'nilai' => [$d['siswa']->id => '95']];
        $this->postJson(route('input-nilai.store'), $body)->assertUnprocessable()->assertJsonValidationErrors('filter.jenis_komponen');
        $this->patchJson(route('publikasi-nilai.publikasikan', [$d['mapelA'], 'ganjil']), $body)->assertUnprocessable();
        $this->assertDatabaseHas('nilai_siswa', ['komponen_nilai_id' => $d['formatif']->id, 'nilai' => 80]);
        $this->assertDatabaseCount('publikasi_nilai_siswa', 0);
    }

    public function test_tahun_default_mengikuti_tahun_penugasan_jika_tidak_ada_penugasan_tahun_aktif(): void
    {
        $d = $this->data();
        GuruMataPelajaran::where('pegawai_id', $d['guru']->pegawai_id)->where('tahun_pelajaran_id', $d['tahun']->id)->update(['aktif' => false]);
        $this->actingAs($d['guru'])->get(route('input-nilai.index'))->assertOk()
            ->assertViewHas('filter', fn ($filter) => $filter['tahun_pelajaran_id'] === $d['tahunLama']->id)
            ->assertViewHas('tahunPelajaran', fn ($items) => $items->pluck('id')->all() === [$d['tahunLama']->id]);
    }

    public function test_halaman_kosong_tetap_memiliki_filter_dan_status_yang_jelas(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru'])->get(route('input-nilai.index', $this->filter($d, ['jenis_komponen' => 'sas_saj'])))
            ->assertOk()->assertSee('Tidak ada komponen nilai yang sesuai')->assertSee('0 komponen tersedia')
            ->assertViewHas('daftarKomponenNilai', fn ($items) => $items->isEmpty());
    }

    public function test_render_fixture_tampilan_dan_status_publikasi(): void
    {
        $d = $this->data();
        $pages = [
            'index' => [],
            'filtered' => $this->filter($d),
            'empty' => $this->filter($d, ['jenis_komponen' => 'sas_saj']),
            'selected' => ['komponen_nilai_id' => $d['formatif']->id, ...$this->filter($d)],
        ];
        foreach ($pages as $name => $query) {
            $response = $this->actingAs($d['guru'])->get(route('input-nilai.index', $query))->assertOk();
            $this->capture($name, $response->getContent());
        }
        PublikasiNilaiSiswa::create(['guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);
        $response = $this->get(route('input-nilai.index', $pages['selected']))->assertOk()->assertSee('Jadikan draf');
        $this->capture('published', $response->getContent());
        $response = $this->withSession(['_old_input' => ['komponen_nilai_id' => $d['formatif']->id, 'filter' => $this->filter($d), 'nilai' => [$d['siswa']->id => '88,75']]])
            ->get(route('input-nilai.index', $pages['selected']))->assertOk();
        $this->capture('unsaved', $response->getContent());
    }

    public function test_semester_awal_genap_dan_guru_tanpa_penugasan_tetap_dapat_membuka_halaman(): void
    {
        $d = $this->data();
        $this->travelTo(now()->setDate(2027, 1, 15));
        $this->actingAs($d['guru'])->get(route('input-nilai.index'))->assertOk()
            ->assertViewHas('filter', fn ($filter) => $filter['semester'] === 'genap')
            ->assertViewHas('daftarKomponenNilai', fn ($items) => $items->pluck('id')->all() === [$d['genap']->id]);
        GuruMataPelajaran::where('pegawai_id', $d['guru']->pegawai_id)->update(['aktif' => false]);
        $this->get(route('input-nilai.index'))->assertOk()->assertViewHas('kelas', fn ($items) => $items->isEmpty())
            ->assertViewHas('tahunPelajaran', fn ($items) => $items->isEmpty());
    }

    public function test_keterangan_horizontal_dan_tabel_penuh_tetap_memuat_nilai_dan_publikasi(): void
    {
        $d = $this->data();
        $d['formatif']->update(['nama' => 'Sumatif Tengah Semester Semester Ganjil 2026/2027']);
        $d['mapelA']->pegawai->update(['nama_lengkap' => 'Antonius Pitra Dana Arista, M.T.']);
        for ($i = 2; $i <= 32; $i++) {
            $siswa = $this->siswa($d['tahun'], $d['kelasA'], 'Siswa dengan Nama Lengkap yang Panjang Nomor '.$i, '270'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), $i);
            $siswa->update(['nisn' => '013'.str_pad((string) $i, 7, '0', STR_PAD_LEFT)]);
            NilaiSiswa::create(['komponen_nilai_id' => $d['formatif']->id, 'siswa_id' => $siswa->id, 'nilai' => 49.76, 'catatan' => 'Nilai hasil ujian STS yang sudah difinalisasi.']);
        }
        $response = $this->actingAs($d['guru'])->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]))
            ->assertOk()->assertViewHas('jumlahSiswa', 32)->assertViewHas('jumlahTerisi', 32)
            ->assertSee('class="grade-workspace"', false)->assertSee('class="grade-overview"', false)
            ->assertSee('class="panel grade-entry"', false)->assertSee('Daftar nilai siswa')
            ->assertDontSee('class="detail-shell"', false)->assertDontSee('min-width: 1000px', false)
            ->assertSee('value="49,76"', false)->assertViewHas('targetNilaiPublikasi', 64)->assertSee('32 dari 64 entri terisi');
        $this->capture('wide', $response->getContent());
        PublikasiNilaiSiswa::create(['guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);
        $response = $this->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]))->assertOk()->assertSee('Jadikan draf');
        $this->capture('wide-published', $response->getContent());
        $d['mapelA']->mataPelajaran->update(['nama' => 'Pramuka', 'kelompok' => 'Ekstrakurikuler']);
        $response = $this->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]))->assertOk()
            ->assertSee('Predikat (SB/B/C/K)')->assertSee('grade-table--predikat');
        $this->capture('predikat', $response->getContent());
        AnggotaKelas::where('kelas_id', $d['kelasA']->id)->delete();
        $response = $this->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]))->assertOk()->assertSee('Belum ada siswa aktif di kelas ini.');
        $this->capture('no-students', $response->getContent());
    }

    public function test_input_kolektif_terbuka_sebelum_mata_pelajaran_dipilih(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);

        foreach ([
            ['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id, 'semester' => 'ganjil', 'urut_tanggal' => 'terbaru'],
            [],
        ] as $filter) {
            $this->get(route('input-nilai.kolektif', $filter))->assertOk()
                ->assertViewHas('penugasan', null)
                ->assertViewHas('komponenDipilih', fn ($items) => $items->isEmpty())
                ->assertViewHas('selAsesmenKelas', fn ($items) => $items->isEmpty())
                ->assertSeeText('Pilih kelas dan mata pelajaran.')
                ->assertDontSee('data-bulk-cell', false);
        }
    }

    public function test_input_kolektif_hanya_memuat_kolom_terpilih_pada_satu_penugasan_dan_semester(): void
    {
        $d = $this->data();
        $sumatif = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif 1');
        $d['sts']->forceFill(['sts_manual_difinalisasi_pada' => now()])->save();
        $this->siswa($d['tahun'], $d['kelasA'], 'Siswa Kedua', '26003', 2);
        $parameter = [
            'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id,
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil',
        ];
        $this->actingAs($d['guru'])->get(route('input-nilai.index', ['komponen_nilai_id' => $d['formatif']->id]))
            ->assertOk()->assertSee('Beberapa komponen');
        $this->get(route('input-nilai.kolektif', $parameter))->assertOk()
            ->assertSee($sumatif->nama)->assertSee('STS sudah final')->assertDontSee('data-bulk-cell', false);
        $respons = $this->get(route('input-nilai.kolektif', [...$parameter, 'komponen' => [
            $d['formatif']->id, $sumatif->id, $d['sts']->id, $d['genap']->id, $d['asing']->id,
        ]]))->assertOk()
            ->assertSee('Simpan semua sebagai draf')->assertSee('data-nilai-awal="80.00"', false)
            ->assertSee($d['siswa']->nama_lengkap)->assertSee('Siswa Kedua')
            ->assertDontSee($d['genap']->nama)->assertDontSee($d['asing']->nama)->assertDontSee($d['siswaB']->nama_lengkap)
            ->assertViewHas('komponenDipilih', fn ($items) => $items->modelKeys() === [$d['formatif']->id, $sumatif->id]);
        $this->capture('kolektif', $respons->getContent());
    }

    public function test_simpan_kolektif_menjaga_catatan_nilai_lama_dan_membedakan_nol_dari_kosong(): void
    {
        $d = $this->data();
        $sumatif = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif 1');
        $siswaKedua = $this->siswa($d['tahun'], $d['kelasA'], 'Siswa Kedua', '26003', 2);
        $lama = $d['formatif']->nilaiSiswa()->firstOrFail();
        $lama->update(['catatan' => 'Catatan dipertahankan']);
        $tidakDisentuh = $d['formatif']->nilaiSiswa()->create(['siswa_id' => $siswaKedua->id, 'nilai' => 94]);
        $publikasi = $d['mapelA']->publikasiNilaiSiswa()->create(['semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);

        $this->actingAs($d['guru']);
        $this->simpanKolektif($d, [$this->sel($d['formatif'], $d['siswa'], '80', '80.00')])
            ->assertOk()->assertJsonPath('jumlah', 0)->assertJsonPath('kembali_draf', false);
        $this->assertTrue($publikasi->fresh()->dipublikasikan);

        $this->simpanKolektif($d, [
            $this->sel($d['formatif'], $d['siswa'], '0', '80.00'),
            $this->sel($sumatif, $d['siswa'], '87,50'),
        ])->assertOk()->assertJsonPath('jumlah', 2)->assertJsonPath('kembali_draf', true);
        $this->assertSame('0.00', $lama->fresh()->nilai);
        $this->assertSame('Catatan dipertahankan', $lama->fresh()->catatan);
        $this->assertSame('87.50', $sumatif->nilaiSiswa()->firstOrFail()->nilai);
        $this->assertSame('94.00', $tidakDisentuh->fresh()->nilai);
        $this->assertFalse($publikasi->fresh()->dipublikasikan);
        $this->assertDatabaseMissing('nilai_siswa', ['komponen_nilai_id' => $sumatif->id, 'siswa_id' => $siswaKedua->id]);

        $this->simpanKolektif($d, [
            $this->sel($d['formatif'], $d['siswa'], null, '0.00'),
            $this->sel($sumatif, $d['siswa'], null, '87.50'),
        ])->assertOk()->assertJsonPath('jumlah', 2);
        $this->assertNull($lama->fresh()->nilai);
        $this->assertSame('Catatan dipertahankan', $lama->fresh()->catatan);
        $this->assertFalse($sumatif->nilaiSiswa()->exists());
    }

    public function test_kolektif_asesmen_kelas_cbt_bisa_dipilih_tetapi_hanya_sel_manual_yang_terbuka(): void
    {
        $d = $this->data();
        $komponen = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif Bangun Ruang Sisi Lengkung');
        $kelas = $this->asesmenKelas($d, $komponen, 'LUAS');
        $this->pesertaAsesmen($kelas, $d['siswa']);
        $sudahCbt = $this->siswa($d['tahun'], $d['kelasA'], 'Peserta sudah dinilai', '26003', 2);
        $nilaiCbt = $komponen->nilaiSiswa()->create(['siswa_id' => $sudahCbt->id, 'nilai' => 96, 'catatan' => 'Catatan koreksi']);
        $this->pesertaAsesmen($kelas, $sudahCbt, ['status' => 'selesai', 'nilai_siswa_id' => $nilaiCbt->id]);
        $selesai = $this->siswa($d['tahun'], $d['kelasA'], 'Peserta menunggu penilaian', '26004', 3);
        $this->pesertaAsesmen($kelas, $selesai, ['status' => 'selesai']);
        $susulan = $this->siswa($d['tahun'], $d['kelasA'], 'Peserta menunggu susulan', '26005', 4);
        $this->pesertaAsesmen($kelas, $susulan, ['status_susulan' => 'menunggu_jadwal']);
        $tidakTerdaftar = $this->siswa($d['tahun'], $d['kelasA'], 'Kepesertaan belum terkonfirmasi', '26006', 5);
        $this->asesmenKelas($d, $d['sts'], 'STS-TERPUSAT', ['alur' => 'terpusat']);
        $filter = [
            'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id, 'semester' => 'ganjil',
            'guru_mata_pelajaran_id' => $d['mapelA']->id,
        ];
        $url = route('input-nilai.kolektif', $filter + ['komponen' => [$komponen->id, $d['sts']->id, $d['formatif']->id]]);

        $respons = $this->actingAs($d['guru'])->get($url)->assertOk()
            ->assertViewHas('alasanPilih', fn ($map) => $map->get($komponen->id) === null && $map->get($d['sts']->id) === 'Dikelola melalui CBT')
            ->assertViewHas('komponenDipilih', fn ($items) => $items->contains('id', $komponen->id) && ! $items->contains('id', $d['sts']->id))
            ->assertSee('data-asesmen-kelas="'.$kelas->ujian_cbt_id.'"', false)
            ->assertSee('data-bulk-manual-reason', false)->assertSeeText('96,00')
            ->assertSeeText('Hasil CBT')->assertSeeText('Belum masuk nilai CBT')->assertSeeText('CBT atau susulan aktif');
        $sel = $respons->viewData('selAsesmenKelas')->get($komponen->id)['per_siswa'];
        $this->assertNull($sel->get($d['siswa']->id)['alasan']);
        $this->assertSame('Belum terkonfirmasi', $sel->get($tidakTerdaftar->id)['status']);
        $respons->assertDontSee('data-komponen="'.$komponen->id.'" data-siswa="'.$sudahCbt->id.'"', false)
            ->assertDontSee('data-komponen="'.$komponen->id.'" data-siswa="'.$selesai->id.'"', false);
        $this->capture('kolektif-asesmen-cbt', $respons->getContent());
        $this->capture('kolektif-asesmen-pilih', $this->get(route('input-nilai.kolektif', $filter))->assertOk()->getContent());
    }

    public function test_kolektif_asesmen_kelas_cbt_menyimpan_nilai_manual_dan_formatif_dalam_satu_batch(): void
    {
        $d = $this->data();
        $komponenA = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif CBT A');
        $komponenB = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif CBT B');
        $kelasA = $this->asesmenKelas($d, $komponenA, 'ASESMEN-A');
        $kelasB = $this->asesmenKelas($d, $komponenB, 'ASESMEN-B');
        $siswaKedua = $this->siswa($d['tahun'], $d['kelasA'], 'Peserta ujian manual', '26003', 2);
        $pesertaA = $this->pesertaAsesmen($kelasA, $d['siswa']);
        $pesertaB = $this->pesertaAsesmen($kelasB, $siswaKedua);
        $publikasi = $d['mapelA']->publikasiNilaiSiswa()->create(['semester' => 'ganjil', 'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);
        $selA = $this->selUjianManual($komponenA, $pesertaA, $d['siswa'], '0');
        $selB = $this->selUjianManual($komponenB, $pesertaB, $siswaKedua, '87,50');

        $this->actingAs($d['guru']);
        $this->simpanKolektif($d, [$selA, $selB, $this->sel($d['formatif'], $d['siswa'], '90', '80.00')])
            ->assertOk()->assertJsonPath('jumlah', 3)->assertJsonPath('kembali_draf', true);
        $this->assertFalse($publikasi->fresh()->dipublikasikan);
        foreach ([[$komponenA, $pesertaA, $d['siswa'], '0.00'], [$komponenB, $pesertaB, $siswaKedua, '87.50']] as [$komponen, $peserta, $siswa, $nilai]) {
            $this->assertSame($nilai, $komponen->nilaiSiswa()->where('siswa_id', $siswa->id)->firstOrFail()->nilai);
            $this->assertDatabaseHas('riwayat_nilai_pengganti_cbt', [
                'komponen_nilai_id' => $komponen->id, 'peserta_ujian_cbt_id' => $peserta->id, 'siswa_id' => $siswa->id,
                'dicatat_oleh_pengguna_id' => $d['guru']->id, 'nilai_sesudah' => $nilai, 'alasan' => $selA['alasan_ujian_manual'],
            ]);
        }
        $put = [...$selA, 'nilai_awal' => '0.00', 'alasan_ujian_manual_awal' => $selA['alasan_ujian_manual']];
        $this->simpanKolektif($d, [$put])->assertOk()->assertJsonPath('jumlah', 0);
        $this->simpanKolektif($d, [[...$put, 'alasan_ujian_manual' => 'Nilai dari lembar ujian di kelas.']])->assertOk()->assertJsonPath('jumlah', 1);
        $this->simpanKolektif($d, [[...$put, 'nilai' => '70']])->assertUnprocessable()->assertJsonValidationErrors('sel.0');
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 3);
    }

    public function test_asesmen_kelas_cbt_menolak_batch_jika_acuan_atau_status_siswa_belum_memenuhi_syarat(): void
    {
        $d = $this->data();
        $komponen = $this->komponen($d['mapelA'], 'sumatif', 'TO TKA');
        $kelas = $this->asesmenKelas($d, $komponen, 'TKA');
        $peserta = $this->pesertaAsesmen($kelas, $d['siswa']);
        $sel = $this->selUjianManual($komponen, $peserta, $d['siswa'], '80');
        $normal = $this->sel($d['formatif'], $d['siswa'], '88', '80.00');
        $this->actingAs($d['guru']);
        $tolak = fn () => $this->simpanKolektif($d, [$normal, $sel])->assertUnprocessable()->assertJsonValidationErrors('sel.1');

        $this->simpanKolektif($d, [$normal, [...$sel, 'alasan_ujian_manual' => '']])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.1');
        $this->simpanKolektif($d, [$normal, [...$sel, 'asesmen_kelas_id' => $kelas->ujian_cbt_id + 100]])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.1');

        $kelas->ujianCbt->update(['tanggal_selesai' => now()->addMinute()]);
        $tolak();
        $kelas->ujianCbt->update(['tanggal_selesai' => now()->subMinute()]);
        $peserta->update(['waktu_mulai' => now()->subHour()]);
        $tolak();
        $peserta->update(['waktu_mulai' => null, 'status_susulan' => 'dijadwalkan']);
        $tolak();
        $peserta->update(['status_susulan' => null]);
        $duplikat = $this->asesmenKelas($d, $komponen, 'TKA-2');
        $tolak();
        $this->get(route('input-nilai.kolektif', [
            'kelas_id' => $d['kelasA']->id, 'semester' => 'ganjil',
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'komponen' => [$komponen->id],
        ]))->assertOk()->assertSeeText('Acuan ganda')->assertDontSee('data-bulk-manual-reason', false);
        $duplikat->ujianCbt->delete();
        $kelas->update(['komponen_nilai_id' => null]);
        $tolak();
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 0);
        $this->assertDatabaseCount('nilai_siswa', 1);
        $this->assertSame('80.00', $d['formatif']->nilaiSiswa()->firstOrFail()->nilai);
    }

    public function test_per_komponen_asesmen_kelas_cbt_melindungi_nilai_dan_aplikasi_mobile_tetap_hanya_baca(): void
    {
        $d = $this->data();
        $komponen = $this->komponen($d['mapelA'], 'sumatif', 'Asesmen Persamaan Kuadrat');
        $kelas = $this->asesmenKelas($d, $komponen, 'KUADRAT');
        $peserta = $this->pesertaAsesmen($kelas, $d['siswa']);
        $query = ['komponen_nilai_id' => $komponen->id];
        $siswaId = $d['siswa']->id;
        $masukan = [...$query, 'asesmen_kelas_id' => $kelas->ujian_cbt_id, 'nilai' => [$siswaId => '82,50'], 'catatan' => [$siswaId => 'Ujian tertulis.']];
        $this->actingAs($d['guru'])->withToken($d['guru']->createToken('Android uji', ['mobile'])->plainTextToken);
        $this->getJson(route('api.v1.input-nilai.index', $query))->assertOk()
            ->assertJsonPath('data.hak_akses.dapat_input_nilai_pengganti', false)
            ->assertJsonPath('data.siswa.0.dapat_input_nilai', false);
        $this->postJson(route('api.v1.input-nilai.store'), $masukan)
            ->assertUnprocessable()->assertJsonValidationErrors('komponen_nilai_id');
        $this->get(route('input-nilai.index', $query))->assertOk()->assertSeeText('Simpan nilai ujian manual')
            ->assertSee('name="asesmen_kelas_id" value="'.$kelas->ujian_cbt_id.'"', false);
        $this->post(route('input-nilai.store'), $masukan)->assertSessionHasNoErrors();
        $this->assertSame('82.50', $komponen->nilaiSiswa()->firstOrFail()->nilai);

        $peserta->update(['status' => 'selesai']);
        $this->get(route('input-nilai.index', $query))->assertOk()->assertDontSee('name="nilai['.$siswaId.']"', false);
        $this->post(route('input-nilai.store'), [...$masukan, 'nilai' => [$siswaId => '91']])->assertSessionHasErrors('nilai.'.$siswaId);
        $this->assertSame('82.50', $komponen->nilaiSiswa()->firstOrFail()->nilai);
        $this->assertDatabaseCount('riwayat_nilai_pengganti_cbt', 1);
    }

    public function test_menerapkan_nilai_asesmen_kelas_cbt_tidak_menimpa_nilai_ujian_manual(): void
    {
        $d = $this->data();
        $komponen = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif CBT Geometri');
        $kelas = $this->asesmenKelas($d, $komponen, 'GEOMETRI');
        $manual = $this->pesertaAsesmen($kelas, $d['siswa']);
        $siswaCbt = $this->siswa($d['tahun'], $d['kelasA'], 'Peserta CBT', '26004', 2);
        $pesertaCbt = $this->pesertaAsesmen($kelas, $siswaCbt, ['status' => 'selesai']);
        $this->actingAs($d['guru']);
        $this->simpanKolektif($d, [$this->selUjianManual($komponen, $manual, $d['siswa'], '80')])->assertOk();
        $ujian = $kelas->ujianCbt;
        $soal = SoalCbt::create([
            'tahun_pelajaran_id' => $d['tahun']->id, 'mata_pelajaran_id' => $ujian->mata_pelajaran_id,
            'tingkat' => 8, 'kode' => 'SOAL-GEOMETRI', 'jenis_soal' => 'pilihan_ganda', 'pertanyaan' => '1 + 1 = ?',
            'opsi' => ['pilihan' => ['A' => '2', 'B' => '3']], 'kunci_jawaban' => ['jawaban' => 'A'],
            'skor_maksimal' => 2, 'aktif' => true, 'status' => 'siap',
        ]);
        $terpilih = $ujian->soalUjianCbt()->create(['soal_cbt_id' => $soal->id, 'nomor_urut' => 1, 'bobot' => 2]);
        $manual->update(['status' => 'selesai']);
        foreach ([$manual, $pesertaCbt] as $peserta) {
            $peserta->jawabanPesertaUjianCbt()->create([
                'soal_ujian_cbt_id' => $terpilih->id, 'soal_cbt_id' => $soal->id, 'jawaban' => ['A'],
            ]);
        }
        $hasil = app(TerapkanNilaiCbtService::class)->terapkan($ujian, $d['guru']->id);
        $this->assertSame(1, $hasil['ringkasan']['diterapkan']);
        $this->assertSame(1, $hasil['ringkasan']['ujian_manual_dipertahankan']);
        $this->assertSame('80.00', $komponen->nilaiSiswa()->where('siswa_id', $d['siswa']->id)->firstOrFail()->nilai);
        $this->assertSame('100.00', $pesertaCbt->fresh()->nilaiSiswa->nilai);
        $this->assertNull($manual->fresh()->nilai_diterapkan_pada);
    }

    public function test_tabel_kolektif_menampilkan_kontrol_layar_penuh_hanya_saat_ada_siswa(): void
    {
        $d = $this->data();
        $komponen = [$d['formatif']->id];
        foreach (range(1, 11) as $nomor) {
            $komponen[] = $this->komponen($d['mapelA'], 'sumatif', sprintf('Sumatif Harian %02d', $nomor))->id;
        }
        foreach (range(2, 32) as $absen) {
            $this->siswa($d['tahun'], $d['kelasA'], sprintf('Siswa Simulasi %02d', $absen), (string) (26010 + $absen), $absen);
        }

        $url = route('input-nilai.kolektif', [
            'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id,
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil', 'komponen' => $komponen,
        ]);
        $respons = $this->actingAs($d['guru'])->get($url)->assertOk()
            ->assertSee('data-bulk-fullscreen-toggle hidden', false)
            ->assertSee('Keluar layar penuh')->assertSee('32 siswa')->assertSee('12 komponen');
        $this->capture('kolektif-lebar', $respons->getContent());

        AnggotaKelas::where('kelas_id', $d['kelasA']->id)->delete();
        $this->get($url)->assertOk()->assertSee('Belum ada siswa aktif di kelas ini.')
            ->assertDontSee('data-bulk-fullscreen-toggle hidden', false);
    }

    public function test_kolektif_menolak_batch_tidak_valid_duplikat_atau_yang_sudah_berubah(): void
    {
        $d = $this->data();
        $sumatif = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif 1');
        $sumatif->nilaiSiswa()->create(['siswa_id' => $d['siswa']->id, 'nilai' => 91]);
        $valid = $this->sel($d['formatif'], $d['siswa'], '85', '80.00');
        $this->actingAs($d['guru']);
        $this->simpanKolektif($d, [$valid, $this->sel($sumatif, $d['siswa'], '101', '91.00')])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.1');
        $this->simpanKolektif($d, [$valid, $valid])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.1');
        $this->simpanKolektif($d, [$valid, $this->sel($sumatif, $d['siswa'], '93', '88.00')])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.1')->assertJsonPath('message', 'Nilai ini sudah berubah. Muat ulang untuk memeriksa sebelum menyimpan.');
        $this->assertSame('80.00', $d['formatif']->nilaiSiswa()->firstOrFail()->nilai);
        $this->assertSame('91.00', $sumatif->nilaiSiswa()->firstOrFail()->nilai);
    }

    public function test_kolektif_menolak_penugasan_lain_siswa_lain_sts_final_dan_nilai_cbt(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $this->simpanKolektif($d, [$this->sel($d['asing'], $d['siswa'], '100')], $d['asing']->guru_mata_pelajaran_id)->assertNotFound();
        foreach (['formatifB', 'genap', 'asing'] as $key) {
            $this->simpanKolektif($d, [$this->sel($d[$key], $d['siswa'], '100')])
                ->assertUnprocessable()->assertJsonValidationErrors('perubahan');
        }
        $this->simpanKolektif($d, [$this->sel($d['formatif'], $d['siswaB'], '100')])
            ->assertUnprocessable()->assertJsonValidationErrors('perubahan');
        $d['sts']->forceFill(['sts_manual_difinalisasi_pada' => now()])->save();
        $this->simpanKolektif($d, [$this->sel($d['sts'], $d['siswa'], '100')])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.0');
        $cbt = UjianCbt::create([
            'jenis_ujian_cbt_id' => JenisUjianCbt::query()->firstOrFail()->id,
            'tahun_pelajaran_id' => $d['tahun']->id, 'mata_pelajaran_id' => $d['mapelA']->mata_pelajaran_id,
            'kode' => 'CBT-TERKAIT', 'nama' => 'Ujian terkait', 'semester' => 'ganjil', 'tingkat' => 8,
        ]);
        $cbt->kelasUjianCbt()->create(['kelas_id' => $d['kelasA']->id, 'komponen_nilai_id' => $d['formatif']->id]);
        $this->simpanKolektif($d, [$this->sel($d['formatif'], $d['siswa'], '100', '80.00')])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.0')
            ->assertJsonPath('message', 'Dikelola melalui CBT. Nilai tidak diubah.');
        $this->assertDatabaseCount('nilai_siswa', 1);
        $this->assertSame('80.00', $d['formatif']->nilaiSiswa()->firstOrFail()->nilai);
    }

    public function test_kolektif_menggunakan_predikat_pada_mapel_yang_sesuai(): void
    {
        $d = $this->data();
        $d['mapelA']->mataPelajaran->update(['kelompok' => 'Ekstrakurikuler']);
        $this->actingAs($d['guru']);
        $this->simpanKolektif($d, [$this->sel($d['formatif'], $d['siswa'], 'SB')])
            ->assertOk()->assertJsonPath('jumlah', 1);
        $this->assertDatabaseHas('nilai_siswa', ['komponen_nilai_id' => $d['formatif']->id, 'nilai' => null, 'predikat' => 'SB']);
        $this->simpanKolektif($d, [$this->sel($d['formatif'], $d['siswa'], '90', 'SB')])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.0');
    }

    public function test_komponen_cbt_tanpa_tautan_terkunci_di_kedua_mode_input_nilai(): void
    {
        $d = $this->data();
        $sas = $d['mapelA']->komponenNilai()->create([
            'nama' => 'SAS lama', 'jenis_komponen' => 'sas_saj', 'semester' => 'ganjil', 'aktif' => true,
            'keterangan' => 'Catatan guru sudah diubah.',
        ]);
        $sas->forceFill(['dikelola_cbt_terpusat' => true])->save();
        $nilai = $sas->nilaiSiswa()->create(['siswa_id' => $d['siswa']->id, 'nilai' => 81]);
        $this->actingAs($d['guru']);

        $kunci = KomponenNilai::CBT_BELUM_TERTAUT;
        $this->get(route('input-nilai.index', ['komponen_nilai_id' => $sas->id]))->assertOk()
            ->assertSeeText($kunci)->assertSeeText('81,00')->assertDontSeeText('Simpan sebagai draf');
        $this->post(route('input-nilai.store'), ['komponen_nilai_id' => $sas->id, 'nilai' => [$d['siswa']->id => '90']])
            ->assertSessionHasErrors(['nilai.'.$d['siswa']->id => $kunci]);

        $parameter = ['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id,
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil'];
        $this->get(route('input-nilai.kolektif', [...$parameter, 'komponen' => [$sas->id]]))->assertOk()
            ->assertSeeText($kunci)->assertViewHas('komponenDipilih', fn ($items) => $items->isEmpty());
        $this->simpanKolektif($d, [$this->sel($sas, $d['siswa'], null, '81.00')])
            ->assertUnprocessable()->assertJsonValidationErrors('sel.0');
        $this->assertSame('81.00', $nilai->fresh()->nilai);

        $manual = $d['formatifB']->guruMataPelajaran->komponenNilai()->create([
            'nama' => 'SAS Praktik', 'jenis_komponen' => 'sas_saj', 'semester' => 'ganjil', 'aktif' => true,
        ]);
        $this->post(route('input-nilai.store'), ['komponen_nilai_id' => $manual->id, 'nilai' => [$d['siswaB']->id => '93']])
            ->assertSessionHasNoErrors();
        $this->assertSame('93.00', $manual->nilaiSiswa()->firstOrFail()->nilai);
    }

    public function test_export_excel_mencakup_semua_komponen_aktif_dan_mengikuti_bobot_rapor(): void
    {
        $d = $this->data();
        $tambahan = [
            [$this->komponen($d['mapelA'], 'formatif', 'Tugas 2'), 0],
            [$this->komponen($d['mapelA'], 'formatif', 'Tugas 3'), 82.25],
            [$this->komponen($d['mapelA'], 'sumatif', 'Sumatif 1'), 85],
            [$this->komponen($d['mapelA'], 'sumatif', 'Sumatif 2'), 91],
            [$d['sts'], 86.25],
            [$this->komponen($d['mapelA'], 'sas_saj', 'Sumatif Akhir Semester'), 91],
        ];
        foreach ($tambahan as [$komponen, $nilai]) {
            $komponen->nilaiSiswa()->create(['siswa_id' => $d['siswa']->id, 'nilai' => $nilai]);
        }
        $kedua = $this->siswa($d['tahun'], $d['kelasA'], 'Siswa Kedua', '26003', 2);
        $this->siswa($d['tahun'], $d['kelasA'], 'Siswa Ketiga', '26004', 3);
        $d['formatif']->nilaiSiswa()->create(['siswa_id' => $kedua->id, 'nilai' => 90]);
        $this->skemaExport($d, [25, 25, 25, 25], null);
        $this->skemaExport($d, [40, 25, 15, 20], 8);
        $jumlahSebelum = NilaiSiswa::count();

        $parameter = ['guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil'];
        $url = route('input-nilai.kolektif.export', $parameter);
        $this->actingAs($d['guru'])->get(route('input-nilai.kolektif', [
            ...$parameter, 'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id,
        ]))->assertOk()->assertSee('Ekspor Excel')->assertSee($url);
        $respons = $this->get(route('input-nilai.kolektif.export', [...$parameter, 'komponen' => [$d['formatif']->id]]))
            ->assertOk()->assertHeader('Content-Type', PenulisExcelNilaiRapor::MIME)
            ->assertDownload('nilai-informatika-viiia-bilingual-ganjil-20262027.xlsx');
        [$nilai, $bobot] = $this->bacaExport($respons, 'export-nilai');

        $identitas = ['No.', 'Nama', 'Kelas', $d['formatif']->nama, 'Tugas 2', 'Tugas 3',
            'Sumatif 1', 'Sumatif 2', $d['sts']->nama, 'Sumatif Akhir Semester', 'Nilai Akhir Sementara'];
        foreach (range('A', 'K') as $index => $huruf) {
            $this->assertSame($identitas[$index], (string) $this->selExcel($nilai, $huruf.'5')->is->t);
        }
        $this->assertSame('Formatif', (string) $this->selExcel($nilai, 'D4')->is->t);
        $this->assertSame('Sumatif Harian', (string) $this->selExcel($nilai, 'G4')->is->t);
        $this->assertSame('STS', (string) $this->selExcel($nilai, 'I4')->is->t);
        $this->assertSame('SAS', (string) $this->selExcel($nilai, 'J4')->is->t);
        $this->assertSame('0', (string) $this->selExcel($nilai, 'E6')->v);
        $this->assertFalse(isset($this->selExcel($nilai, 'E7')->v));
        $this->assertEqualsWithDelta(0.4, (float) $this->selExcel($bobot, 'B2')->v, 0.000001);
        $this->assertSame('0.2', (string) $this->selExcel($bobot, 'B5')->v);
        $rumus = (string) $this->selExcel($nilai, 'K6')->f;
        $this->assertStringContainsString('ROUND(SUM(D6:F6)/COLUMNS(D6:F6),2)*Bobot!$B$2', $rumus);
        $this->assertStringContainsString('ROUND(SUM(G6:H6)/COLUMNS(G6:H6),2)*Bobot!$B$3', $rumus);
        $this->assertStringContainsString('ROUND(SUM(J6:J6)/COLUMNS(J6:J6),2)*Bobot!$B$5', $rumus);
        $this->assertSame('74.77', (string) $this->selExcel($nilai, 'K6')->v);
        $rekap = app(RekapNilaiRaporService::class)->hitung($d['mapelA']->id, 'ganjil', $d['guru']);
        $this->assertSame($rekap['rekapNilai']->first()['nilai_akhir'], (float) $this->selExcel($nilai, 'K6')->v);
        $this->assertSame('12', (string) $this->selExcel($nilai, 'K7')->v);
        $this->assertStringContainsString('ROUND(SUM(D7:F7)/COLUMNS(D7:F7),2)', (string) $this->selExcel($nilai, 'K7')->f);
        $this->assertSame('0', (string) $this->selExcel($nilai, 'K8')->v);
        $this->assertNull($rekap['rekapNilai'][1]['nilai_akhir']);
        $this->assertNull($rekap['rekapNilai'][2]['nilai_akhir']);
        $this->assertFalse(isset($this->selExcel($nilai, 'I7')->v));
        $this->assertFalse(isset($this->selExcel($nilai, 'J7')->v));
        $this->assertStringNotContainsString('Komponen nonaktif', $nilai->asXML());
        $this->assertStringNotContainsString($d['genap']->nama, $nilai->asXML());
        $this->assertDatabaseCount('nilai_siswa', $jumlahSebelum);
        $this->assertDatabaseCount('publikasi_nilai_siswa', 0);
    }

    public function test_komponen_kolektif_terpisah_per_kelas_dan_kolom_kosong_menurunkan_nilai_sementara(): void
    {
        $d = $this->data();
        $a = $d['mapelA'];
        $b = $d['formatifB']->guruMataPelajaran;
        $d['formatif']->update(['tanggal_penilaian' => '2026-10-04', 'urutan' => 1]);
        $d['formatifB']->nilaiSiswa()->create(['siswa_id' => $d['siswaB']->id, 'nilai' => 92]);
        $this->skemaExport($d, [100, 0, 0, 0], null);
        $this->actingAs($d['guru']);

        $form = $this->get(route('komponen-nilai.create'))
            ->assertOk()->assertDontSee('Urutan tampil')->assertDontSee('IX.C')
            ->assertSee('value="2026-10-04"', false)
            ->assertSee('Pilih semua kelas yang diampu');
        $this->capture('komponen-kelas', $form->getContent());
        $this->get(route('komponen-nilai.edit', $d['formatif']))->assertOk()->assertDontSee('Urutan tampil');

        $url = fn (GuruMataPelajaran $item) => route('input-nilai.kolektif.export', [
            'guru_mata_pelajaran_id' => $item->id, 'semester' => 'ganjil', 'urut_tanggal' => 'terbaru',
        ]);
        [$sebelum] = $this->bacaExport($this->get($url($a))->assertOk());
        $this->assertSame('80', (string) $this->selExcel($sebelum, 'F6')->v);

        $this->post(route('komponen-nilai.store-kolektif'), [
            'guru_mata_pelajaran_ids' => [$a->id, $b->id], 'semester' => 'ganjil', 'jenis_komponen' => 'formatif',
            'nama' => 'Proyek awal', 'tanggal_penilaian' => '2026-09-12', 'aktif' => '1',
        ])->assertRedirect(route('komponen-nilai.index'))->assertSessionHas('berhasil', fn ($pesan) => str_contains($pesan, '2 kelas'));
        $baruA = $a->komponenNilai()->where('nama', 'Proyek awal')->firstOrFail();
        $baruB = $b->komponenNilai()->where('nama', 'Proyek awal')->firstOrFail();
        $this->assertNotSame($baruA->id, $baruB->id);
        $this->assertDatabaseCount('nilai_siswa', 2);

        [$excelA] = $this->bacaExport($this->get($url($a))->assertOk());
        [$excelB] = $this->bacaExport($this->get($url($b))->assertOk());
        foreach ([$excelA, $excelB] as $excel) {
            $this->assertSame('Proyek awal', (string) $this->selExcel($excel, 'D5')->is->t);
            $this->assertFalse(isset($this->selExcel($excel, 'D6')->v));
        }
        $this->assertSame($d['formatif']->nama, (string) $this->selExcel($excelA, 'E5')->is->t);
        $this->assertSame('STS', (string) $this->selExcel($excelA, 'F4')->is->t);
        $this->assertSame('80', (string) $this->selExcel($excelA, 'E6')->v);
        $this->assertSame('92', (string) $this->selExcel($excelB, 'E6')->v);
        $this->assertSame('40', (string) $this->selExcel($excelA, 'G6')->v);
        $this->assertSame('46', (string) $this->selExcel($excelB, 'F6')->v);
        $this->assertStringContainsString('ROUND(SUM(D6:E6)/COLUMNS(D6:E6),2)', (string) $this->selExcel($excelA, 'G6')->f);

        $this->get(route('input-nilai.index', $this->filter($d)))
            ->assertOk()->assertViewHas('daftarKomponenNilai', fn ($items) => $items->modelKeys() === [$d['formatif']->id, $baruA->id]);
        $this->get(route('input-nilai.kolektif', [
            'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id,
            'guru_mata_pelajaran_id' => $a->id, 'semester' => 'ganjil', 'urut_tanggal' => 'terlama',
            'komponen' => [$d['formatif']->id, $baruA->id],
        ]))->assertOk()->assertViewHas('komponenDipilih', fn ($items) => $items->modelKeys() === [$baruA->id, $d['formatif']->id]);
    }

    public function test_export_excel_menandai_komponen_yang_belum_dibuat_dan_memerlukan_skema_bobot(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $url = route('input-nilai.kolektif.export', ['guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil']);
        [$nilai, $bobot] = $this->bacaExport($this->get($url)->assertOk());
        $this->assertFalse(isset($this->selExcel($bobot, 'B2')->v));
        $this->assertSame('', (string) $this->selExcel($nilai, 'F6')->v);
        $this->assertStringContainsString('COUNT(Bobot!$B$2:$B$5)=4', (string) $this->selExcel($nilai, 'F6')->f);

        $skema = $this->skemaExport($d, [50, 50, 0, 0], null);
        [$nilai, $bobot] = $this->bacaExport($this->get($url)->assertOk(), 'export-nilai-komponen-belum-dibuat');
        $this->assertSame('40', (string) $this->selExcel($nilai, 'F6')->v);
        $this->assertStringNotContainsString('Bobot!$B$3', (string) $this->selExcel($nilai, 'F6')->f);
        $this->assertSame('Komponen belum dibuat', (string) $this->selExcel($bobot, 'C3')->is->t);
        $this->assertSame('Komponen belum dibuat', (string) $this->selExcel($bobot, 'C5')->is->t);
        $this->assertSame('1', (string) $this->selExcel($bobot, 'C2')->v);
        $skema->update(['bobot_formatif' => 100, 'bobot_sumatif' => 0]);
        [$nilai] = $this->bacaExport($this->get($url)->assertOk());
        $this->assertSame('80', (string) $this->selExcel($nilai, 'F6')->v);
    }

    public function test_urutan_kolom_tersimpan_di_tabel_dan_excel_tanpa_mengubah_nilai_atau_bobot(): void
    {
        $d = $this->data();
        $f1 = $d['formatif'];
        $f1->update(['tanggal_penilaian' => '2026-09-01']);
        $f2 = $this->komponen($d['mapelA'], 'formatif', 'Formatif 2');
        $f2->update(['tanggal_penilaian' => '2026-09-02']);
        $f3 = $this->komponen($d['mapelA'], 'formatif', 'Formatif 3');
        $f3->update(['tanggal_penilaian' => '2026-09-03']);
        $s1 = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif Harian 1');
        $s2 = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif Harian 2');
        $sas = $this->komponen($d['mapelA'], 'sas_saj', 'SAS CBT');
        $sas->forceFill(['dikelola_cbt_terpusat' => true])->save();
        $this->skemaExport($d, [40, 25, 15, 20], 8);
        $publikasi = PublikasiNilaiSiswa::create(['guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil',
            'dipublikasikan' => true, 'dipublikasikan_pada' => now()]);
        $nilaiAwal = NilaiSiswa::orderBy('id')->get()->toArray();
        $konteks = ['tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id,
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil'];
        $url = route('input-nilai.kolektif', [...$konteks, 'komponen' => [$f1->id, $f2->id, $f3->id, $s1->id, $s2->id]]);
        $excel = route('input-nilai.kolektif.export', $konteks);
        $this->actingAs($d['guru']);
        [$sebelum] = $this->bacaExport($this->get($excel)->assertOk());
        $form = $this->get($url)->assertOk()->assertSeeText('Atur urutan')->assertSeeText('Unduh panduan')
            ->assertDontSee('name="urutan"', false);
        $this->capture('urutan-komponen', $form->getContent());
        $custom = [$f3->id, $f1->id, $f2->id, $s2->id, $s1->id];
        $this->from($url)->patch(route('input-nilai.kolektif.urutan'), [...$konteks, 'sidik' => $form->viewData('sidikUrutan'),
            'urutan' => $custom, 'komponen_dipilih' => $custom])->assertSessionHasNoErrors()->assertRedirect(route('input-nilai.kolektif', [
                ...$konteks, 'urut_tanggal' => 'tersimpan', 'komponen' => $custom,
            ]));
        $tabel = $this->get($url)->assertOk()->assertViewHas('urutTanggal', 'tersimpan')
            ->assertViewHas('komponenDipilih', fn ($items) => $items->modelKeys() === $custom)
            ->assertViewHas('alasanTerkunci', fn ($alasan) => $alasan->get($sas->id) === KomponenNilai::CBT_BELUM_TERTAUT);
        $this->capture('urutan-komponen-tersimpan', $tabel->getContent());

        [$sesudah] = $this->bacaExport($this->get($excel)->assertOk());
        foreach ([$f3, $f1, $f2, $s2, $s1, $d['sts'], $sas] as $i => $item) {
            $this->assertSame($item->nama, (string) $this->selExcel($sesudah, chr(68 + $i).'5')->is->t);
        }
        $this->assertSame('Nilai Akhir Sementara', (string) $this->selExcel($sesudah, 'K5')->is->t);
        $this->assertSame('80', (string) $this->selExcel($sesudah, 'E6')->v);
        $this->assertSame((string) $this->selExcel($sebelum, 'K6')->f, (string) $this->selExcel($sesudah, 'K6')->f);
        $this->assertSame((string) $this->selExcel($sebelum, 'K6')->v, (string) $this->selExcel($sesudah, 'K6')->v);
        $this->assertSame($nilaiAwal, NilaiSiswa::orderBy('id')->get()->toArray());
        $this->assertTrue($publikasi->fresh()->dipublikasikan);
        $this->assertNull($d['formatifB']->fresh()->urutan_kolom);
        $this->assertNull($sas->fresh()->urutan_kolom);

        $baru = $this->komponen($d['mapelA'], 'formatif', 'Formatif baru');
        $baru->update(['tanggal_penilaian' => '2026-10-01']);
        $this->get(route('input-nilai.kolektif', [...$konteks, 'komponen' => [$baru->id, $f1->id]]))->assertOk()
            ->assertViewHas('komponenDipilih', fn ($items) => $items->modelKeys() === [$f1->id, $baru->id]);
        $this->get(route('input-nilai.kolektif', [...$konteks, 'urut_tanggal' => 'terlama', 'komponen' => [$f3->id, $f1->id]]))->assertOk()
            ->assertViewHas('komponenDipilih', fn ($items) => $items->modelKeys() === [$f1->id, $f3->id]);
        $this->assertSame(1, $f3->fresh()->urutan_kolom);
    }

    public function test_urut_kolom_menolak_akses_luar_cakupan_pindah_kelompok_dan_versi_lama(): void
    {
        $d = $this->data();
        $f1 = $d['formatif']->id;
        $f2 = $this->komponen($d['mapelA'], 'formatif', 'Tugas tambahan')->id;
        $s1 = $this->komponen($d['mapelA'], 'sumatif', 'Sumatif harian')->id;
        $konteks = ['guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil',
            'tahun_pelajaran_id' => $d['tahun']->id, 'kelas_id' => $d['kelasA']->id];
        $this->actingAs($d['guru']);
        $sidik = $this->get(route('input-nilai.kolektif', $konteks))->assertOk()->viewData('sidikUrutan');
        $url = route('input-nilai.kolektif.urutan');
        $payload = [...$konteks, 'sidik' => $sidik, 'urutan' => [$f2, $f1, $s1]];
        $this->patch($url, [...$payload, 'guru_mata_pelajaran_id' => $d['asing']->guru_mata_pelajaran_id])->assertNotFound();
        foreach ([[$f2, $s1], [$f2, $f1, $d['formatifB']->id], [$f1, $d['sts']->id, $s1], [$s1, $f1, $f2]] as $salah) {
            $this->patch($url, [...$payload, 'urutan' => $salah])->assertSessionHasErrors('urutan');
        }
        $this->patch($url, [...$payload, 'urutan' => [$f1, $f1, $s1]])->assertSessionHasErrors('urutan.0');
        $this->assertSame(0, KomponenNilai::whereNotNull('urutan_kolom')->count());

        $this->patch($url, $payload)->assertSessionHasNoErrors();
        $this->patch($url, [...$payload, 'urutan' => [$f1, $f2, $s1]])
            ->assertSessionHasErrors(['urutan' => 'Daftar atau urutan komponen sudah berubah. Muat ulang halaman.']);
        $this->assertSame(2, $d['formatif']->fresh()->urutan_kolom);
    }

    public function test_export_excel_membatasi_cakupan_dan_tidak_mengubah_predikat_menjadi_angka(): void
    {
        $d = $this->data();
        $this->actingAs($d['guru']);
        $this->get(route('input-nilai.kolektif.export', [
            'guru_mata_pelajaran_id' => $d['asing']->guru_mata_pelajaran_id, 'semester' => 'ganjil',
        ]))->assertNotFound();
        $this->getJson(route('input-nilai.kolektif.export', [
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'semua',
        ]))->assertUnprocessable()->assertJsonValidationErrors('semester');

        $d['mapelA']->mataPelajaran->update(['kelompok' => 'Ekstrakurikuler']);
        $d['formatif']->nilaiSiswa()->firstOrFail()->update(['nilai' => null, 'predikat' => 'SB']);
        [$nilai] = $this->bacaExport($this->get(route('input-nilai.kolektif.export', [
            'guru_mata_pelajaran_id' => $d['mapelA']->id, 'semester' => 'ganjil',
        ]))->assertOk());
        $this->assertSame('SB', (string) $this->selExcel($nilai, 'D6')->is->t);
        $this->assertFalse(isset($this->selExcel($nilai, 'F6')->f));
    }

    private function skemaExport(array $data, array $bobot, ?int $tingkat): SkemaBobotNilai
    {
        return SkemaBobotNilai::create([
            'tahun_pelajaran_id' => $data['tahun']->id, 'semester' => 'ganjil', 'tingkat' => $tingkat,
            'bobot_formatif' => $bobot[0], 'bobot_sumatif' => $bobot[1],
            'bobot_sts' => $bobot[2], 'bobot_sas_saj' => $bobot[3], 'aktif' => true,
        ]);
    }

    private function bacaExport(TestResponse $respons, ?string $simpan = null): array
    {
        $isi = $respons->streamedContent();
        $nama = tempnam(sys_get_temp_dir(), 'uji-xlsx-');
        file_put_contents($nama, $isi);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($nama));
            $lembar = [];
            foreach (['xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $path) {
                $xml = new SimpleXMLElement($zip->getFromName($path));
                $lembar[] = $xml;
            }
            $zip->close();
        } finally {
            unlink($nama);
        }
        if ($simpan && getenv('NUSA_CAPTURE_NILAI_EXPORT')) {
            $dir = storage_path('framework/testing/input-nilai');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/'.$simpan.'.xlsx', $isi);
        }

        return $lembar;
    }

    private function selExcel(SimpleXMLElement $sheet, string $ref): SimpleXMLElement
    {
        $sheet->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return $sheet->xpath('//x:c[@r="'.$ref.'"]')[0];
    }

    private function simpanKolektif(array $data, array $perubahan, ?int $penugasanId = null)
    {
        return $this->postJson(route('input-nilai.kolektif.store'), [
            'guru_mata_pelajaran_id' => $penugasanId ?? $data['mapelA']->id,
            'semester' => 'ganjil',
            'perubahan' => $perubahan,
        ]);
    }

    private function sel(KomponenNilai $komponen, Siswa $siswa, ?string $nilai, ?string $awal = null): array
    {
        return [
            'komponen_nilai_id' => $komponen->id, 'siswa_id' => $siswa->id, 'nilai' => $nilai, 'nilai_awal' => $awal,
        ];
    }

    private function asesmenKelas(array $d, KomponenNilai $komponen, string $kode, array $override = []): KelasUjianCbt
    {
        $ujian = UjianCbt::create([
            'jenis_ujian_cbt_id' => JenisUjianCbt::where('kode', 'ASESMEN_KELAS')->value('id'),
            'tahun_pelajaran_id' => $d['tahun']->id, 'mata_pelajaran_id' => $d['mapelA']->mata_pelajaran_id,
            'kode' => $kode, 'nama' => $komponen->nama, 'semester' => 'ganjil', 'tingkat' => 8, 'alur' => 'kelas',
            'tanggal_mulai' => now()->subHours(2), 'tanggal_selesai' => now()->subHour(),
            'status' => 'terjadwal', 'jumlah_soal' => 1, 'dibuat_oleh_pengguna_id' => $d['guru']->id,
            ...$override,
        ]);

        return $ujian->kelasUjianCbt()->create(['kelas_id' => $d['kelasA']->id, 'komponen_nilai_id' => $komponen->id]);
    }

    private function pesertaAsesmen(KelasUjianCbt $kelas, Siswa $siswa, array $override = []): PesertaUjianCbt
    {
        return $kelas->pesertaUjianCbt()->create([
            'ujian_cbt_id' => $kelas->ujian_cbt_id,
            'anggota_kelas_id' => AnggotaKelas::where('siswa_id', $siswa->id)->where('kelas_id', $kelas->kelas_id)->value('id'),
            'nomor_peserta' => 'UJI-'.$siswa->id, 'status' => 'aktif',
            ...$override,
        ]);
    }

    private function selUjianManual(KomponenNilai $komponen, PesertaUjianCbt $peserta, Siswa $siswa, string $nilai): array
    {
        return $this->sel($komponen, $siswa, $nilai) + [
            'asesmen_kelas_id' => $peserta->ujian_cbt_id,
            'alasan_ujian_manual' => 'Sudah mengikuti ujian tertulis.',
        ];
    }

    private function capture(string $name, string $html): void
    {
        if (! getenv('NUSA_CAPTURE_NILAI_UI')) {
            return;
        }
        $dir = storage_path('framework/testing/input-nilai');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/'.$name.'.html', $html);
    }

    private function filter(array $d, array $changes = []): array
    {
        return array_replace(['tahun_pelajaran_id' => $d['tahun']->id, 'semester' => 'ganjil', 'kelas_id' => $d['kelasA']->id, 'jenis_komponen' => 'formatif'], $changes);
    }

    private function data(): array
    {
        $this->travelTo(now()->setDate(2026, 10, 4));
        $tahun = TahunPelajaran::create(['nama' => '2026/2027', 'tanggal_mulai' => '2026-07-01', 'tanggal_selesai' => '2027-06-30', 'aktif' => true]);
        $tahunLama = TahunPelajaran::create(['nama' => '2025/2026', 'tanggal_mulai' => '2025-07-01', 'tanggal_selesai' => '2026-06-30', 'aktif' => false]);
        $kelasA = $this->kelas($tahun, 'VIII.A Bilingual');
        $kelasB = $this->kelas($tahun, 'VIII.D');
        $kelasLain = $this->kelas($tahun, 'IX.C');
        $kelasLama = $this->kelas($tahunLama, 'VII.A');
        $pegawai = Pegawai::create(['nama_lengkap' => 'Guru Informatika', 'aktif' => true]);
        $pegawaiLain = Pegawai::create(['nama_lengkap' => 'Guru Lain', 'aktif' => true]);
        $guru = Pengguna::create(['pegawai_id' => $pegawai->id, 'nama' => 'Guru Informatika', 'username' => 'guru-filter-nilai', 'kata_sandi' => 'rahasia', 'peran' => 'pegawai', 'aktif' => true, 'wajib_ganti_kata_sandi' => false]);
        $guru->daftarPeran()->attach(Peran::where('kode', 'guru_mapel')->firstOrFail());
        $mapel = MataPelajaran::create(['nama' => 'Informatika', 'aktif' => true]);
        $mapelA = $this->penugasan($tahun, $kelasA, $pegawai, $mapel);
        $mapelB = $this->penugasan($tahun, $kelasB, $pegawai, $mapel);
        $mapelLama = $this->penugasan($tahunLama, $kelasLama, $pegawai, $mapel);
        $mapelLain = $this->penugasan($tahun, $kelasLain, $pegawaiLain, $mapel);
        $nonaktif = $this->penugasan($tahun, $kelasLain, $pegawai, $mapel);
        $nonaktif->update(['aktif' => false]);
        $formatif = $this->komponen($mapelA, 'formatif', 'Bilangan Biner dan Penerapannya dalam Sistem Komputer');
        $sts = $this->komponen($mapelA, 'sts', 'Sumatif Tengah Semester');
        $genap = $this->komponen($mapelA, 'formatif', 'Formatif genap', 'genap');
        $formatifB = $this->komponen($mapelB, 'formatif', 'LKPD 1 - Literasi Digital');
        $lama = $this->komponen($mapelLama, 'formatif', 'Formatif tahun sebelumnya', 'genap');
        $asing = $this->komponen($mapelLain, 'formatif', 'Komponen guru lain');
        $this->komponen($mapelA, 'formatif', 'Komponen nonaktif')->update(['aktif' => false]);
        $this->komponen($nonaktif, 'formatif', 'Penugasan nonaktif');
        $siswa = $this->siswa($tahun, $kelasA, 'Aditya Fathur Rahman', '26001');
        $siswaB = $this->siswa($tahun, $kelasB, 'Nilai siswa B', '26002');
        NilaiSiswa::create(['komponen_nilai_id' => $formatif->id, 'siswa_id' => $siswa->id, 'nilai' => 80]);

        return compact('tahun', 'tahunLama', 'kelasA', 'kelasB', 'kelasLama', 'kelasLain', 'guru', 'mapelA', 'formatif', 'sts', 'genap', 'formatifB', 'lama', 'asing', 'siswa', 'siswaB');
    }

    private function kelas(TahunPelajaran $tahun, string $nama): Kelas
    {
        return Kelas::create(['tahun_pelajaran_id' => $tahun->id, 'nama' => $nama, 'tingkat' => 8, 'aktif' => true]);
    }

    private function penugasan(TahunPelajaran $tahun, Kelas $kelas, Pegawai $pegawai, MataPelajaran $mapel): GuruMataPelajaran
    {
        return GuruMataPelajaran::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'pegawai_id' => $pegawai->id, 'mata_pelajaran_id' => $mapel->id, 'jenis_penugasan' => 'pengampu', 'aktif' => true]);
    }

    private function komponen(GuruMataPelajaran $penugasan, string $jenis, string $nama, string $semester = 'ganjil'): KomponenNilai
    {
        return KomponenNilai::create(['guru_mata_pelajaran_id' => $penugasan->id, 'semester' => $semester, 'jenis_komponen' => $jenis, 'nama' => $nama, 'aktif' => true, 'urutan' => 1]);
    }

    private function siswa(TahunPelajaran $tahun, Kelas $kelas, string $nama, string $nis, int $nomorAbsen = 1): Siswa
    {
        $siswa = Siswa::create(['nama_lengkap' => $nama, 'nis' => $nis, 'aktif' => true]);
        AnggotaKelas::create(['tahun_pelajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'siswa_id' => $siswa->id, 'nomor_absen' => $nomorAbsen, 'status_keanggotaan' => 'aktif']);

        return $siswa;
    }
}
