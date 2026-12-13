<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Order lab = kunjungan ke unit Laboratorium: menunjuk kunjungan dokter (rujukan_dari_id) dan nomor permintaannya.
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->unsignedSmallInteger('lab_permintaan')->nullable()->after('rujukan_catatan');
            $table->unique(['rujukan_dari_id', 'lab_permintaan'], 'kunjungan_lab_permintaan_unik');
        });
    }

    public function down(): void
    {
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropUnique('kunjungan_lab_permintaan_unik');
            $table->dropColumn('lab_permintaan');
        });
    }
};
