<?php

namespace App\Services\Nilai;

use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\KomponenNilai;
use App\Models\NilaiSiswa;
use App\Models\Pengguna;
use App\Support\UrutanKolomNilai;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InputNilaiKolektifService
{
    public const MAKS_KOMPONEN = 50;

    public function __construct(
        private readonly InputNilaiService $inputNilai,
        private readonly PublikasiNilaiService $publikasi,
        private readonly NilaiPenggantiCbtService $nilaiPengganti,
    ) {}

    public function alasanTerkunci(KomponenNilai $komponen): ?string
    {
        return match (true) {
            $komponen->kelas_ujian_cbt_exists => 'Dikelola melalui CBT',
            $komponen->dikelola_cbt_terpusat => KomponenNilai::CBT_BELUM_TERTAUT,
            $komponen->sts_manual_difinalisasi_pada !== null => 'STS sudah final',
            $komponen->nilai_remedial_asesmen_kelas_exists => 'Remedial Asesmen Kelas CBT aktif',
            default => null,
        };
    }

    public function simpanUrutan(Pengguna $pengguna, int $penugasanId, string $semester, array $ids, string $sidik): GuruMataPelajaran
    {
        return DB::transaction(function () use ($pengguna, $penugasanId, $semester, $ids, $sidik) {
            $penugasan = $this->inputNilai->queryGuruMataPelajaranDalamCakupan($pengguna)
                ->where('aktif', true)->lockForUpdate()->findOrFail($penugasanId);
            $komponen = $penugasan->komponenNilai()->where('aktif', true)->where('semester', $semester)
                ->whereIn('jenis_komponen', array_keys(UrutanKolomNilai::BISA_DIGESER))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if (! hash_equals(UrutanKolomNilai::sidik($komponen), $sidik)) {
                throw ValidationException::withMessages(['urutan' => 'Daftar atau urutan komponen sudah berubah. Muat ulang halaman.']);
            }
            $urutan = collect($ids)->map(fn ($id) => (int) $id);
            if ($urutan->sort()->values()->all() !== $komponen->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['urutan' => 'Urutan harus berisi semua komponen Formatif dan Sumatif Harian dalam penugasan ini.']);
            }
            $kodeJenis = array_flip(array_keys(UrutanKolomNilai::BISA_DIGESER));
            $jenisTerurut = $urutan->map(fn ($id) => $kodeJenis[$komponen[$id]->jenis_komponen]);
            if ($jenisTerurut->all() !== $jenisTerurut->sort()->values()->all()) {
                throw ValidationException::withMessages(['urutan' => 'Komponen hanya dapat digeser di dalam kelompok yang sama.']);
            }

            foreach ($urutan as $posisi => $id) {
                if ($komponen[$id]->urutan_kolom !== $posisi + 1) {
                    KomponenNilai::query()->whereKey($id)->toBase()->update(['urutan_kolom' => $posisi + 1]);
                }
            }

            return $penugasan;
        }, 3);
    }

    public function simpan(Pengguna $pengguna, int $penugasanId, string $semester, array $perubahan, bool $izinkanUjianManual = false): array
    {
        return DB::transaction(function () use ($pengguna, $penugasanId, $semester, $perubahan, $izinkanUjianManual) {
            $penugasan = $this->inputNilai->queryGuruMataPelajaranDalamCakupan($pengguna)
                ->where('aktif', true)->with('mataPelajaran')->lockForUpdate()->findOrFail($penugasanId);
            $komponenIds = collect($perubahan)->pluck('komponen_nilai_id')->map(fn ($id) => (int) $id)->unique()->values();
            if ($komponenIds->count() > self::MAKS_KOMPONEN) {
                throw ValidationException::withMessages(['perubahan' => 'Terlalu banyak komponen dalam satu penyimpanan.']);
            }

            $komponen = $penugasan->komponenNilai()->where('aktif', true)->where('semester', $semester)
                ->whereKey($komponenIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($komponen->count() !== $komponenIds->count()) {
                throw ValidationException::withMessages(['perubahan' => 'Ada komponen yang tidak sesuai dengan penugasan atau semester ini.']);
            }
            $komponen->loadExists(['kelasUjianCbt', 'nilaiRemedialAsesmenKelas']);

            $siswaIds = collect($perubahan)->pluck('siswa_id')->map(fn ($id) => (int) $id)->unique();
            $anggotaAktif = AnggotaKelas::query()
                ->where('kelas_id', $penugasan->kelas_id)
                ->where('tahun_pelajaran_id', $penugasan->tahun_pelajaran_id)
                ->where('status_keanggotaan', 'aktif')
                ->whereIntegerInRaw('siswa_id', $siswaIds)->get(['id', 'siswa_id', 'kelas_id', 'tahun_pelajaran_id']);
            if ($siswaIds->diff($anggotaAktif->pluck('siswa_id'))->isNotEmpty()) {
                throw ValidationException::withMessages(['perubahan' => 'Ada siswa yang tidak terdaftar aktif pada kelas ini.']);
            }

            $predikat = $penugasan->mataPelajaran->menggunakanPredikat();
            $kunciNilai = $predikat ? 'predikat' : 'nilai';
            $masukan = array_column($perubahan, 'nilai');
            if (! $predikat) {
                $masukan = $this->inputNilai->normalisasiNilaiMasukan($masukan);
            }
            $pesan = collect($this->inputNilai->pesanValidasi())->mapWithKeys(
                fn ($pesan, $key) => [str_replace($kunciNilai.'.*.', 'sel.*.', $key) => $pesan]
            )->all();
            Validator::make(['sel' => $masukan], ['sel.*' => $this->inputNilai->aturanIsiNilai($predikat)], $pesan)->validate();

            $konteksUjianManual = collect();
            if ($izinkanUjianManual) {
                $tertautCbt = $komponen->filter(fn (KomponenNilai $item) => $item->kelas_ujian_cbt_exists)->load('kelasUjianCbt.ujianCbt');
                $konteksUjianManual = $tertautCbt->filter(fn ($item) => $this->nilaiPengganti->asesmenKelasDapatDitampilkan($item))
                    ->map(fn ($item) => $this->nilaiPengganti->konteks($item, $anggotaAktif, kunci: true))
                    ->filter(fn ($konteks) => $konteks['asesmen_kelas'] ?? false);
            }

            $nilaiLama = NilaiSiswa::query()->whereIntegerInRaw('komponen_nilai_id', $komponenIds)
                ->whereIntegerInRaw('siswa_id', $siswaIds)->lockForUpdate()->get()
                ->groupBy('komponen_nilai_id')->map(fn ($nilai) => $nilai->keyBy('siswa_id'));
            $sudahDilihat = [];
            $simpan = [];
            $hapus = [];
            $ujianManual = [];
            foreach ($perubahan as $index => $sel) {
                $komponenId = (int) $sel['komponen_nilai_id'];
                $siswaId = (int) $sel['siswa_id'];
                $lokasi = 'sel.'.$index;
                if (isset($sudahDilihat[$komponenId][$siswaId])) {
                    throw ValidationException::withMessages([$lokasi => 'Sel nilai yang sama dikirim lebih dari sekali.']);
                }
                $sudahDilihat[$komponenId][$siswaId] = true;

                $konteks = $konteksUjianManual->get($komponenId);
                if ($konteks === null && ($alasan = $this->alasanTerkunci($komponen->get($komponenId)))) {
                    throw ValidationException::withMessages([$lokasi => rtrim($alasan, '.').'. Nilai tidak diubah.']);
                }
                if ($konteks === null && (array_key_exists('alasan_ujian_manual', $sel) || array_key_exists('alasan_ujian_manual_awal', $sel) || isset($sel['asesmen_kelas_id']))) {
                    throw ValidationException::withMessages([$lokasi => 'Tujuan nilai ujian manual berubah. Muat ulang halaman.']);
                }
                $tersimpan = $nilaiLama->get($komponenId)?->get($siswaId);
                $asal = $tersimpan?->{$kunciNilai};
                if ($asal !== $sel['nilai_awal']) {
                    throw ValidationException::withMessages([$lokasi => 'Nilai ini sudah berubah. Muat ulang untuk memeriksa sebelum menyimpan.']);
                }

                $nilai = blank($masukan[$index]) ? null : ($predikat ? $masukan[$index] : number_format((float) $masukan[$index], 2, '.', ''));
                if ($konteks !== null) {
                    if ($alasan = $this->nilaiPengganti->alasanTerkunci($konteks, $siswaId, $tersimpan)) {
                        throw ValidationException::withMessages([$lokasi => $alasan]);
                    }
                    if ((int) ($sel['asesmen_kelas_id'] ?? 0) !== $konteks['ujian_cbt_id']) {
                        throw ValidationException::withMessages([$lokasi => 'Acuan Asesmen Kelas CBT berubah. Muat ulang halaman.']);
                    }
                    if (trim((string) $tersimpan?->catatan) !== trim((string) ($sel['alasan_ujian_manual_awal'] ?? ''))) {
                        throw ValidationException::withMessages([$lokasi => 'Alasan ujian manual sudah berubah. Muat ulang halaman.']);
                    }
                    $ujianManual[$komponenId]['nilai'][$siswaId] = $nilai;
                    $ujianManual[$komponenId]['catatan'][$siswaId] = $sel['alasan_ujian_manual'] ?? null;
                    $ujianManual[$komponenId]['lokasi'][$siswaId] = $lokasi;

                    continue;
                }
                if ($nilai === $asal) {
                    continue;
                }
                if ($nilai === null && blank($tersimpan?->catatan)) {
                    $hapus[] = $tersimpan->id;

                    continue;
                }
                $simpan[] = [
                    'komponen_nilai_id' => $komponenId,
                    'siswa_id' => $siswaId,
                    'nilai' => $predikat ? null : $nilai,
                    'predikat' => $predikat ? $nilai : null,
                ];
            }

            if ($hapus !== []) {
                NilaiSiswa::query()->whereIntegerInRaw('id', $hapus)->delete();
            }
            foreach (array_chunk($simpan, 150) as $batch) {
                NilaiSiswa::query()->upsert($batch, ['komponen_nilai_id', 'siswa_id'], ['nilai', 'predikat']);
            }

            $jumlah = count($simpan) + count($hapus);
            foreach ($ujianManual as $komponenId => $data) {
                $jumlah += $this->nilaiPengganti->simpan(
                    $pengguna, $komponen->get($komponenId), $konteksUjianManual->get($komponenId), $data, $data['lokasi'],
                );
            }

            return [
                'jumlah' => $jumlah,
                'kembali_draf' => $jumlah > 0 && $this->publikasi->tandaiDraf($penugasanId, $semester),
            ];
        }, 3);
    }
}
