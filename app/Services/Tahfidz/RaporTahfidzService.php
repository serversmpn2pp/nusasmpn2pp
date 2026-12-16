<?php

namespace App\Services\Tahfidz;

use App\Models\AnggotaTahfidz;
use App\Models\Kelas;
use App\Models\KelompokTahfidz;
use App\Models\SurahTahfidz;
use App\Models\TargetRaporTahfidz;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class RaporTahfidzService
{
    public function __construct(private readonly CapaianTahfidzService $capaian) {}

    public function daftar(KelompokTahfidz $kelompok): Collection
    {
        return $this->persiapan($kelompok->tahun_pelajaran_id, $kelompok->anggotaAktif()->get())
            ->sortBy(fn ($item) => $item['anggota']->siswa->nama_lengkap, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function siswa(KelompokTahfidz $kelompok, AnggotaTahfidz $anggota): array
    {
        $item = $this->persiapan($kelompok->tahun_pelajaran_id, new EloquentCollection([$anggota]))->first();
        if (! $item['target']) {
            return ['pesan' => $item['pesan']];
        }
        $capaian = $this->capaian->rapor($anggota->siswa_id, $item['target']);

        return [...$capaian, 'dokumen' => $this->dokumen($kelompok, $anggota, $item['kelas'], $item['target'], $capaian)];
    }

    public function dokumenKelompok(KelompokTahfidz $kelompok, Collection $daftar): Collection
    {
        $capaian = [];
        // Setoran dibaca bersama untuk siswa yang memakai target dan tanggal rapor yang sama.
        foreach ($daftar->groupBy('target.id') as $baris) {
            $capaian += $this->capaian->raporBanyak($baris->pluck('anggota.siswa_id')->all(), $baris->first()['target']);
        }

        return $daftar->map(fn ($item) => $this->dokumen(
            $kelompok, $item['anggota'], $item['kelas'], $item['target'], $capaian[$item['anggota']->siswa_id],
        ));
    }

    public function leger(KelompokTahfidz $kelompok): array
    {
        return $this->dataLeger($kelompok->tahun_pelajaran_id, $this->daftar($kelompok));
    }

    public function legerTingkat(int $tahunId, int $tingkat): array
    {
        // A closed group can retain its roster after the student joins an active group.
        $anggota = AnggotaTahfidz::query()
            ->join('kelompok_tahfidz as kelompok', 'kelompok.id', '=', 'anggota_tahfidz.kelompok_tahfidz_id')
            ->where('kelompok.tahun_pelajaran_id', $tahunId)->where('anggota_tahfidz.aktif', true)
            ->with('kelompok:id,nama,aktif')->orderByDesc('kelompok.aktif')->orderByDesc('anggota_tahfidz.id')
            ->get(['anggota_tahfidz.*'])->unique('siswa_id')->values();
        $daftar = $this->persiapan($tahunId, $anggota)->filter(fn ($item) => (int) $item['kelas']?->tingkat === $tingkat);
        $leger = $this->dataLeger($tahunId, $daftar);

        $nilaiSebelum = null;
        $peringkat = null;
        $leger['baris'] = $leger['baris']
            ->sort(fn ($a, $b) => (($b['nilai_akhir'] ?? -1) <=> ($a['nilai_akhir'] ?? -1))
                ?: strnatcasecmp($a['anggota']->siswa->nama_lengkap, $b['anggota']->siswa->nama_lengkap)
                ?: $a['anggota']->siswa_id <=> $b['anggota']->siswa_id)
            ->values()->map(function (array $item, int $indeks) use (&$nilaiSebelum, &$peringkat) {
                $nilai = $item['nilai_akhir'];
                if ($nilai === null) {
                    return $item + ['peringkat' => null];
                }
                if ($nilai !== $nilaiSebelum) {
                    $peringkat = $indeks + 1;
                    $nilaiSebelum = $nilai;
                }

                return $item + ['peringkat' => $peringkat];
            });

        return $leger;
    }

    private function dataLeger(int $tahunId, Collection $daftar): array
    {
        $surah = SurahTahfidz::orderBy('nomor')->get()->keyBy('nomor');
        $hasil = [];

        foreach ($daftar->groupBy('target.id') as $baris) {
            $target = $baris->first()['target'];
            $terbaik = $this->capaian->setoranTerbaikTahun(
                $tahunId, $baris->pluck('anggota.siswa_id')->all(), $target?->tanggal_rapor,
            );
            foreach ($baris as $item) {
                $siswaId = $item['anggota']->siswa_id;
                $setoran = $terbaik->get($siswaId, collect());
                $rapor = $target ? $this->capaian->hitungRapor($setoran, $surah, $target) : null;
                $hasil[$siswaId] = [
                    'setoran_terbaik' => $setoran,
                    'surah_rapor' => ($rapor['baris'] ?? collect())->pluck('surah.nomor')->filter()->flip(),
                    'nilai_akhir' => $rapor['rata'] ?? null,
                    'predikat' => $rapor['predikat'] ?? null,
                    'label_hasil' => $rapor['predikat'] ?? match (true) {
                        $item['kelas'] === null => 'Kelas belum tercatat',
                        $target === null => 'Target belum diatur',
                        default => 'Belum dinilai',
                    },
                ];
            }
        }

        return ['surah' => $surah->values(), 'baris' => $daftar->map(fn ($item) => $item + $hasil[$item['anggota']->siswa_id])];
    }

    private function persiapan(int $tahunId, EloquentCollection $anggota): Collection
    {
        $anggota->loadMissing(['siswa.anggotaKelas' => fn ($q) => $q->where('tahun_pelajaran_id', $tahunId)
            ->whereHas('kelas', fn ($q) => $q->where('tahun_pelajaran_id', $tahunId))->with('kelas')
            ->orderByRaw('CASE WHEN status_keanggotaan = ? THEN 0 ELSE 1 END', ['aktif'])->orderByDesc('id')]);
        $target = TargetRaporTahfidz::where('tahun_pelajaran_id', $tahunId)->get()->keyBy('tingkat');

        return $anggota->map(function (AnggotaTahfidz $item) use ($target) {
            $kelas = $item->siswa->anggotaKelas->first()?->kelas;
            $pengaturan = $kelas ? $target->get($kelas->tingkat) : null;

            return ['anggota' => $item, 'kelas' => $kelas, 'target' => $pengaturan, 'pesan' => $pengaturan ? null
                : ($kelas ? 'Koordinator belum mengatur target rapor untuk tingkat '.$kelas->tingkat.'.'
                    : 'Kelas siswa belum tercatat pada tahun pelajaran ini.')];
        });
    }

    private function dokumen(KelompokTahfidz $kelompok, AnggotaTahfidz $anggota, Kelas $kelas, TargetRaporTahfidz $target, array $capaian): array
    {
        return ['nama' => $anggota->siswa->nama_lengkap, 'kelas' => $kelas->nama,
            'kelompok' => $kelompok->nama, 'nis' => $anggota->siswa->nis, 'nisn' => $anggota->siswa->nisn,
            'tahun' => $kelompok->tahunPelajaran->nama, 'pembimbing' => $kelompok->pembimbing->nama_lengkap,
            'tanggal' => $target->tanggal_rapor->toDateString(), 'target' => $target->target, 'mode' => $target->mode,
            'dasar_nilai' => 'tertinggi',
            'baris' => $capaian['baris']->map(fn ($item) => ['surah' => $item['surah']?->nama,
                'nilai' => $item['setoran']?->labelNilai()])->values()->all(),
            'sudah' => $capaian['sudah'], 'jumlah' => number_format($capaian['jumlah'], 2, ',', ''),
            'rata' => $capaian['rata'] === null ? null : number_format($capaian['rata'], 2, ',', ''), 'predikat' => $capaian['predikat'],
        ];
    }
}
