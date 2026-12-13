<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opname', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('nomor', 30);
            $table->date('tanggal');
            $table->foreignUuid('gudang_id')->constrained('gudang');
            $table->text('catatan')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['puskesmas_id', 'nomor']);
            $table->index(['puskesmas_id', 'tanggal']);
        });

        Schema::create('opname_item', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('opname_id')->constrained('opname')->cascadeOnDelete();
            $table->foreignUuid('obat_id')->constrained('obat');
            $table->string('batch', 50)->default('');
            $table->date('kadaluarsa')->nullable();
            $table->integer('stok_sistem');
            $table->integer('stok_fisik');
            $table->integer('selisih');
            $table->string('keterangan', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opname_item');
        Schema::dropIfExists('opname');
    }
};
