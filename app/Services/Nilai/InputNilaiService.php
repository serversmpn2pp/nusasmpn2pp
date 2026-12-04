<?php

namespace App\Services\Nilai;

use App\Models\AnggotaKelas;
use App\Models\GuruMataPelajaran;
use App\Models\KomponenNilai;
use App\Models\MataPelajaran;
use App\Models\NilaiSiswa;
use App\Models\Pengguna;
use App\Models\PublikasiNilaiSiswa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InputNilaiService
{
    public function __construct(
        private readonly KomponenNilaiService $komponenNilai,
        private readonly PublikasiNilaiService $publikasiNilai,
        private readonly NilaiPenggantiCbtService $nilaiPenggantiCbt,
    ) {}

    public function queryKomponenDalamCakupan(Pengguna $pengguna): Builder
    {
        return $this->komponenNilai->queryKomponenDalamCakupan($pengguna);
    }

    public function queryGuruMataPelajaranDalamCakupan(Pengguna $pengguna): Builder
    {
        return $this->komponenNilai->queryGuruMataPelajaranDalamCakupan($pengguna);
    }

    public function ambilKomponenDalamCakupan(
        Pengguna $pengguna,
        int|string $komponenNilaiId,
    ): KomponenNilai {
        return $this->queryKomponenDalamCakupan($pengguna)
            ->with([
                'guruMataPelajaran.tahunPelajaran',
                'guruMataPelajaran.kelas',
                'guruMataPelajaran.mataPelajaran',
                'guruMataPelajaran.pegawai',
            ])
            ->where('aktif', true)
            ->whereKey($komponenNilaiId)
            ->firstOrFail();
    }

    public function aturanValidasi(KomponenNilai $komponenNilai): array
    {
        $menggunakanPredikat = $komponenNilai
            ->guruMataPelajaran?->mataPelajaran?->menggunakanPredikat() ?? false;

        $aturan = [
            'komponen_nilai_id' => ['required', 'integer', Rule::exists('komponen_nilai', 'id')],
            'nilai' => ['nullable', 'array'],
            'predikat' => ['nullable', 'array'],
            'catatan' => ['nullable', 'array'],
            'catatan.*' => ['nullable', 'string', 'max:255'],
        ];

        if ($menggunakanPredikat) {
            $aturan['predikat.*'] = $this->aturanIsiNilai(true);
        } else {
            $aturan['nilai.*'] = $this->aturanIsiNilai(false);
        }

        return $aturan;
    }

    public function aturanIsiNilai(bool $predikat): array
    {
        return $predikat
            ? ['nullable', Rule::in(MataPelajaran::PREDIKAT_NILAI)]
            : ['nullable', 'numeric', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/', 'min:0', 'max:100'];
    }

    public function pesanValidasi(): array
    {
        return [
            'nilai.*.numeric' => 'Nilai harus berupa angka.',
            'nilai.*.regex' => 'Nilai maksimal menggunakan 2 angka di belakang koma.',
            'nilai.*.min' => 'Nilai minimal 0.',
            'nilai.*.max' => 'Nilai maksimal 100.',
            'predikat.*.in' => 'Predikat harus SB, B, C, atau K.',
        ];
    }

    public function normalisasiNilaiMasukan(mixed $nilai): mixed
    {
        if (! is_array($nilai)) {
            return $nilai;
        }

        return collect($nilai)
            ->map(function (mixed $item): mixed {
                if (! is_string($item)) {
                    return $item;
                }

                $item = trim($item);

                return $item === '' ? '' : str_replace(',', '.', $item);
            })
            ->all();
    }

    public function simpan(
        Pengguna $pengguna,
        KomponenNilai $komponenNilai,
        array $data,
    ): bool {
        $this->komponenNilai->pastikanBolehAksesKomponen($pengguna, $komponenNilai);
        abort_unless($komponenNilai->aktif, 404);
        $komponenNilai->loadMissing('guruMataPelajaran.mataPelajaran');

        $menggunakanPredikat = $komponenNilai
            ->guruMataPelajaran?->mataPelajaran?->menggunakanPredikat() ?? false;
        $kelasId = $komponenNilai->guruMataPelajaran?->kelas_id;
        $anggotaKelas = $kelasId ? $this->ambilAnggotaKelas((int) $kelasId) : collect();
        $siswaIds = $anggotaKelas->pluck('siswa_id')->map(fn ($id) => (int) $id);
        $idsDikirim = collect(array_keys($data['nilai'] ?? []))
            ->merge(array_keys($data['predikat'] ?? []))
            ->merge(array_keys($data['catatan'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($idsDikirim->diff($siswaIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'komponen_nilai_id' => 'Ada data siswa yang tidak sesuai dengan kelas komponen nilai ini.',
            ]);
        }

        $nilaiBerubah = DB::transaction(function () use ($pengguna, $komponenNilai, $anggotaKelas, $siswaIds, $data, $menggunakanPredikat, $kelasId) {
            $terkunci = KomponenNilai::lockForUpdate()->findOrFail($komponenNilai->id);
            $terkunci->load('guruMataPelajaran');
            $this->komponenNilai->pastikanBolehAksesKomponen($pengguna, $terkunci);
            if (! $terkunci->aktif || $terkunci->guru_mata_pelajaran_id !== $komponenNilai->guru_mata_pelajaran_id
                || $terkunci->semester !== $komponenNilai->semester || $terkunci->jenis_komponen !== $komponenNilai->jenis_komponen) {
                throw ValidationException::withMessages(['komponen_nilai_id' => 'Komponen nilai telah berubah. Muat ulang sebelum menyimpan.']);
            }
            $konteksCbt = $this->nilaiPenggantiCbt->konteks($terkunci, $anggotaKelas, kunci: true);
            if ($konteksCbt['asesmen_kelas'] ?? false) {
                if (empty($data['asesmen_kelas_id']) || (int) $data['asesmen_kelas_id'] !== ($konteksCbt['ujian_cbt_id'] ?? null)) {
                    throw ValidationException::withMessages([
                        'komponen_nilai_id' => $konteksCbt['alasan'] ?? 'Buka kembali komponen Asesmen Kelas CBT di web sebelum menyimpan nilai ujian manual.',
                    ]);
                }
            } elseif (isset($data['asesmen_kelas_id'])) {
                throw ValidationException::withMessages(['komponen_nilai_id' => 'Tujuan nilai ujian manual berubah. Muat ulang halaman.']);
            }
            if ($konteksCbt !== null) {
                return $this->nilaiPenggantiCbt->simpan($pengguna, $terkunci, $konteksCbt, $data) > 0;
            }

            foreach ($siswaIds as $siswaId) {
                $nilaiMentah = $data['nilai'][$siswaId] ?? $data['nilai'][(string) $siswaId] ?? null;
                $predikatMentah = $data['predikat'][$siswaId] ?? $data['predikat'][(string) $siswaId] ?? null;
                $catatanMentah = $data['catatan'][$siswaId] ?? $data['catatan'][(string) $siswaId] ?? '';
                $catatan = trim((string) $catatanMentah);
                $nilai = $menggunakanPredikat || $nilaiMentah === null || $nilaiMentah === ''
                    ? null
                    : round((float) $nilaiMentah, 2);
                $predikat = ! $menggunakanPredikat || blank($predikatMentah)
                    ? null
                    : mb_strtoupper(trim((string) $predikatMentah));

                if ($nilai === null && $predikat === null && $catatan === '') {
                    NilaiSiswa::query()
                        ->where('komponen_nilai_id', $komponenNilai->id)
                        ->where('siswa_id', $siswaId)
                        ->delete();

                    continue;
                }

                NilaiSiswa::query()->updateOrCreate(
                    [
                        'komponen_nilai_id' => $komponenNilai->id,
                        'siswa_id' => $siswaId,
                    ],
                    [
                        'nilai' => $nilai,
                        'predikat' => $predikat,
                        'catatan' => $catatan ?: null,
                    ],
                );
            }
            if ($terkunci->sts_manual_difinalisasi_pada !== null) {
                $sidik = app(StsManualService::class)->sidik($terkunci, $this->ambilAnggotaKelas((int) $kelasId), $terkunci->nilaiSiswa()->get());
                if (! hash_equals((string) $terkunci->sts_manual_sidik_final, $sidik)) {
                    $terkunci->batalkanFinalisasiStsManual();
                }
            }

            return true;
        }, 3);

        return $nilaiBerubah && $this->publikasiNilai->tandaiDraf(
            (int) $komponenNilai->guru_mata_pelajaran_id,
            $komponenNilai->semester,
        );
    }

    public function publikasikan(
        Pengguna $pengguna,
        GuruMataPelajaran $guruMataPelajaran,
        string $semester,
    ): PublikasiNilaiSiswa {
        $this->pastikanSemesterValid($semester);
        $this->pastikanBolehAksesGuruMataPelajaran($pengguna, $guruMataPelajaran);

        if (! $guruMataPelajaran->aktif) {
            throw ValidationException::withMessages([
                'publikasi' => 'Nilai dari penugasan guru mapel yang tidak aktif tidak dapat dipublikasikan.',
            ]);
        }

        return $this->publikasiNilai->publikasikan(
            $guruMataPelajaran,
            $semester,
            $pengguna->id,
        );
    }

    public function jadikanDraf(
        Pengguna $pengguna,
        GuruMataPelajaran $guruMataPelajaran,
        string $semester,
    ): bool {
        $this->pastikanSemesterValid($semester);
        $this->pastikanBolehAksesGuruMataPelajaran($pengguna, $guruMataPelajaran);

        return $this->publikasiNilai->tandaiDraf(
            (int) $guruMataPelajaran->id,
            $semester,
        );
    }

    public function ambilAnggotaKelas(int $kelasId)
    {
        return AnggotaKelas::query()
            ->with('siswa')
            ->where('kelas_id', $kelasId)
            ->where('status_keanggotaan', 'aktif')
            ->orderByRaw('nomor_absen IS NULL')
            ->orderBy('nomor_absen')
            ->orderBy('id')
            ->get();
    }

    private function pastikanBolehAksesGuruMataPelajaran(
        Pengguna $pengguna,
        GuruMataPelajaran $guruMataPelajaran,
    ): void {
        abort_unless(
            $this->queryGuruMataPelajaranDalamCakupan($pengguna)
                ->whereKey($guruMataPelajaran->id)
                ->exists(),
            403,
        );
    }

    private function pastikanSemesterValid(string $semester): void
    {
        abort_unless(in_array($semester, ['ganjil', 'genap'], true), 404);
    }
}
