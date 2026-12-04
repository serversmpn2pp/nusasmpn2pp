<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('komponen_nilai', fn (Blueprint $table) => $table->unsignedSmallInteger('urutan_kolom')->nullable());
    }

    public function down(): void
    {
        Schema::table('komponen_nilai', fn (Blueprint $table) => $table->dropColumn('urutan_kolom'));
    }
};
