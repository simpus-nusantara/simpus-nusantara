<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keluhan utama = S (subjektif); kolom baru: O, A, P dan order laboratorium.
        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->string('soap_o', 1000)->nullable()->after('keluhan_utama');
            $table->string('soap_a', 1000)->nullable()->after('soap_o');
            $table->string('soap_p', 1000)->nullable()->after('soap_a');
            $table->json('lab_order')->nullable()->after('resep');
        });
    }

    public function down(): void
    {
        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->dropColumn(['soap_o', 'soap_a', 'soap_p', 'lab_order']);
        });
    }
};
