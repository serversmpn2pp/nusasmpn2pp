<?php

namespace App\Services\Monitoring;

use App\Models\JadwalUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Models\Pengguna;
use App\Models\PesertaUjianCbt;
use App\Services\Cbt\CakupanHasilUjianCbtService;
use App\Services\Cbt\RekapHasilUjianCbtService;
use App\Services\Cbt\StatistikNilaiCbtService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class StatistikUjianTvService
{
    private const MIN_NILAI_TV = 3;

    public function __construct(
        private readonly RekapHasilUjianCbtService $rekap,
        private readonly StatistikNilaiCbtService $statistik,
        private readonly CakupanHasilUjianCbtService $cakupan,
    ) {}

    public function bangun(KegiatanUjianCbt $kegiatan, ?string $ujianId): array
    {
        $now = now();
        $kelompok = $this->jadwal($kegiatan, $now)
            ->with(['mataPelajaran:id,nama', 'ujianCbt:id,nama,jumlah_soal,kkm,hasil_difinalisasi_pada'])
            ->orderByDesc('tanggal')->orderByDesc('waktu_selesai')->orderByDesc('id')->get()
            ->filter(fn ($jadwal) => $this->statistik->jadwalBerakhir($jadwal, $now))
            ->groupBy(fn ($jadwal) => $this->kodeSlot($jadwal));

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

    public function peringkat(KegiatanUjianCbt $kegiatan, Pengguna $pengguna, string $slot, int $jadwalId, ?int $kelasId): array
    {
        $now = now();
        $jadwal = $this->jadwal($kegiatan, $now)->with(['ujianCbt', 'mataPelajaran:id,nama'])->findOrFail($jadwalId);
        abort_unless($this->statistik->jadwalBerakhir($jadwal, $now) && $slot === $this->kodeSlot($jadwal), 422,
            'Peringkat tidak tersedia untuk jadwal yang dipilih.');

        $ujian = $jadwal->ujianCbt;
        $izinKelas = $this->cakupan->kelasUntukPeringkatTv($pengguna, $ujian, $kegiatan);
        abort_if($izinKelas->isEmpty(), 403);
        $kelas = $kelasId !== null ? $izinKelas->first(fn ($baris) => (int) $baris->kelas_id === $kelasId) : null;
        if ($kelasId !== null) {
            abort_unless($kelas, 403);
        } else {
            // Never label a teacher's partial class scope as the whole grade.
            abort_if($ujian->kelasUjianCbt->filter(fn ($baris) => $baris->kelas)
                ->pluck('kelas_id')->diff($izinKelas->pluck('kelas_id'))->isNotEmpty(), 403);
        }

        $rekap = $this->rekap->untukStatistik($ujian, $kelasId);
        $ringkasan = $this->statistik->ringkas($rekap, $ujian->kkm, self::MIN_NILAI_TV);
        $siap = $ringkasan['nilai_siap'] >= self::MIN_NILAI_TV;
        $urutan = $siap ? $this->urutkanPeserta($this->statistik->nilaiSiap($rekap)) : collect();
        $teratas = $urutan->take(5);
        $terbawah = $urutan->skip($teratas->count())->take(-3);

        return [
            'ujian' => $this->nama($jadwal),
            'tingkat' => $jadwal->tingkat,
            'kelas' => $kelas?->kelas->nama,
            'final' => $ujian->hasil_difinalisasi_pada !== null,
            'nilai_siap' => $ringkasan['nilai_siap'],
            'menunggu_koreksi' => $ringkasan['menunggu_koreksi'],
            'menunggu_susulan' => $ringkasan['menunggu_susulan'],
            'minimal_nilai' => self::MIN_NILAI_TV,
            'dilewati' => $urutan->count() - $teratas->count() - $terbawah->count(),
            'teratas' => $teratas->values()->all(),
            'terbawah' => $terbawah->values()->all(),
        ];
    }

    private function urutkanPeserta(Collection $nilaiSiap): Collection
    {
        $nama = PesertaUjianCbt::whereKey($nilaiSiap->pluck('peserta.id')->all())
            ->with('anggotaKelas:id,siswa_id', 'anggotaKelas.siswa:id,nama_lengkap')->get(['id', 'anggota_kelas_id'])
            ->mapWithKeys(fn ($peserta) => [$peserta->id => $peserta->anggotaKelas?->siswa?->nama_lengkap ?? '-']);
        $frekuensi = $nilaiSiap->countBy(fn ($baris) => (string) $baris['nilai']);

        return $nilaiSiap->map(fn ($baris) => [
            'id' => $baris['peserta']->id,
            'nama' => $nama->get($baris['peserta']->id, '-'),
            'kelas' => $baris['peserta']->kelasUjianCbt->kelas->nama,
            'nilai' => $baris['nilai'],
        ])->sort(fn ($a, $b) => ($b['nilai'] <=> $a['nilai'])
            ?: strnatcasecmp($a['nama'], $b['nama']) ?: ($a['id'] <=> $b['id']))
            ->values()->map(fn ($baris, int $index) => [
                'urutan' => $index + 1,
                'nama' => $baris['nama'],
                'kelas' => $baris['kelas'],
                'nilai' => $baris['nilai'],
                'seri' => $frekuensi->get((string) $baris['nilai']) > 1,
            ]);
    }

    private function jadwal(KegiatanUjianCbt $kegiatan, CarbonInterface $now): Builder
    {
        return JadwalUjianCbt::where('kegiatan_ujian_cbt_id', $kegiatan->id)
            ->whereIn('status', ['siap', 'selesai'])
            ->whereDate('tanggal', '<=', $now->toDateString())
            ->whereHas('ujianCbt', fn ($query) => $query->whereIn('status', StatistikNilaiCbtService::STATUS_PAKET)
                ->where(fn ($alur) => $alur->whereNull('alur')->orWhere('alur', 'terpusat')));
    }

    private function kodeSlot(JadwalUjianCbt $jadwal): string
    {
        return hash('sha256', implode('|', [
            $jadwal->tanggal->toDateString(), $jadwal->mata_pelajaran_id ?? 'paket-'.$jadwal->ujian_cbt_id, $jadwal->waktu_mulai,
        ]));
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
