<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatKoreksiSetoranTahfidz extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'riwayat_koreksi_setoran_tahfidz';

    protected $fillable = ['dikoreksi_oleh', 'nilai_sebelum', 'nilai_sesudah', 'alasan'];

    protected $casts = ['nilai_sebelum' => 'decimal:2', 'nilai_sesudah' => 'decimal:2'];

    public function pengoreksi(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dikoreksi_oleh');
    }
}
