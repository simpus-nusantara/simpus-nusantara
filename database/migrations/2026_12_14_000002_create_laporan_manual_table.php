<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Formulir laporan program (Permenkes 31/2019) yang diisi manual: satu isian per formulir per periode.
        Schema::create('laporan_manual', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('formulir', 10);
            $table->string('periode', 10);
            $table->json('data');
            $table->string('diisi_oleh', 120)->nullable();
            $table->timestamps();

            $table->unique(['puskesmas_id', 'formulir', 'periode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_manual');
    }
};
