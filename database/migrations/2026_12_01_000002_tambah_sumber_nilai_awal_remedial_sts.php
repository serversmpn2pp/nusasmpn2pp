<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_remedial_sts', function (Blueprint $table) {
            $table->renameColumn('nilai_cbt', 'nilai_awal');
            $table->string('sumber_nilai_awal', 24)->default('cbt');
        });
    }

    public function down(): void
    {
        Schema::table('riwayat_remedial_sts', function (Blueprint $table) {
            $table->dropColumn('sumber_nilai_awal');
            $table->renameColumn('nilai_awal', 'nilai_cbt');
        });
    }
};
