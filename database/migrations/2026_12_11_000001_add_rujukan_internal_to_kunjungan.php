<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rujuk internal: antrean poli baru pada registrasi yang sama, menunjuk antrean poli asal.
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->foreignUuid('rujukan_dari_id')->nullable()->after('registrasi_id')->constrained('kunjungan')->nullOnDelete();
            $table->string('rujukan_catatan', 500)->nullable()->after('keluhan');
        });
    }

    public function down(): void
    {
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rujukan_dari_id');
            $table->dropColumn('rujukan_catatan');
        });
    }
};
