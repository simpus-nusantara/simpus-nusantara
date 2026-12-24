<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Di mana suara panggilan antrean dibunyikan: layar, petugas, atau keduanya.
        Schema::table('puskesmas', fn (Blueprint $table) => $table->string('suara_panggilan', 10)->default('keduanya'));
    }

    public function down(): void
    {
        Schema::table('puskesmas', fn (Blueprint $table) => $table->dropColumn('suara_panggilan'));
    }
};
