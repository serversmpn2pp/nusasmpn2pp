<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KomponenNilai extends Model
{
    public const CBT_BELUM_TERTAUT = 'Komponen CBT belum tertaut ke paket ujian.';

    protected $table = 'komponen_nilai';

    protected $fillable = [
        'guru_mata_pelajaran_id',
        'semester',
        'jenis_komponen',
        'nama',
        'tanggal_penilaian',
        'urutan',
        'aktif',
        'keterangan',
    ];

    protected $casts = [
        'tanggal_penilaian' => 'date',
        'urutan' => 'integer',
        'urutan_kolom' => 'integer',
        'aktif' => 'boolean',
        'dikelola_cbt_terpusat' => 'boolean',
        'sts_manual_difinalisasi_pada' => 'datetime',
    ];

    public function scopeUrutTanggal(Builder $query, string $urutan = 'terbaru'): Builder
    {
        return $query->orderByRaw('komponen_nilai.tanggal_penilaian IS NULL')
            ->orderBy('komponen_nilai.tanggal_penilaian', $urutan === 'terlama' ? 'asc' : 'desc')
            ->orderBy('komponen_nilai.nama')
            ->orderBy('komponen_nilai.id');
    }

    public function batalkanFinalisasiStsManual(): void
    {
        if ($this->sts_manual_difinalisasi_pada !== null) {
            $this->forceFill([
                'sts_manual_difinalisasi_pada' => null,
                'sts_manual_difinalisasi_oleh_pengguna_id' => null,
                'sts_manual_sidik_final' => null,
            ])->save();
        }
    }

    public function guruMataPelajaran(): BelongsTo
    {
        return $this->belongsTo(GuruMataPelajaran::class);
    }

    public function nilaiSiswa(): HasMany
    {
        return $this->hasMany(NilaiSiswa::class);
    }

    public function nilaiRemedialAsesmenKelas(): HasMany
    {
        return $this->nilaiSiswa()->whereNotNull('nilai_remedial_asesmen_kelas');
    }

    public function kelasUjianCbt(): HasMany
    {
        return $this->hasMany(KelasUjianCbt::class);
    }

    public function labelJenis(): string
    {
        return match ($this->jenis_komponen) {
            'formatif' => 'Formatif',
            'sumatif' => 'Sumatif',
            'sts' => 'STS',
            'sas_saj' => $this->labelSasSaj(),
            default => '-',
        };
    }

    public function labelSasSaj(): string
    {
        $tingkat = $this->guruMataPelajaran?->kelas?->tingkat;

        return (int) $tingkat === 9 ? 'SAJ' : 'SAS';
    }
}
