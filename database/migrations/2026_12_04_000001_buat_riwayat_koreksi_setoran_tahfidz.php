<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_koreksi_setoran_tahfidz', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setoran_tahfidz_id')->constrained('setoran_tahfidz')->restrictOnDelete();
            $table->foreignId('dikoreksi_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->decimal('nilai_sebelum', 5, 2);
            $table->decimal('nilai_sesudah', 5, 2);
            $table->string('alasan', 500);
            $table->timestamp('created_at');
            $table->index(['setoran_tahfidz_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_koreksi_setoran_tahfidz');
    }
};
