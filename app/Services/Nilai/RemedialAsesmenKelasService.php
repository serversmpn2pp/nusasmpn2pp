<?php

namespace App\Services\Nilai;

use App\Models\AnggotaKelas;
use App\Models\KomponenNilai;
use App\Models\NilaiSiswa;
use App\Models\Pengguna;
use App\Models\PesertaUjianCbt;
use App\Models\RiwayatRemedialAsesmenKelas;
use App\Services\Cbt\TerapkanNilaiCbtService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemedialAsesmenKelasService
{
    public function __construct(
        private readonly InputNilaiService $inputNilai,
        private readonly NilaiPenggantiCbtService $kebijakanCbt,
        private readonly TerapkanNilaiCbtService $nilaiCbt,
        private readonly PublikasiNilaiService $publikasi,
    ) {}

    public function daftar(KomponenNilai $komponen, array $konteks): Collection
    {
        if (! isset($konteks['tautan'])) {
            return collect();
        }
        $anggota = $this->anggotaAktif($komponen)->with('siswa')->orderByRaw('nomor_absen IS NULL')
            ->orderBy('nomor_absen')->orderBy('id')->get()->unique('siswa_id');

        return $this->susunBaris($komponen, $konteks, $anggota);
    }

    public function simpanKolektif(Pengguna $pengguna, int $komponenId, array $siswa, string $tanggal, string $alasan): array
    {
        if ($siswa === []) {
            throw ValidationException::withMessages(['remedial' => 'Isi nilai remedial minimal untuk satu siswa.']);
        }

        return $this->simpanPerubahan($pengguna, $komponenId, $siswa, $tanggal, $alasan);
    }

    public function batalkan(Pengguna $pengguna, int $komponenId, int $anggotaId, string $sidik, string $alasan): array
    {
        return $this->simpanPerubahan($pengguna, $komponenId, [$anggotaId => ['sidik' => $sidik, 'nilai_remedial' => null]], null, $alasan);
    }

    private function susunBaris(KomponenNilai $komponen, array $konteks, Collection $anggota, bool $kunci = false): Collection
    {
        $tautan = $konteks['tautan'];
        $ujian = $tautan->ujianCbt;
        $peserta = $tautan->pesertaUjianCbt()->where('ujian_cbt_id', $ujian->id)
            ->whereIntegerInRaw('anggota_kelas_id', $anggota->pluck('id'))
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())->get()->keyBy('anggota_kelas_id');
        $nilai = $komponen->nilaiSiswa()->whereIntegerInRaw('siswa_id', $anggota->pluck('siswa_id'))
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())->get()->keyBy('siswa_id');
        $rujukan = PesertaUjianCbt::query()->whereIntegerInRaw('nilai_siswa_id', $nilai->pluck('id'))
            ->select('nilai_siswa_id')->selectRaw('count(*) as jumlah')->groupBy('nilai_siswa_id')->pluck('jumlah', 'nilai_siswa_id');
        $idRiwayatTerakhir = RiwayatRemedialAsesmenKelas::query()->where('komponen_nilai_id', $komponen->id)
            ->whereIntegerInRaw('siswa_id', $anggota->pluck('siswa_id'))->selectRaw('max(id)')->groupBy('siswa_id');
        $riwayat = RiwayatRemedialAsesmenKelas::query()->whereIn('id', $idRiwayatTerakhir)
            ->get(['id', 'siswa_id', 'nilai_siswa_id', 'peserta_ujian_cbt_id'])->keyBy('siswa_id');
        $aplikasiCbt = $peserta->filter(fn (PesertaUjianCbt $p) => $p->nilai_diterapkan_pada && $p->nilai_siswa_id);
        $hasilUjian = $this->nilaiCbt->nilaiJawabanTersimpan($ujian, $aplikasiCbt->pluck('id'));

        return $anggota->map(function (AnggotaKelas $item) use ($konteks, $tautan, $ujian, $peserta, $nilai, $rujukan, $riwayat, $hasilUjian) {
            $p = $peserta->get($item->id);
            $hasil = $nilai->get($item->siswa_id);
            $angka = $hasil?->nilai;
            $asli = $hasilUjian->get($p?->id);
            $terakhir = $riwayat->get($item->siswa_id);
            $cbt = $angka !== null && $p?->nilai_diterapkan_pada && (int) $p->nilai_siswa_id === (int) $hasil->id
                && (int) $rujukan->get($hasil->id) === 1;
            $cocok = $cbt && $asli !== null && (float) $asli === (float) $angka;

            $alasan = $konteks['alasan'] ?? match (true) {
                $p?->menungguPenyelesaianSusulan() => 'Siswa masih menunggu penyelesaian susulan CBT.',
                $angka === null => 'Nilai CBT belum masuk ke komponen.',
                ! $cbt || $p->status !== 'selesai' => 'Nilai ini belum terverifikasi sebagai hasil CBT asesmen ini.',
                ! $cocok => 'Nilai awal berbeda dari hasil CBT. Periksa dan masukkan kembali hasil asesmen.',
                $hasil->nilai_remedial_asesmen_kelas !== null && ((int) $terakhir?->peserta_ujian_cbt_id !== (int) $p->id
                    || (int) $terakhir?->nilai_siswa_id !== (int) $hasil->id) => 'Acuan remedial tidak cocok dengan hasil CBT.',
                default => null,
            };
            $boleh = $alasan === null;
            $tanggalAwal = $boleh ? max($ujian->tanggal_selesai->toDateString(), $p->waktu_selesai?->toDateString() ?? '') : null;
            $sidik = $boleh ? hash('sha256', json_encode([
                $tautan->id, $ujian->id, $p->id, $p->nilai_diterapkan_pada->toISOString(), $tanggalAwal,
                $hasil->id, $angka, $hasil->nilai_remedial_asesmen_kelas, $terakhir?->id,
            ], JSON_THROW_ON_ERROR)) : null;

            return [
                'anggota' => $item, 'peserta' => $p, 'nilai' => $hasil, 'sumber' => $cocok ? 'cbt' : null,
                'alasan' => $alasan, 'boleh' => $boleh, 'tanggal_awal' => $tanggalAwal, 'sidik' => $sidik,
                'ada_riwayat' => $terakhir !== null,
            ];
        });
    }

    private function simpanPerubahan(Pengguna $pengguna, int $komponenId, array $siswa, ?string $tanggal, string $alasan): array
    {
        return DB::transaction(function () use ($pengguna, $komponenId, $siswa, $tanggal, $alasan) {
            $komponen = $this->inputNilai->queryKomponenDalamCakupan($pengguna)->where('aktif', true)
                ->whereHas('guruMataPelajaran', fn ($query) => $query->where('aktif', true))
                ->lockForUpdate()->findOrFail($komponenId);
            $konteks = $this->kebijakanCbt->acuanAsesmenKelas($komponen, kunci: true);
            abort_unless($konteks !== null, 404);
            if ($konteks['alasan'] !== null) {
                throw ValidationException::withMessages(['remedial' => $konteks['alasan']]);
            }

            $anggota = $this->anggotaAktif($komponen)->whereKey(array_keys($siswa))->orderBy('id')->lockForUpdate()->get();
            abort_unless($anggota->unique('siswa_id')->count() === count($siswa), 404);
            $baris = $this->susunBaris($komponen, $konteks, $anggota, kunci: true)->keyBy('anggota.id');
            $kesalahan = [];
            foreach ($siswa as $id => $data) {
                $row = $baris->get($id);
                $kolom = $tanggal === null ? 'remedial' : "siswa.{$id}.nilai_remedial";
                if (! $row['boleh']) {
                    $kesalahan[$kolom] = $row['alasan'];
                } elseif (! hash_equals($row['sidik'], $data['sidik'])) {
                    $kesalahan[$kolom] = 'Nilai CBT atau remedial sudah berubah. Muat ulang halaman.';
                } elseif ($tanggal === null && $row['nilai']->nilai_remedial_asesmen_kelas === null) {
                    $kesalahan[$kolom] = 'Belum ada remedial aktif yang dapat dibatalkan.';
                } elseif ($tanggal !== null && $tanggal < $row['tanggal_awal']) {
                    $kesalahan[$kolom] = 'Tanggal remedial tidak boleh sebelum CBT siswa selesai.';
                }
            }
            if ($kesalahan !== []) {
                throw ValidationException::withMessages($kesalahan);
            }

            $berubah = 0;
            foreach ($siswa as $id => $data) {
                $row = $baris->get($id);
                $nilai = $row['nilai'];
                $awal = $nilai->nilaiAkademik();
                $remedialLama = $nilai->nilai_remedial_asesmen_kelas;
                // The audit entry tracks the revision without modifying the CBT result or its timestamp.
                NilaiSiswa::withoutTimestamps(fn () => $nilai->forceFill(['nilai_remedial_asesmen_kelas' => $data['nilai_remedial']])->save());
                $dipakai = $nilai->nilaiAkademik();
                RiwayatRemedialAsesmenKelas::create([
                    'nilai_siswa_id' => $nilai->id, 'komponen_nilai_id' => $komponen->id, 'siswa_id' => $nilai->siswa_id,
                    'peserta_ujian_cbt_id' => $row['peserta']->id, 'dicatat_oleh_pengguna_id' => $pengguna->id,
                    'nilai_cbt' => $nilai->nilai, 'nilai_remedial_sebelum' => $remedialLama,
                    'nilai_remedial' => $nilai->nilai_remedial_asesmen_kelas, 'nilai_dipakai' => $dipakai,
                    'tanggal_remedial' => $tanggal, 'alasan' => $alasan,
                ]);
                $berubah += (int) ($dipakai !== $awal);
            }

            return [
                'jumlah' => count($siswa), 'jumlah_berubah' => $berubah,
                'kembali_draf' => $berubah > 0 && $this->publikasi->tandaiDraf($komponen->guru_mata_pelajaran_id, $komponen->semester),
            ];
        }, 3);
    }

    private function anggotaAktif(KomponenNilai $komponen): Builder
    {
        $guru = $komponen->guruMataPelajaran;

        return AnggotaKelas::query()->where('kelas_id', $guru->kelas_id)->where('tahun_pelajaran_id', $guru->tahun_pelajaran_id)
            ->where('status_keanggotaan', 'aktif');
    }
}
