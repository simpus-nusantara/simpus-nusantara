<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stok per batch. Stok tanpa batch (data lama, BHP) adalah selisih gudang_item.stok dengan jumlah semua batch.
        Schema::create('gudang_batch', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('gudang_id')->constrained('gudang');
            $table->foreignUuid('obat_id')->constrained('obat');
            $table->string('batch', 50);
            $table->date('kadaluarsa')->nullable();
            $table->integer('stok')->default(0);
            $table->timestamps();

            $table->unique(['gudang_id', 'obat_id', 'batch']);
        });

        Schema::create('mutasi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('nomor', 30);
            $table->date('tanggal');
            $table->foreignUuid('gudang_asal_id')->constrained('gudang');
            $table->foreignUuid('gudang_tujuan_id')->constrained('gudang');
            $table->text('catatan')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['puskesmas_id', 'nomor']);
            $table->index(['puskesmas_id', 'tanggal']);
        });

        Schema::create('mutasi_item', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('mutasi_id')->constrained('mutasi')->cascadeOnDelete();
            $table->foreignUuid('obat_id')->constrained('obat');
            $table->string('batch', 50)->default('');
            $table->date('kadaluarsa')->nullable();
            $table->unsignedInteger('jumlah');
            $table->string('satuan', 10);
            $table->unsignedInteger('jumlah_kecil');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_item');
        Schema::dropIfExists('mutasi');
        Schema::dropIfExists('gudang_batch');
    }
};
