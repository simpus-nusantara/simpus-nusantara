<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrasi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('jenis', 20);
            $table->json('pengaturan');
            $table->text('rahasia')->nullable(); // terenkripsi dengan APP_KEY
            $table->timestamps();
            $table->unique(['puskesmas_id', 'jenis']);
        });

        // Dokter hasil sinkronisasi PCare belum punya STR; dilengkapi kemudian lewat form.
        Schema::table('nakes', function (Blueprint $table) {
            $table->string('str', 40)->nullable()->change();
            $table->date('str_exp')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrasi');
    }
};
