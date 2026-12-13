<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pembayaran di kasir: satu kunjungan satu pembayaran. Rincian disalin saat bayar agar kwitansi tidak berubah bila tarif diubah.
        Schema::create('pembayaran', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('kunjungan_id')->constrained('kunjungan');
            $table->foreignUuid('pasien_id')->constrained('pasien');
            $table->string('no_kwitansi', 30);
            $table->unsignedBigInteger('total');
            $table->string('metode', 20);
            $table->unsignedBigInteger('dibayar');
            $table->unsignedBigInteger('kembalian')->default(0);
            $table->json('rincian');
            $table->string('kasir', 120)->nullable();
            $table->timestamp('dibayar_at');
            $table->timestamps();

            $table->unique('kunjungan_id');
            $table->unique(['puskesmas_id', 'no_kwitansi']);
            $table->index(['puskesmas_id', 'dibayar_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembayaran');
    }
};
