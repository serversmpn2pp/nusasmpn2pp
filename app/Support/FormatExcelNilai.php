<?php

namespace App\Support;

use App\Models\GuruMataPelajaran;
use App\Models\KomponenNilai;

final class FormatExcelNilai
{
    public const VERSI = 'NUSA-NILAI-1';

    public const LEMBAR_NILAI = 'Nilai';

    public const LEMBAR_METADATA = '_NUSA_Import';

    public const BARIS_HEADER = 5;

    public const HEADER_ID = 'ID Baris NUSA';

    public const PENANDA_KOMPONEN = 'ID Komponen NUSA';

    public static function cakupan(GuruMataPelajaran $penugasan, string $semester): array
    {
        return [
            'penugasan' => (int) $penugasan->id,
            'tahun' => (int) $penugasan->tahun_pelajaran_id,
            'kelas' => (int) $penugasan->kelas_id,
            'mapel' => (int) $penugasan->mata_pelajaran_id,
            'semester' => $semester,
            'predikat' => $penugasan->mataPelajaran->menggunakanPredikat(),
        ];
    }

    public static function komponen(KomponenNilai $komponen): array
    {
        return [
            'id' => (int) $komponen->id,
            'nama' => $komponen->nama,
            'jenis' => $komponen->jenis_komponen,
            'tanggal' => $komponen->tanggal_penilaian?->toDateString(),
        ];
    }
}
