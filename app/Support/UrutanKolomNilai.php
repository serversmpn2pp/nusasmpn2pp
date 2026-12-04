<?php

namespace App\Support;

use App\Models\KomponenNilai;
use Illuminate\Support\Collection;

final class UrutanKolomNilai
{
    public const BISA_DIGESER = ['formatif' => 'Formatif', 'sumatif' => 'Sumatif Harian'];

    public const MAKS_KOMPONEN = 500;

    public static function tersimpan(Collection $komponen): bool
    {
        return $komponen->contains(fn (KomponenNilai $item) => isset(self::BISA_DIGESER[$item->jenis_komponen]) && $item->urutan_kolom !== null);
    }

    public static function susun(Collection $komponen, bool $terbaru = true): Collection
    {
        $jenis = array_flip(array_keys(FilterInputNilai::JENIS));

        return $komponen->sortBy(function (KomponenNilai $item) use ($jenis, $terbaru) {
            $urutan = isset(self::BISA_DIGESER[$item->jenis_komponen]) ? $item->urutan_kolom : null;

            return [
                $jenis[$item->jenis_komponen] ?? PHP_INT_MAX,
                $urutan === null,
                $urutan,
                $item->tanggal_penilaian === null,
                (int) $item->tanggal_penilaian?->format('Ymd') * ($terbaru ? -1 : 1),
                $item->nama,
                $item->id,
            ];
        })->values();
    }

    public static function sidik(Collection $komponen): string
    {
        return hash('sha256', json_encode($komponen->sortBy('id')->map(fn (KomponenNilai $item) => [
            $item->id, $item->jenis_komponen, $item->urutan_kolom, $item->tanggal_penilaian?->toDateString(), $item->nama,
        ])->values()->all(), JSON_THROW_ON_ERROR));
    }
}
