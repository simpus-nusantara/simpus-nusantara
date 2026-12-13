<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nomor IHS (ID Practitioner) dari SatuSehat.
        Schema::table('nakes', function (Blueprint $table) {
            $table->string('ihs', 40)->nullable()->after('kode_bpjs');
        });
    }

    public function down(): void
    {
        Schema::table('nakes', function (Blueprint $table) {
            $table->dropColumn('ihs');
        });
    }
};
