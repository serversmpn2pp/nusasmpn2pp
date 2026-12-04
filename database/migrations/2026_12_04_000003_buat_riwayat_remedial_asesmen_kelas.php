<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nilai_siswa', function (Blueprint $table) {
            $table->decimal('nilai_remedial_asesmen_kelas', 5, 2)->nullable();
        });

        Schema::create('riwayat_remedial_asesmen_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nilai_siswa_id')->nullable()->constrained('nilai_siswa')->nullOnDelete();
            $table->foreignId('komponen_nilai_id')->constrained('komponen_nilai')->cascadeOnDelete();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->foreignId('peserta_ujian_cbt_id')->nullable()->constrained('peserta_ujian_cbt')->nullOnDelete();
            $table->foreignId('dicatat_oleh_pengguna_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->decimal('nilai_cbt', 5, 2);
            $table->decimal('nilai_remedial_sebelum', 5, 2)->nullable();
            $table->decimal('nilai_remedial', 5, 2)->nullable();
            $table->decimal('nilai_dipakai', 5, 2);
            $table->date('tanggal_remedial')->nullable();
            $table->string('alasan', 500);
            $table->timestamps();
            $table->index(['komponen_nilai_id', 'siswa_id']);
            $table->index(['nilai_siswa_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_remedial_asesmen_kelas');
        Schema::table('nilai_siswa', fn (Blueprint $table) => $table->dropColumn('nilai_remedial_asesmen_kelas'));
    }
};
