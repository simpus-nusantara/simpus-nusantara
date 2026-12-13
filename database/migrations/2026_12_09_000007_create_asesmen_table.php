<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Asesmen keperawatan: tanda-tanda vital, satu per kunjungan.
        Schema::create('asesmen', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('kunjungan_id')->unique()->constrained('kunjungan');
            $table->foreignUuid('pasien_id')->constrained('pasien');
            $table->decimal('suhu', 4, 1);
            $table->unsignedTinyInteger('saturasi_oksigen')->nullable();
            $table->string('kesadaran', 20);
            $table->decimal('tinggi_badan', 5, 1);
            $table->decimal('berat_badan', 5, 1);
            $table->decimal('lingkar_perut', 5, 1)->nullable();
            $table->unsignedSmallInteger('sistole');
            $table->unsignedSmallInteger('diastole');
            $table->unsignedSmallInteger('respiratory_rate');
            $table->unsignedSmallInteger('heart_rate');
            $table->string('catatan', 500)->nullable();
            $table->timestamps();

            $table->index(['pasien_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asesmen');
    }
};
