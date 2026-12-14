<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('jenis_ujian_cbt')->where('kode', 'TKA')->update(['dapat_diterapkan_ke_nilai' => false]);
    }

    public function down(): void
    {
        DB::table('jenis_ujian_cbt')->where('kode', 'TKA')->update(['dapat_diterapkan_ke_nilai' => true]);
    }
};
