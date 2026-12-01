<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('komponen_nilai', function (Blueprint $table) {
            $table->boolean('dikelola_cbt_terpusat')->default(false);
        });

        $keteranganOtomatis = ['Dibuat otomatis dari Ujian Terpusat CBT.', 'Diaktifkan kembali dari Ujian Terpusat CBT.'];
        DB::table('komponen_nilai')->where(function ($query) use ($keteranganOtomatis) {
            $query->whereIn('keterangan', $keteranganOtomatis)->orWhereExists(function ($tautan) {
                $tautan->select('kelas_ujian_cbt.id')->from('kelas_ujian_cbt')
                    ->join('ujian_cbt', 'ujian_cbt.id', '=', 'kelas_ujian_cbt.ujian_cbt_id')
                    ->whereColumn('kelas_ujian_cbt.komponen_nilai_id', 'komponen_nilai.id')->where('ujian_cbt.alur', 'terpusat');
            });
        })->update(['dikelola_cbt_terpusat' => true]);

        // Hide only empty SAS leftovers from the same activity with a replacement draft schedule.
        $sisa = DB::table('komponen_nilai')->where('aktif', true)->where('jenis_komponen', 'sas_saj')
            ->whereIn('keterangan', $keteranganOtomatis)->whereExists(function ($jadwal) {
                $jadwal->select('jadwal_ujian_cbt.id')->from('guru_mata_pelajaran')
                    ->join('jadwal_ujian_cbt_kelas', 'jadwal_ujian_cbt_kelas.kelas_id', '=', 'guru_mata_pelajaran.kelas_id')
                    ->join('jadwal_ujian_cbt', 'jadwal_ujian_cbt.id', '=', 'jadwal_ujian_cbt_kelas.jadwal_ujian_cbt_id')
                    ->join('kegiatan_ujian_cbt', 'kegiatan_ujian_cbt.id', '=', 'jadwal_ujian_cbt.kegiatan_ujian_cbt_id')
                    ->join('jenis_ujian_cbt', 'jenis_ujian_cbt.id', '=', 'kegiatan_ujian_cbt.jenis_ujian_cbt_id')
                    ->whereColumn('guru_mata_pelajaran.id', 'komponen_nilai.guru_mata_pelajaran_id')
                    ->whereColumn('kegiatan_ujian_cbt.tahun_pelajaran_id', 'guru_mata_pelajaran.tahun_pelajaran_id')
                    ->whereColumn('jadwal_ujian_cbt.mata_pelajaran_id', 'guru_mata_pelajaran.mata_pelajaran_id')
                    ->whereColumn('kegiatan_ujian_cbt.semester', 'komponen_nilai.semester')
                    ->whereColumn('kegiatan_ujian_cbt.nama', 'komponen_nilai.nama')
                    ->where('guru_mata_pelajaran.aktif', true)->where('jenis_ujian_cbt.kode', 'SAS')
                    ->where('kegiatan_ujian_cbt.status', 'aktif')->where('jadwal_ujian_cbt.status', 'draft');
            });
        foreach (['kelas_ujian_cbt', 'kelas_ujian_omr', 'nilai_siswa', 'riwayat_nilai_pengganti_cbt', 'riwayat_remedial_sts'] as $tabel) {
            $sisa->whereNotExists(fn ($query) => $query->select('id')->from($tabel)
                ->whereColumn($tabel.'.komponen_nilai_id', 'komponen_nilai.id'));
        }
        $sisa->update(['aktif' => false]);
    }

    public function down(): void
    {
        // Do not reopen detached components as editable grades on rollback.
        Schema::table('komponen_nilai', fn (Blueprint $table) => $table->dropColumn('dikelola_cbt_terpusat'));
    }
};
