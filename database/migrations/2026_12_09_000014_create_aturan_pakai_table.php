<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Referensi aturan pakai obat; bertambah otomatis dari resep yang diinput dokter.
        Schema::create('aturan_pakai', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('nama', 100);
            $table->timestamps();

            $table->unique(['puskesmas_id', 'nama']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aturan_pakai');
    }
};
