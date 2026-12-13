<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data referensi, dipakai bersama semua puskesmas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wilayah', function (Blueprint $table) {
            $table->string('kode', 10)->primary();
            $table->string('nama', 100)->index();
            $table->unsignedTinyInteger('level'); // 1 provinsi, 2 kab/kota, 3 kecamatan, 4 desa
            $table->string('induk', 10)->nullable();
            $table->index(['induk', 'kode']);
        });

        Schema::create('icd10', function (Blueprint $table) {
            $table->string('kode', 8)->primary();
            $table->string('nama_en');
            $table->string('nama_id');
        });

        Schema::create('icd9', function (Blueprint $table) {
            $table->string('kode', 8)->primary();
            $table->string('nama_pendek');
            $table->string('nama');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('icd9');
        Schema::dropIfExists('icd10');
        Schema::dropIfExists('wilayah');
    }
};
