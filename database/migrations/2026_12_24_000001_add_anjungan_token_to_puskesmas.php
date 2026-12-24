<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Terpisah dari token layar: tautan TV tidak boleh bisa dipakai mendaftarkan pasien.
        Schema::table('puskesmas', fn (Blueprint $table) => $table->string('anjungan_token', 40)->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('puskesmas', fn (Blueprint $table) => $table->dropColumn('anjungan_token'));
    }
};
