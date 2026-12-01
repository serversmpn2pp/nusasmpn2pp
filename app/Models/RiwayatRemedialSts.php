<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatRemedialSts extends Model
{
    public const LABEL_SUMBER = ['cbt' => 'CBT', 'pengganti_manual' => 'Nilai pengganti manual'];

    protected $table = 'riwayat_remedial_sts';

    protected $fillable = [
        'nilai_siswa_id', 'komponen_nilai_id', 'siswa_id', 'peserta_ujian_cbt_id', 'dicatat_oleh_pengguna_id',
        'nilai_awal', 'sumber_nilai_awal', 'nilai_remedial_sebelum', 'nilai_remedial', 'nilai_dipakai', 'tanggal_remedial', 'alasan',
    ];

    protected $casts = [
        'nilai_awal' => 'decimal:2',
        'nilai_remedial_sebelum' => 'decimal:2',
        'nilai_remedial' => 'decimal:2',
        'nilai_dipakai' => 'decimal:2',
        'tanggal_remedial' => 'date',
    ];

    public function dicatatOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dicatat_oleh_pengguna_id');
    }
}
