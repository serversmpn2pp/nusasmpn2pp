<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerpindahanTahfidz extends Model
{
    protected $table = 'perpindahan_tahfidz';

    protected $fillable = [
        'tahun_pelajaran_id', 'kelompok_asal_id', 'kelompok_tujuan_id', 'siswa_id',
        'siswa_penukar_id', 'oleh_pengguna_id', 'nama_petugas', 'alasan',
    ];

    public function kelompokAsal(): BelongsTo
    {
        return $this->belongsTo(KelompokTahfidz::class, 'kelompok_asal_id');
    }

    public function kelompokTujuan(): BelongsTo
    {
        return $this->belongsTo(KelompokTahfidz::class, 'kelompok_tujuan_id');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function siswaPenukar(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_penukar_id');
    }
}
