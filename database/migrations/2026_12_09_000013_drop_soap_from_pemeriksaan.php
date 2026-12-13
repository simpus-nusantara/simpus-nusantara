<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan O/A/P tidak dipakai; keluhan utama tetap ada.
        Schema::table('pemeriksaan', fn (Blueprint $table) => $table->dropColumn(['soap_o', 'soap_a', 'soap_p']));
    }

    public function down(): void
    {
        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->string('soap_o', 1000)->nullable();
            $table->string('soap_a', 1000)->nullable();
            $table->string('soap_p', 1000)->nullable();
        });
    }
};
