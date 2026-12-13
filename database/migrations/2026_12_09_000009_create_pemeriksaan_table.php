<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pemeriksaan dokter, satu per kunjungan. Diagnosa, tindakan, dan resep disimpan sebagai salinan
        // (kode, nama, tarif) agar riwayat tidak berubah bila master diubah.
        Schema::create('pemeriksaan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('kunjungan_id')->unique()->constrained('kunjungan');
            $table->foreignUuid('pasien_id')->constrained('pasien');
            $table->string('keluhan_utama', 500);
            $table->json('diagnosa');
            $table->json('tindakan');
            $table->json('resep');
            $table->boolean('terkunci')->default(false);
            $table->timestamps();

            $table->index(['pasien_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pemeriksaan');
    }
};
