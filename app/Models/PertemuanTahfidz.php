<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PertemuanTahfidz extends Model
{
    protected $table = 'pertemuan_tahfidz';

    protected $fillable = ['tanggal', 'selesai_pada', 'diselesaikan_oleh'];

    protected $casts = ['tanggal' => 'date', 'selesai_pada' => 'datetime'];

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KelompokTahfidz::class, 'kelompok_tahfidz_id');
    }

    public function setoran(): HasMany
    {
        return $this->hasMany(SetoranTahfidz::class);
    }
}
