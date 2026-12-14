<?php

namespace App\Services\Cbt;

use App\Models\JawabanPesertaUjianCbt;
use App\Models\NilaiSiswa;
use App\Models\RiwayatRemedialAsesmenKelas;
use App\Models\SoalUjianCbt;
use App\Models\UjianCbt;
use App\Services\Nilai\NilaiPenggantiCbtService;
use App\Services\Nilai\PublikasiNilaiService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TerapkanNilaiCbtService
{
    public function __construct(
        private PublikasiNilaiService $publikasiNilai,
        private KoreksiOtomatisCbtService $koreksiOtomatis,
        private NilaiPenggantiCbtService $nilaiPengganti,
    ) {}

    public function terapkan(UjianCbt $ujianCbt, ?int $penggunaId): array
    {
        return DB::transaction(function () use ($ujianCbt, $penggunaId): array {
            $ujian = UjianCbt::query()->lockForUpdate()->findOrFail($ujianCbt->id);

            return $this->terapkanTerkunci($ujian, $penggunaId);
        });
    }

    private function terapkanTerkunci(UjianCbt $ujianCbt, ?int $penggunaId): array
    {
        if ($ujianCbt->merupakanTka()) {
            throw ValidationException::withMessages(['nilai' => UjianCbt::HASIL_TKA_MANDIRI]);
        }
        if ($ujianCbt->jenisUjianCbt?->kode === 'SIMULASI_CBT') {
            throw ValidationException::withMessages(['nilai' => 'Hasil Simulasi CBT hanya untuk latihan dan tidak masuk nilai akademik.']);
        }
        $penilaian = $this->penilaian($ujianCbt);

        if ($penilaian['bobot'] <= 0) {
            throw ValidationException::withMessages([
                'nilai' => $ujianCbt->asesmenKelas()
                    ? 'Nilai belum dapat dimasukkan karena asesmen belum memiliki soal berbobot.'
                    : 'Nilai belum dapat diterapkan karena paket CBT belum memiliki soal berbobot.',
            ]);
        }

        $this->koreksiOtomatis->koreksiUjian($ujianCbt);
        $pesertaUjian = $ujianCbt->pesertaUjianCbt()
            ->with([
                'kelasUjianCbt.komponenNilai',
                'anggotaKelas.siswa',
                'jawabanPesertaUjianCbt' => fn ($query) => $query->whereIn(
                    'soal_ujian_cbt_id',
                    $penilaian['ids'],
                ),
            ])
            ->lockForUpdate()->get();
        $ringkasan = [
            'diterapkan' => 0,
            'belum_selesai' => 0,
            'susulan_tertunda' => 0,
            'perlu_koreksi_otomatis' => 0,
            'perlu_koreksi_manual' => 0,
            'tujuan_tidak_valid' => 0,
        ];
        $cakupanNilaiBerubah = collect();

        DB::transaction(function () use (
            $ujianCbt,
            $penggunaId,
            $pesertaUjian,
            $penilaian,
            &$ringkasan,
            $cakupanNilaiBerubah,
        ) {
            foreach ($pesertaUjian as $peserta) {
                $komponenNilai = $peserta->kelasUjianCbt?->komponenNilai;
                $siswaId = $peserta->anggotaKelas?->siswa_id;

                if ($peserta->menungguPenyelesaianSusulan()) {
                    $ringkasan['susulan_tertunda']++;

                    continue;
                }

                if ($peserta->status !== 'selesai') {
                    $ringkasan['belum_selesai']++;

                    continue;
                }

                if (
                    ! $komponenNilai?->aktif
                    || ! in_array($komponenNilai->jenis_komponen, ['sumatif', 'sts', 'sas_saj'], true)
                    || ! $siswaId
                ) {
                    $ringkasan['tujuan_tidak_valid']++;

                    continue;
                }

                $hasil = $this->nilaiDariJawaban($peserta->jawabanPesertaUjianCbt, $penilaian);
                if ($hasil['alasan'] !== null) {
                    $ringkasan[$hasil['alasan']]++;

                    continue;
                }

                $nilaiSiswa = NilaiSiswa::query()->lockForUpdate()->firstOrNew([
                    'komponen_nilai_id' => $komponenNilai->id,
                    'siswa_id' => $siswaId,
                ]);
                if ($ujianCbt->asesmenKelas() && $nilaiSiswa->nilai !== null && $this->nilaiPengganti->nilaiPenggantiSudahTerisi($peserta)) {
                    $ringkasan['ujian_manual_dipertahankan'] = ($ringkasan['ujian_manual_dipertahankan'] ?? 0) + 1;

                    continue;
                }
                if ($nilaiSiswa->nilaiRemedial() !== null && (int) $peserta->nilai_siswa_id !== (int) $nilaiSiswa->id) {
                    $ringkasan['tujuan_tidak_valid']++;

                    continue;
                }
                if ($nilaiSiswa->nilai_remedial_asesmen_kelas !== null
                    && (int) RiwayatRemedialAsesmenKelas::where('nilai_siswa_id', $nilaiSiswa->id)
                        ->latest('id')->value('peserta_ujian_cbt_id') !== (int) $peserta->id) {
                    $ringkasan['tujuan_tidak_valid']++;

                    continue;
                }
                $nilaiSiswa->nilai = $hasil['nilai'];

                if (blank($nilaiSiswa->catatan) || str_starts_with((string) $nilaiSiswa->catatan, 'Diterapkan dari CBT ')) {
                    $nilaiSiswa->catatan = "Diterapkan dari CBT {$ujianCbt->kode}.";
                }

                $nilaiSiswa->save();
                $peserta->update([
                    'nilai_siswa_id' => $nilaiSiswa->id,
                    'nilai_diterapkan_pada' => now(),
                    'nilai_diterapkan_oleh_pengguna_id' => $penggunaId,
                ]);
                $cakupanNilaiBerubah->push([
                    'guru_mata_pelajaran_id' => (int) $komponenNilai->guru_mata_pelajaran_id,
                    'semester' => $komponenNilai->semester,
                ]);
                $ringkasan['diterapkan']++;
            }
        });

        $cakupanNilaiBerubah
            ->unique(fn (array $item) => $item['guru_mata_pelajaran_id'].'|'.$item['semester'])
            ->each(fn (array $item) => $this->publikasiNilai->tandaiDraf(
                $item['guru_mata_pelajaran_id'],
                $item['semester'],
            ));

        return [
            'ringkasan' => $ringkasan,
            'pesan' => $this->pesan($ujianCbt, $ringkasan),
        ];
    }

    private function pesan(UjianCbt $ujianCbt, array $ringkasan): string
    {
        $pesan = $ujianCbt->asesmenKelas()
            ? "{$ringkasan['diterapkan']} hasil asesmen berhasil dimasukkan ke nilai siswa."
            : "{$ringkasan['diterapkan']} nilai CBT berhasil diterapkan ke nilai siswa.";

        if ($ringkasan['belum_selesai']) {
            $pesan .= " {$ringkasan['belum_selesai']} peserta dilewati karena belum selesai.";
        }
        if ($ringkasan['susulan_tertunda']) {
            $pesan .= " {$ringkasan['susulan_tertunda']} peserta dilewati karena masih menunggu penyelesaian ujian susulan.";
        }
        if ($ringkasan['perlu_koreksi_otomatis']) {
            $pesan .= " {$ringkasan['perlu_koreksi_otomatis']} peserta dilewati karena masih perlu koreksi otomatis.";
        }
        if ($ringkasan['perlu_koreksi_manual']) {
            $pesan .= " {$ringkasan['perlu_koreksi_manual']} peserta dilewati karena masih perlu koreksi manual.";
        }
        if ($ringkasan['tujuan_tidak_valid']) {
            $pesan .= " {$ringkasan['tujuan_tidak_valid']} peserta dilewati karena komponen nilai tujuannya tidak valid.";
        }
        if ($ringkasan['ujian_manual_dipertahankan'] ?? 0) {
            $pesan .= " {$ringkasan['ujian_manual_dipertahankan']} nilai ujian manual dipertahankan.";
        }

        return $pesan;
    }

    public function nilaiJawabanTersimpan(UjianCbt $ujianCbt, Collection $pesertaIds): Collection
    {
        if ($pesertaIds->isEmpty()) {
            return collect();
        }

        $penilaian = $this->penilaian($ujianCbt);
        if ($penilaian['bobot'] <= 0) {
            return collect();
        }

        $jawaban = JawabanPesertaUjianCbt::query()->whereIntegerInRaw('peserta_ujian_cbt_id', $pesertaIds)
            ->whereIntegerInRaw('soal_ujian_cbt_id', $penilaian['ids'])
            ->get(['peserta_ujian_cbt_id', 'soal_ujian_cbt_id', 'skor', 'jawaban'])->groupBy('peserta_ujian_cbt_id');

        return $pesertaIds->mapWithKeys(fn ($id) => [$id => $this->nilaiDariJawaban($jawaban->get($id, collect()), $penilaian)['nilai']]);
    }

    private function penilaian(UjianCbt $ujianCbt): array
    {
        $soal = $ujianCbt->soalUjianCbt()
            ->with('soalCbt')
            ->get()
            ->sortBy(fn (SoalUjianCbt $item) => sprintf('%05d|%08d', $item->nomor_urut ?? 9999, $item->id))
            ->values()
            ->take($ujianCbt->jumlah_soal);
        [$otomatis, $manual] = $soal->partition(fn (SoalUjianCbt $item) => in_array(
            $item->soalCbt?->jenis_soal, KoreksiOtomatisCbtService::JENIS_OTOMATIS, true,
        ));

        return [
            'ids' => $soal->pluck('id')->all(),
            'otomatis' => $otomatis->pluck('id'),
            'manual' => $manual->pluck('id'),
            'bobot' => round($soal->sum(fn (SoalUjianCbt $item) => (float) $item->bobot), 2),
        ];
    }

    private function nilaiDariJawaban(Collection $jawaban, array $penilaian): array
    {
        $jawaban = $jawaban->keyBy('soal_ujian_cbt_id');
        if ($penilaian['otomatis']->contains(fn ($id) => $jawaban->get($id)?->skor === null)) {
            return ['alasan' => 'perlu_koreksi_otomatis', 'nilai' => null];
        }
        if ($penilaian['manual']->contains(fn ($id) => ($item = $jawaban->get($id))?->jawaban !== null && $item->skor === null)) {
            return ['alasan' => 'perlu_koreksi_manual', 'nilai' => null];
        }

        $skor = $jawaban->sum(fn (JawabanPesertaUjianCbt $item) => (float) ($item->skor ?? 0));

        return ['alasan' => null, 'nilai' => max(0, min(100, round($skor / $penilaian['bobot'] * 100, 2)))];
    }
}
