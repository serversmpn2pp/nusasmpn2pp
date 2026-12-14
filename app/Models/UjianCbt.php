<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UjianCbt extends Model
{
    protected $table = 'ujian_cbt';

    public const HASIL_TKA_MANDIRI = 'Hasil TKA berdiri sendiri dan tidak diterapkan ke komponen nilai atau rapor.';

    public const DAFTAR_STATUS = [
        'draft' => 'Draft',
        'terjadwal' => 'Terjadwal',
        'berlangsung' => 'Berlangsung',
        'selesai' => 'Selesai',
        'nonaktif' => 'Nonaktif',
    ];

    public const DAFTAR_TINDAKAN_PINDAH_APLIKASI = [
        'catat' => 'Catat dan peringatkan',
        'tahan' => 'Tahan setelah melewati batas',
    ];

    public const KEAMANAN_ASESMEN_DEFAULT = [
        'deteksi_pindah_tab' => true,
        'batas_pindah_aplikasi' => 3,
        'tindakan_pindah_aplikasi' => 'catat',
    ];

    protected $fillable = [
        'alur',
        'jenis_ujian_cbt_id',
        'tahun_pelajaran_id',
        'mata_pelajaran_id',
        'kode',
        'nama',
        'semester',
        'tingkat',
        'tanggal_mulai',
        'tanggal_selesai',
        'durasi_menit',
        'jumlah_soal',
        'kkm',
        'token',
        'acak_soal',
        'acak_jawaban',
        'batasi_satu_perangkat',
        'deteksi_pindah_tab',
        'wajib_fullscreen',
        'blokir_tangkapan_layar',
        'toleransi_pindah_aplikasi_detik',
        'batas_pindah_aplikasi',
        'tindakan_pindah_aplikasi',
        'tampilkan_hasil',
        'hasil_difinalisasi_pada',
        'hasil_difinalisasi_oleh_pengguna_id',
        'hasil_dipublikasikan_pada',
        'hasil_dipublikasikan_oleh_pengguna_id',
        'status',
        'petunjuk',
        'keterangan',
        'dibuat_oleh_pengguna_id',
    ];

    protected $casts = [
        'tingkat' => 'integer',
        'tanggal_mulai' => 'datetime',
        'tanggal_selesai' => 'datetime',
        'durasi_menit' => 'integer',
        'jumlah_soal' => 'integer',
        'kkm' => 'integer',
        'acak_soal' => 'boolean',
        'acak_jawaban' => 'boolean',
        'batasi_satu_perangkat' => 'boolean',
        'deteksi_pindah_tab' => 'boolean',
        'wajib_fullscreen' => 'boolean',
        'blokir_tangkapan_layar' => 'boolean',
        'toleransi_pindah_aplikasi_detik' => 'integer',
        'batas_pindah_aplikasi' => 'integer',
        'tampilkan_hasil' => 'boolean',
        'hasil_difinalisasi_pada' => 'datetime',
        'hasil_dipublikasikan_pada' => 'datetime',
    ];

    public function jenisUjianCbt(): BelongsTo
    {
        return $this->belongsTo(JenisUjianCbt::class);
    }

    public function tahunPelajaran(): BelongsTo
    {
        return $this->belongsTo(TahunPelajaran::class);
    }

    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class);
    }

    public function kelasUjianCbt(): HasMany
    {
        return $this->hasMany(KelasUjianCbt::class);
    }

    public function soalUjianCbt(): HasMany
    {
        return $this->hasMany(SoalUjianCbt::class);
    }

    public function sesiUjianCbt(): HasMany
    {
        return $this->hasMany(SesiUjianCbt::class);
    }

    public function ruangUjianCbt(): HasMany
    {
        return $this->hasMany(RuangUjianCbt::class);
    }

    public function pesertaUjianCbt(): HasMany
    {
        return $this->hasMany(PesertaUjianCbt::class);
    }

    public function jadwalUjianCbt(): HasMany
    {
        return $this->hasMany(JadwalUjianCbt::class);
    }

    public function scopeTka(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereRelation('jenisUjianCbt', 'kode', JenisUjianCbt::KODE_TKA)
            ->orWhereRelation('jadwalUjianCbt.kegiatanUjianCbt.jenisUjianCbt', 'kode', JenisUjianCbt::KODE_TKA));
    }

    public function merupakanTka(): bool
    {
        return static::query()->whereKey($this->getKey())->tka()->exists();
    }

    public function scopeDenganRingkasanHapusJadwal(Builder $query): Builder
    {
        return $query->withCount(['soalUjianCbt', 'jadwalUjianCbt'])->withExists([
            // Pembagian otomatis menyiapkan peserta dan ruang sebelum ujian dipakai.
            'pesertaUjianCbt as ada_riwayat_peserta' => fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNotIn('status', ['aktif', 'nonaktif'])
                ->orWhere('status_kehadiran_ujian', '!=', 'belum_absen')
                ->orWhereNotNull(['waktu_mulai', 'waktu_selesai', 'absen_ujian_pada', 'status_susulan', 'nilai_siswa_id', 'nilai_diterapkan_pada'])
                ->orWhereHas('jawabanPesertaUjianCbt')
                ->orWhereHas('aktivitasKeamananUjianCbt')
                ->orWhereHas('riwayatWaktuTambahanUjianCbt')
                ->orWhereHas('riwayatPembukaanSusulanCbt')),
            'ruangUjianCbt as ada_riwayat_ruang' => fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('status', ['berlangsung', 'selesai'])
                ->orWhereNotNull(['waktu_mulai_aktual', 'waktu_selesai_aktual', 'dikunci_pada', 'berita_acara', 'hambatan', 'tindak_lanjut'])
                ->orWhereNotNull(['bukti_daftar_hadir_lokasi_file', 'bukti_berita_acara_lokasi_file', 'bukti_diajukan_pada', 'bukti_diperiksa_pada'])
                ->orWhereHas('buktiRuangUjianCbt')),
            'sesiUjianCbt as ada_sesi_selesai' => fn (Builder $query) => $query->where('status', 'selesai'),
        ]);
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh_pengguna_id');
    }

    public function hasilDifinalisasiOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'hasil_difinalisasi_oleh_pengguna_id');
    }

    public function hasilDipublikasikanOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'hasil_dipublikasikan_oleh_pengguna_id');
    }

    public function labelStatus(): string
    {
        return self::DAFTAR_STATUS[$this->status] ?? str($this->status)->headline()->toString();
    }

    public function asesmenKelas(): bool
    {
        return $this->alur === 'kelas';
    }

    public function ujianTerpusat(): bool
    {
        return ! $this->asesmenKelas();
    }

    public function dapatDikelolaOleh(?Pengguna $pengguna): bool
    {
        if (! $pengguna) {
            return false;
        }

        if ($pengguna->memilikiIzin('cbt.kelola')) {
            return true;
        }

        if ($this->asesmenKelas()) {
            return $pengguna->memilikiIzin('cbt.asesmen_kelola')
                && (int) $this->dibuat_oleh_pengguna_id === (int) $pengguna->id;
        }

        if (! $pengguna->pegawai_id || ! $pengguna->memilikiIzin('cbt.soal_kelola')) {
            return false;
        }

        return $this->jadwalUjianCbt()
            ->whereHas('kelas', fn ($query) => $query->whereIn(
                'kelas.id',
                GuruMataPelajaran::query()
                    ->where('pegawai_id', $pengguna->pegawai_id)
                    ->where('tahun_pelajaran_id', $this->tahun_pelajaran_id)
                    ->where('mata_pelajaran_id', $this->mata_pelajaran_id)
                    ->where('aktif', true)
                    ->pluck('kelas_id')
            ))
            ->exists();
    }

    public function dapatDiaksesOperasionalOleh(?Pengguna $pengguna): bool
    {
        if ($this->dapatDikelolaOleh($pengguna)) {
            return true;
        }

        if (! $pengguna || $this->asesmenKelas()) {
            return false;
        }

        if ($pengguna->memilikiIzin(['cbt.kelola', 'cbt.terpusat_lihat'])) {
            return true;
        }

        return filled($pengguna->pegawai_id)
            && $pengguna->memilikiIzin('cbt.panitia')
            && $this->jadwalUjianCbt()->whereHas(
                'kegiatanUjianCbt.panitiaUjianCbt',
                fn ($query) => $query
                    ->where('pegawai_id', $pengguna->pegawai_id)
                    ->where('aktif', true)
            )->exists();
    }

    public function labelWaktu(): string
    {
        if (! $this->tanggal_mulai && ! $this->tanggal_selesai) {
            return 'Belum dijadwalkan';
        }

        $mulai = $this->tanggal_mulai?->format('d-m-Y H:i') ?? '-';
        $selesai = $this->tanggal_selesai?->format('d-m-Y H:i') ?? '-';

        return "{$mulai} sampai {$selesai}";
    }
}
