<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Katalog tindakan laboratorium: data bersama semua puskesmas, diisi seeder (bukan oleh puskesmas).
        Schema::create('lab_katalog', function (Blueprint $table) {
            $table->string('kode', 20)->primary();
            $table->string('nama', 120);
            $table->string('kelompok', 40)->index();
            $table->string('spesimen', 40)->nullable();
            $table->string('loinc_kode', 20)->nullable();
            $table->unsignedSmallInteger('versi')->default(1);
        });

        // Parameter hasil per tindakan: satuan dan nilai rujukan, supaya petugas lab tidak mengetik ulang.
        Schema::create('lab_katalog_parameter', function (Blueprint $table) {
            $table->id();
            $table->string('katalog_kode', 20);
            $table->unsignedSmallInteger('urut');
            $table->string('nama', 80);
            $table->string('satuan', 20)->nullable();
            $table->string('rujukan', 150)->nullable();

            $table->foreign('katalog_kode')->references('kode')->on('lab_katalog')->cascadeOnDelete();
            $table->unique(['katalog_kode', 'urut']);
        });

        // Pilihan puskesmas: salinan dari katalog (atau tambahan manual bila katalog_kode kosong).
        Schema::create('lab_tindakan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('katalog_kode', 20)->nullable();
            $table->string('kode', 20);
            $table->string('nama', 120);
            $table->string('kelompok', 40);
            $table->string('spesimen', 40)->nullable();
            $table->unsignedBigInteger('tarif')->default(0);
            $table->boolean('arsip')->default(false);
            $table->timestamps();

            $table->foreign('katalog_kode')->references('kode')->on('lab_katalog')->nullOnDelete();
            $table->string('kode_aktif', 120)->nullable()->virtualAs('if(arsip, null, `kode`)');
            $table->unique(['puskesmas_id', 'kode_aktif']);
            $table->index(['puskesmas_id', 'katalog_kode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_tindakan');
        Schema::dropIfExists('lab_katalog_parameter');
        Schema::dropIfExists('lab_katalog');
    }
};
