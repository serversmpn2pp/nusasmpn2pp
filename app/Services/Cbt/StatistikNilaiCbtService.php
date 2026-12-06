<?php

namespace App\Services\Cbt;

use App\Models\JadwalUjianCbt;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class StatistikNilaiCbtService
{
    public const STATUS_PAKET = ['terjadwal', 'berlangsung', 'selesai'];

    public const RENTANG = [
        'bawah60' => ['label' => "0\u{2013}<60", 'batas' => 60],
        'bawah75' => ['label' => "60\u{2013}<75", 'batas' => 75],
        'bawah85' => ['label' => "75\u{2013}<85", 'batas' => 85],
        'bawah95' => ['label' => "85\u{2013}<95", 'batas' => 95],
        'hingga100' => ['label' => "95\u{2013}100", 'batas' => 101],
    ];

    public function jadwalBerakhir(JadwalUjianCbt $jadwal, CarbonInterface $now): bool
    {
        return in_array($jadwal->status, ['siap', 'selesai'], true)
            && $jadwal->tanggal
            && filled($jadwal->waktu_selesai)
            && Carbon::parse($jadwal->tanggal->toDateString().' '.$jadwal->waktu_selesai, $now->getTimezone())->lte($now);
    }

    public function nilaiSiap(Collection $rekap): Collection
    {
        return $rekap->filter(fn ($baris) => in_array($baris['kode_status_hasil'], ['tuntas', 'belum_tuntas'], true)
            && is_numeric($baris['nilai']) && $baris['nilai'] >= 0 && $baris['nilai'] <= 100)->values();
    }

    public function rentangNilai(float $nilai): string
    {
        foreach (self::RENTANG as $kode => $rentang) {
            if ($nilai < $rentang['batas']) {
                return $kode;
            }
        }

        return 'hingga100';
    }

    public function ringkas(Collection $rekap, ?int $kkm, int $minimalNilai = 1): array
    {
        $rekap = $rekap->reject(fn ($baris) => $baris['peserta']->status === 'nonaktif');
        $nilai = $this->nilaiSiap($rekap)->pluck('nilai');
        $jumlah = $nilai->count();
        $koreksi = $rekap->whereIn('kode_status_hasil', ['perlu_koreksi_manual', 'perlu_koreksi_otomatis'])->count();
        $susulan = $rekap->filter(fn ($baris) => $baris['peserta']->menungguPenyelesaianSusulan())->count();
        $tampil = $jumlah >= $minimalNilai;
        $sebaran = array_fill_keys(array_keys(self::RENTANG), 0);
        if ($tampil) {
            foreach ($nilai as $angka) {
                $sebaran[$this->rentangNilai((float) $angka)]++;
            }
        }

        return [
            'peserta' => $rekap->count(),
            'nilai_siap' => $jumlah,
            'menunggu_koreksi' => $koreksi,
            'menunggu_susulan' => $susulan,
            'belum_ada_nilai' => $rekap->count() - $jumlah - $koreksi - $susulan,
            'tertinggi' => $tampil ? $nilai->max() : null,
            'rata_rata' => $tampil ? round($nilai->avg(), 2) : null,
            'terendah' => $tampil ? $nilai->min() : null,
            'kkm' => $kkm,
            'tuntas' => $tampil && $kkm !== null ? $nilai->filter(fn ($angka) => $angka >= $kkm)->count() : null,
            'sebaran' => $tampil ? $sebaran : null,
        ];
    }
}
