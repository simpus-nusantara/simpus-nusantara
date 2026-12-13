<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasien', function (Blueprint $table) {
            $table->string('ihs', 40)->nullable()->after('no_bpjs')->index();
        });

        Schema::table('poli', function (Blueprint $table) {
            $table->string('location_id', 64)->nullable()->after('bpjs');
        });

        Schema::table('gudang', function (Blueprint $table) {
            $table->string('location_id', 64)->nullable()->after('nama');
        });

        Schema::table('asesmen', function (Blueprint $table) {
            $table->foreignUuid('nakes_id')->nullable()->after('pasien_id')->constrained('nakes');
        });

        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->foreignUuid('petugas_farmasi_id')->nullable()->after('obat_diserahkan_at')->constrained('nakes');
        });

        Schema::table('lab_katalog_parameter', function (Blueprint $table) {
            $table->string('loinc_kode', 20)->nullable()->after('rujukan');
        });
    }

    public function down(): void
    {
        Schema::table('lab_katalog_parameter', function (Blueprint $table) {
            $table->dropColumn('loinc_kode');
        });

        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('petugas_farmasi_id');
        });

        Schema::table('asesmen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nakes_id');
        });

        Schema::table('gudang', function (Blueprint $table) {
            $table->dropColumn('location_id');
        });

        Schema::table('poli', function (Blueprint $table) {
            $table->dropColumn('location_id');
        });

        Schema::table('pasien', function (Blueprint $table) {
            $table->dropColumn('ihs');
        });
    }
};
