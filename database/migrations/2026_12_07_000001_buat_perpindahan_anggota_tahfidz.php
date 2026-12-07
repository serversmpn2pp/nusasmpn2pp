<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perpindahan_tahfidz', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tahun_pelajaran_id')->constrained('tahun_pelajaran')->restrictOnDelete();
            $table->foreignId('kelompok_asal_id')->constrained('kelompok_tahfidz')->restrictOnDelete();
            $table->foreignId('kelompok_tujuan_id')->constrained('kelompok_tahfidz')->restrictOnDelete();
            $table->foreignId('siswa_id')->constrained('siswa')->restrictOnDelete();
            $table->foreignId('siswa_penukar_id')->nullable()->constrained('siswa')->restrictOnDelete();
            $table->foreignId('oleh_pengguna_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->string('nama_petugas');
            $table->string('alasan', 500)->nullable();
            $table->timestamps();
            $table->index(['tahun_pelajaran_id', 'id']);
        });

        $waktu = now();
        $izinId = DB::table('izin')->insertGetId([
            'kode' => 'tahfidz.perpindahan',
            'nama' => 'Pindahkan atau tukar anggota Tahfidz',
            'kelompok' => 'Tahfidz',
            'deskripsi' => 'Memindahkan siswa antar kelompok Tahfidz tanpa mengubah nilai setoran.',
            'aktif' => true,
            'sistem' => true,
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);
        $petugasId = DB::table('peran')->insertGetId([
            'kode' => 'petugas_perpindahan_tahfidz',
            'nama' => 'Petugas Perpindahan Tahfidz',
            'deskripsi' => 'Mengurus perpindahan dan pertukaran anggota Tahfidz tanpa izin mengelola nilai.',
            'aktif' => true,
            'sistem' => true,
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);
        $koordinatorId = DB::table('peran')->where('kode', 'koordinator_tahfidz')->value('id');

        foreach (array_filter([$petugasId, $koordinatorId]) as $peranId) {
            DB::table('peran_izin')->insert([
                'peran_id' => $peranId, 'izin_id' => $izinId, 'created_at' => $waktu, 'updated_at' => $waktu,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('peran')->where('kode', 'petugas_perpindahan_tahfidz')->delete();
        DB::table('izin')->where('kode', 'tahfidz.perpindahan')->delete();
        Schema::dropIfExists('perpindahan_tahfidz');
    }
};
