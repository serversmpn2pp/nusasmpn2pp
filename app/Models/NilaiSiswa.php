<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NilaiSiswa extends Model
{
    protected $table = 'nilai_siswa';

    protected $fillable = [
        'komponen_nilai_id',
        'siswa_id',
        'nilai',
        'predikat',
        'catatan',
    ];

    protected $casts = [
        'nilai' => 'decimal:2',
        'nilai_remedial_sts' => 'decimal:2',
        'nilai_remedial_asesmen_kelas' => 'decimal:2',
    ];

    public function nilaiRemedial(): ?string
    {
        return $this->nilai_remedial_asesmen_kelas ?? $this->nilai_remedial_sts;
    }

    public function nilaiAkademik(): ?string
    {
        $nilaiAwal = $this->nilai;
        $remedial = $this->nilaiRemedial();

        return $nilaiAwal !== null && $remedial !== null && (float) $remedial > (float) $nilaiAwal
            ? $remedial : $nilaiAwal;
    }

    public function komponenNilai(): BelongsTo
    {
        return $this->belongsTo(KomponenNilai::class);
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }
}
