<?php

namespace App\Services\Cbt;

use App\Models\GuruMataPelajaran;
use App\Models\JadwalUjianCbt;
use App\Models\JenisUjianCbt;
use App\Models\KomponenNilai;
use App\Models\UjianCbt;
use Illuminate\Database\Eloquent\Builder;

class SinkronkanKomponenUjianTerpusat
{
    public function sinkronkan(UjianCbt $paket, JadwalUjianCbt $jadwal, bool $paketSiap): void
    {
        $jadwal->loadMissing('kelas', 'kegiatanUjianCbt.jenisUjianCbt');
        $kegiatan = $jadwal->kegiatanUjianCbt;
        $jenis = $kegiatan->jenisUjianCbt;
        $tka = $jenis?->kode === JenisUjianCbt::KODE_TKA || $paket->merupakanTka();
        $buatKomponen = $paketSiap && ! $tka && $jenis?->dapat_diterapkan_ke_nilai;
        $jenisKomponen = match ($jenis?->kode) {
            'STS' => 'sts',
            'SAS', 'SAJ' => 'sas_saj',
            default => 'sumatif',
        };

        $paket->kelasUjianCbt()->whereNotIn('kelas_id', $jadwal->kelas->modelKeys())
            ->when($tka, fn ($query) => $query->whereNull('komponen_nilai_id'))->delete();
        foreach ($jadwal->kelas->sortBy('id') as $kelas) {
            $komponenId = null;
            if ($buatKomponen) {
                $guru = GuruMataPelajaran::query()->where('tahun_pelajaran_id', $kegiatan->tahun_pelajaran_id)
                    ->where('mata_pelajaran_id', $jadwal->mata_pelajaran_id)->where('kelas_id', $kelas->id)
                    ->where('aktif', true)->orderBy('id')->lockForUpdate()->first();
                if ($guru) {
                    $cakupan = KomponenNilai::query()->where('guru_mata_pelajaran_id', $guru->id)->where('semester', $kegiatan->semester);
                    $komponen = (clone $cakupan)->where('jenis_komponen', $jenisKomponen)
                        ->when($jenisKomponen === 'sumatif', fn (Builder $query) => $query->where('nama', $kegiatan->nama))
                        ->orderByDesc('aktif')->orderBy('id')->lockForUpdate()->first();
                    if (! $komponen) {
                        $komponen = new KomponenNilai([
                            'guru_mata_pelajaran_id' => $guru->id, 'semester' => $kegiatan->semester,
                            'jenis_komponen' => $jenisKomponen, 'nama' => $kegiatan->nama,
                            'tanggal_penilaian' => $jadwal->tanggal, 'urutan' => (int) $cakupan->max('urutan') + 1,
                            'aktif' => true, 'keterangan' => 'Dibuat otomatis dari Ujian Terpusat CBT.',
                        ]);
                    } elseif (! $komponen->aktif) {
                        $komponen->fill([
                            'aktif' => true, 'tanggal_penilaian' => $jadwal->tanggal,
                            'keterangan' => 'Diaktifkan kembali dari Ujian Terpusat CBT.',
                        ]);
                    }

                    $komponen->forceFill(['dikelola_cbt_terpusat' => true])->save();
                    $komponenId = $komponen->id;
                }
            }

            // TKA baru hanya membutuhkan kelas peserta; tautan nilai TKA lama tetap untuk audit.
            $paket->kelasUjianCbt()->updateOrCreate(['kelas_id' => $kelas->id], $paketSiap && ! $tka ? ['komponen_nilai_id' => $komponenId] : []);
        }
    }
}
