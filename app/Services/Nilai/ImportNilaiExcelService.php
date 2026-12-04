<?php

namespace App\Services\Nilai;

use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\NilaiSiswa;
use App\Models\Pengguna;
use App\Support\FormatExcelNilai;
use App\Support\PembacaExcelNilaiRapor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImportNilaiExcelService
{
    private const MAKS_PERUBAHAN = 5000;

    public function __construct(
        private readonly PembacaExcelNilaiRapor $pembaca,
        private readonly InputNilaiService $inputNilai,
        private readonly InputNilaiKolektifService $kolektif,
    ) {}

    public function penugasan(Pengguna $pengguna, int $id, bool $kunci = false): GuruMataPelajaran
    {
        return $this->inputNilai->queryGuruMataPelajaranDalamCakupan($pengguna)
            ->where('aktif', true)->with(['mataPelajaran', 'kelas', 'tahunPelajaran', 'pegawai'])
            ->when($kunci, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function tinjau(GuruMataPelajaran $penugasan, string $semester, string $path): array
    {
        ['metadata' => $metadata, 'baris' => $baris] = $this->pembaca->baca($path);
        $cakupan = FormatExcelNilai::cakupan($penugasan, $semester);
        if ($metadata['cakupan'] !== $cakupan) {
            $this->tolak('Kelas, mata pelajaran, tahun pelajaran, semester, atau jenis penilaian pada file tidak sesuai dengan pilihan ini.');
        }

        $header = ['A' => 'No.', 'B' => 'Nama', 'C' => 'Kelas'];
        $kolom = $metadata['komponen'];
        $kolomId = $metadata['kolom_id'];
        foreach ($kolom as $huruf => $item) {
            $header[$huruf] = $item['nama'];
        }
        $header[$metadata['kolom_akhir']] = 'Nilai Akhir Sementara';
        $header[$kolomId] = FormatExcelNilai::HEADER_ID;
        foreach ($header as $huruf => $label) {
            if (($baris[FormatExcelNilai::BARIS_HEADER][$huruf] ?? null) !== ['nilai' => trim($label), 'literal' => true]) {
                $this->tolak('Susunan kolom tidak sesuai dengan ekspor NUSA. Judul kolom dan identitas siswa tidak boleh diubah.');
            }
        }
        // The marker travels with a whole Excel column, even if two headings are identical.
        $barisKomponen = array_filter($baris, fn ($row) => ($row['A'] ?? null) === ['nilai' => FormatExcelNilai::PENANDA_KOMPONEN, 'literal' => true]);
        if (count($barisKomponen) !== 1) {
            $this->tolak('Penanda komponen tidak ditemukan. Unduh ulang Excel dari NUSA.');
        }
        $penanda = reset($barisKomponen);
        foreach ($kolom as $huruf => $item) {
            if (($penanda[$huruf] ?? null) !== ['nilai' => (string) $item['id'], 'literal' => true]) {
                $this->tolak('Urutan kolom komponen berubah. Gunakan susunan asli file ekspor NUSA.');
            }
        }
        $baris = array_diff_key($baris, $barisKomponen);

        $anggota = $this->anggotaAktif($penugasan)->whereIntegerInRaw('id', array_keys($metadata['siswa']))->pluck('siswa_id', 'id');
        $komponen = $penugasan->komponenNilai()->where('semester', $semester)->where('aktif', true)
            ->whereIntegerInRaw('id', array_column($kolom, 'id'))->withExists(['kelasUjianCbt', 'nilaiRemedialAsesmenKelas'])->get()->keyBy('id');
        $tersimpan = NilaiSiswa::query()->whereIntegerInRaw('komponen_nilai_id', $komponen->keys())
            ->whereIntegerInRaw('siswa_id', $anggota->values())->get()->groupBy('siswa_id')->map(fn ($nilai) => $nilai->keyBy('komponen_nilai_id'));
        $predikat = $cakupan['predikat'];
        $aturanNilai = $this->inputNilai->aturanIsiNilai($predikat);
        $perubahan = [];
        $komponenDiubah = [];
        $identitasDilihat = [];
        $jumlahKesalahan = 0;
        $kesalahan = [];
        $catat = function (string $lokasi, string $pesan) use (&$jumlahKesalahan, &$kesalahan): void {
            $jumlahKesalahan++;
            if (count($kesalahan) < 50) {
                $kesalahan[] = compact('lokasi', 'pesan');
            }
        };

        ksort($baris, SORT_NUMERIC);
        $kolomMasukan = array_fill_keys(['B', 'C', $kolomId, ...array_keys($kolom)], true);
        foreach ($baris as $nomor => $row) {
            if ($nomor <= FormatExcelNilai::BARIS_HEADER || ! $this->barisTerisi(array_intersect_key($row, $kolomMasukan))) {
                continue;
            }

            $id = ($row[$kolomId]['literal'] ?? false) ? $row[$kolomId]['nilai'] : '';
            $siswa = $metadata['siswa'][$id] ?? null;
            if (! $siswa || isset($identitasDilihat[$id])
                || ($row['B'] ?? null) !== ['nilai' => trim($siswa['nama']), 'literal' => true]
                || ($row['C'] ?? null) !== ['nilai' => trim($metadata['nama_kelas']), 'literal' => true]) {
                $catat("Baris {$nomor}", 'Identitas siswa tidak cocok atau barisnya terduplikat. Unduh lagi file dari NUSA.');

                continue;
            }
            $identitasDilihat[$id] = true;

            foreach ($kolom as $huruf => $item) {
                $sel = $row[$huruf] ?? ['nilai' => '', 'literal' => true];
                $alamat = $huruf.$nomor;
                if (! $sel['literal']) {
                    $catat($alamat, 'Isi nilai langsung, bukan rumus, tanggal, atau nilai galat Excel.');

                    continue;
                }
                if ($sel['nilai'] === '') {
                    continue;
                }
                $masukan = $predikat ? mb_strtoupper($sel['nilai']) : str_replace(',', '.', $sel['nilai']);
                if (strlen($masukan) > 16 || Validator::make(['nilai' => $masukan], ['nilai' => $aturanNilai])->fails()) {
                    $catat($alamat, $predikat ? 'Predikat harus SB, B, C, atau K.' : 'Nilai harus 0 sampai 100, maksimal dua angka desimal.');

                    continue;
                }
                $nilai = $predikat ? $masukan : number_format((float) $masukan, 2, '.', '');
                $awal = $siswa['nilai'][$huruf] ?? null;
                if ($nilai === $awal) {
                    continue;
                }

                $komponenAktif = $komponen->get($item['id']);
                if (! $komponenAktif || FormatExcelNilai::komponen($komponenAktif) !== $item) {
                    $catat($alamat, 'Komponen nilai sudah berubah atau tidak aktif. Unduh ulang Excel.');
                } elseif ((int) $anggota->get($id) !== $siswa['id']) {
                    $catat($alamat, 'Siswa tidak lagi tercatat aktif dalam kelas ini.');
                } elseif ($alasan = $this->kolektif->alasanTerkunci($komponenAktif)) {
                    $catat($alamat, rtrim($alasan, '.').'. Nilai tidak dapat diimpor.');
                } else {
                    $sekarang = $tersimpan->get($siswa['id'])?->get($item['id'])?->{$predikat ? 'predikat' : 'nilai'};
                    if ($nilai === $sekarang) {
                        continue;
                    }
                    if ($awal !== $sekarang) {
                        $catat($alamat, 'Nilai di NUSA sudah berubah sejak file diunduh. Unduh ulang Excel sebelum mengubahnya.');

                        continue;
                    }
                    if (count($perubahan) === self::MAKS_PERUBAHAN) {
                        $this->tolak('Maksimal '.self::MAKS_PERUBAHAN.' perubahan nilai dalam sekali impor. Impor sebagian kolom terlebih dahulu.');
                    }
                    $komponenDiubah[$item['id']] = $item;
                    $perubahan[] = [
                        'alamat' => $alamat, 'anggota_kelas_id' => (int) $id, 'siswa_id' => $siswa['id'],
                        'nama_siswa' => $siswa['nama'], 'komponen_nilai_id' => $item['id'], 'nama_komponen' => $item['nama'],
                        'nilai' => $nilai, 'nilai_awal' => $sekarang,
                    ];
                }
            }
        }

        if (count($komponenDiubah) > InputNilaiKolektifService::MAKS_KOMPONEN) {
            $this->tolak('Maksimal '.InputNilaiKolektifService::MAKS_KOMPONEN.' komponen dapat diubah sekaligus. Impor sebagian kolom terlebih dahulu.');
        }

        return compact('cakupan', 'perubahan', 'komponenDiubah', 'kesalahan', 'jumlahKesalahan');
    }

    public function simpan(Pengguna $pengguna, array $pratinjau): array
    {
        if ($pratinjau['jumlahKesalahan'] || $pratinjau['perubahan'] === []) {
            $this->tolak('Belum ada perubahan nilai yang dapat disimpan.');
        }

        return DB::transaction(function () use ($pengguna, $pratinjau) {
            $cakupan = $pratinjau['cakupan'];
            $penugasan = $this->penugasan($pengguna, $cakupan['penugasan'], kunci: true);
            if (FormatExcelNilai::cakupan($penugasan, $cakupan['semester']) !== $cakupan) {
                $this->tolak('Penugasan sudah berubah. Unggah kembali file sesuai kelas dan mata pelajaran.');
            }
            $komponen = $penugasan->komponenNilai()->where('aktif', true)->where('semester', $cakupan['semester'])
                ->whereKey(array_keys($pratinjau['komponenDiubah']))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($pratinjau['komponenDiubah'] as $id => $item) {
                if (! $komponen->has($id) || FormatExcelNilai::komponen($komponen[$id]) !== $item) {
                    $this->tolak('Komponen nilai sudah berubah. Unduh ulang Excel lalu periksa nilai sebelum mengimpor.');
                }
            }
            $anggota = $this->anggotaAktif($penugasan)->whereIntegerInRaw('id', array_column($pratinjau['perubahan'], 'anggota_kelas_id'))
                ->orderBy('id')->lockForUpdate()->pluck('siswa_id', 'id');
            foreach ($pratinjau['perubahan'] as $sel) {
                if ((int) $anggota->get($sel['anggota_kelas_id']) !== $sel['siswa_id']) {
                    $this->tolak('Daftar siswa aktif sudah berubah. Unggah ulang file sesuai kelas terbaru.');
                }
            }

            return $this->kolektif->simpan($pengguna, $penugasan->id, $cakupan['semester'], $pratinjau['perubahan']);
        }, 3);
    }

    private function anggotaAktif(GuruMataPelajaran $penugasan): Builder
    {
        return AnggotaKelas::query()->where('kelas_id', $penugasan->kelas_id)
            ->where('tahun_pelajaran_id', $penugasan->tahun_pelajaran_id)->where('status_keanggotaan', 'aktif');
    }

    private function barisTerisi(array $row): bool
    {
        foreach ($row as $sel) {
            if ($sel['nilai'] !== '' || ! $sel['literal']) {
                return true;
            }
        }

        return false;
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['berkas_excel' => $pesan]);
    }
}
