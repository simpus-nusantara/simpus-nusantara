<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Header penerimaan. Setelah disimpan tidak diubah; koreksi dilakukan lewat stock opname.
        Schema::create('penerimaan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('nomor', 30);
            $table->date('tanggal');
            $table->string('jenis', 20);
            $table->foreignUuid('gudang_id')->constrained('gudang');
            $table->string('sumber', 150)->nullable();
            $table->string('no_dokumen', 80)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['puskesmas_id', 'nomor']);
            $table->index(['puskesmas_id', 'tanggal']);
        });

        Schema::create('penerimaan_item', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('penerimaan_id')->constrained('penerimaan')->cascadeOnDelete();
            $table->foreignUuid('obat_id')->constrained('obat');
            $table->unsignedInteger('jumlah');
            $table->string('satuan', 10);
            $table->unsignedInteger('jumlah_kecil');
            $table->string('batch', 50)->nullable();
            $table->date('kadaluarsa')->nullable();
            $table->unsignedBigInteger('harga')->nullable();
            $table->timestamps();

            $table->index('obat_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerimaan_item');
        Schema::dropIfExists('penerimaan');
    }
};
