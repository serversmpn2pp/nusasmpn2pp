<?php

namespace App\Services\Monitoring;

use App\Models\JadwalUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Services\Cbt\RekapHasilUjianCbtService;
use App\Services\Cbt\StatistikNilaiCbtService;
use Illuminate\Support\Collection;

class StatistikUjianTvService
{
    private const MIN_NILAI_TV = 3;

    public function __construct(
        private readonly RekapHasilUjianCbtService $rekap,
        private readonly StatistikNilaiCbtService $statistik,
    ) {}

    public function bangun(KegiatanUjianCbt $kegiatan, ?string $ujianId): array
    {
        $now = now();
        $kelompok = JadwalUjianCbt::with(['mataPelajaran:id,nama', 'ujianCbt:id,nama,jumlah_soal,kkm,hasil_difinalisasi_pada'])
            ->where('kegiatan_ujian_cbt_id', $kegiatan->id)
            ->whereIn('status', ['siap', 'selesai'])
            ->whereDate('tanggal', '<=', $now->toDateString())
            ->whereHas('ujianCbt', fn ($query) => $query->whereIn('status', StatistikNilaiCbtService::STATUS_PAKET)
                ->where(fn ($alur) => $alur->whereNull('alur')->orWhere('alur', 'terpusat')))
            ->orderByDesc('tanggal')->orderByDesc('waktu_selesai')->orderByDesc('id')->get()
            ->filter(fn ($jadwal) => $this->statistik->jadwalBerakhir($jadwal, $now))
            ->groupBy(fn ($jadwal) => hash('sha256', implode('|', [
                $jadwal->tanggal->toDateString(), $jadwal->mata_pelajaran_id ?? 'paket-'.$jadwal->ujian_cbt_id, $jadwal->waktu_mulai,
            ])));

        $dipilih = $ujianId !== null ? $kelompok->get($ujianId) : $kelompok->first();
        abort_if($ujianId !== null && ! $dipilih, 422, 'Statistik ujian tidak tersedia pada kegiatan ini.');
        $id = $ujianId ?? $kelompok->keys()->first();
        $pilihan = $kelompok->map(fn ($jadwal, $kode) => [
            'id' => $kode,
            'label' => $jadwal->first()->tanggal->locale('id')->translatedFormat('j M')
                .' | '.$this->nama($jadwal->first()).' | '.substr($jadwal->first()->waktu_mulai, 0, 5),
        ])->values()->all();

        $snapshot = ['tingkat' => [], 'diperbarui_pada' => $now->toIso8601String()];
        if ($dipilih) {
            // Kunci stabil saat polling, tetapi berubah bila himpunan jadwal yang berhak tampil berubah.
            $cakupan = hash('sha256', $dipilih->pluck('id')->sort()->implode(','));
            $snapshot = CacheMonitoringTv::ingat('ujian:nilai:'.$kegiatan->id.':'.$id.':'.$cakupan, 5, fn () => [
                'tingkat' => $this->tingkat($dipilih), 'diperbarui_pada' => $now->toIso8601String(),
            ]);
        }

        return [
            ...$snapshot,
            'zona_waktu' => config('app.timezone'),
            'kegiatan' => $kegiatan->nama,
            'tanggal' => $now->locale('id')->translatedFormat('l, j F Y'),
            'pilihan_ujian' => $pilihan,
            'ujian' => $dipilih ? [
                'id' => $id,
                'nama' => $this->nama($dipilih->first()),
                'tanggal' => $dipilih->first()->tanggal->locale('id')->translatedFormat('l, j F Y'),
                'jam' => substr($dipilih->first()->waktu_mulai, 0, 5).' - '.substr($dipilih->max('waktu_selesai'), 0, 5),
            ] : null,
            'rentang' => collect(StatistikNilaiCbtService::RENTANG)->map(fn ($item, $kode) => ['id' => $kode, 'label' => $item['label']])->values()->all(),
            'minimal_nilai' => self::MIN_NILAI_TV,
        ];
    }

    private function tingkat(Collection $daftar): array
    {
        return $daftar->sortBy('tingkat')->unique('ujian_cbt_id')->map(function (JadwalUjianCbt $jadwal) {
            $ujian = $jadwal->ujianCbt;
            $rekap = $this->rekap->untukStatistik($ujian);
            $kelas = $rekap->groupBy(fn ($baris) => $baris['peserta']->kelasUjianCbt->kelas_id)
                ->map(fn ($baris, $kelasId) => [
                    'id' => $kelasId,
                    'nama' => $baris->first()['peserta']->kelasUjianCbt->kelas->nama,
                    'ringkasan' => $this->statistik->ringkas($baris, $ujian->kkm, self::MIN_NILAI_TV),
                ])->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

            return [
                'id' => $jadwal->id,
                'tingkat' => $jadwal->tingkat,
                'final' => $ujian->hasil_difinalisasi_pada !== null,
                'ringkasan' => $this->statistik->ringkas($rekap, $ujian->kkm, self::MIN_NILAI_TV),
                'kelas' => $kelas,
            ];
        })->values()->all();
    }

    private function nama(JadwalUjianCbt $jadwal): string
    {
        return $jadwal->mataPelajaran?->nama ?? $jadwal->ujianCbt->nama;
    }
}
