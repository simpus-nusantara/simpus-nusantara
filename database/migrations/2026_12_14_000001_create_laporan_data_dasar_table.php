<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Formulir 1 Permenkes 31/2019: laporan data dasar, satu per puskesmas per tahun.
        Schema::create('laporan_data_dasar', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->unsignedSmallInteger('tahun');
            $table->json('data');
            $table->string('diisi_oleh', 120)->nullable();
            $table->timestamps();

            $table->unique(['puskesmas_id', 'tahun']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_data_dasar');
    }
};
