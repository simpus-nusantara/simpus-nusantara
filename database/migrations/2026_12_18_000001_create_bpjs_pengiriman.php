<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identitas BPJS per kunjungan: nomor urut pendaftaran, nomor kunjungan PCare, dan asal pendaftaran.
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->string('kd_tkp', 2)->default('10')->after('jaminan');
            $table->string('jenis_daftar', 20)->default('Lokal')->after('kd_tkp');
            $table->string('kd_provider', 20)->nullable()->after('jenis_daftar');
            $table->string('nm_provider', 120)->nullable()->after('kd_provider');
            $table->string('no_antrean_bpjs', 30)->nullable()->after('nm_provider');
            $table->string('no_urut_bpjs', 30)->nullable()->after('no_antrean_bpjs');
            $table->string('no_kunjungan_bpjs', 40)->nullable()->after('no_urut_bpjs');
        });

        // Data yang tidak bisa diturunkan dari isian lain: kode alergi PCare dan faskes rujukan vertikal.
        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->string('alergi_makan', 2)->default('00');
            $table->string('alergi_udara', 2)->default('00');
            $table->string('alergi_obat', 2)->default('00');
            $table->json('rujukan_pcare')->nullable();
        });

        // Satu baris per langkah pengiriman PCare / Antrean FKTP, supaya pengiriman idempoten dan bisa dipantau.
        Schema::create('bpjs_pengiriman', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('kunjungan_id')->constrained('kunjungan');
            $table->string('tahap', 20);
            $table->string('sub_kunci', 80)->default('');
            $table->string('status', 20)->default('menunggu');
            $table->unsignedSmallInteger('percobaan')->default(0);
            $table->unsignedSmallInteger('kode_http')->nullable();
            $table->text('pesan_galat')->nullable();
            $table->json('payload')->nullable();
            $table->json('respons')->nullable();
            $table->string('kode_bpjs', 60)->nullable();
            $table->timestamp('terkirim_at')->nullable();
            $table->timestamps();

            $table->unique(['kunjungan_id', 'tahap', 'sub_kunci'], 'bpjs_pengiriman_unik');
            $table->index(['puskesmas_id', 'status', 'tahap'], 'bpjs_pengiriman_ringkas_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpjs_pengiriman');

        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->dropColumn(['alergi_makan', 'alergi_udara', 'alergi_obat', 'rujukan_pcare']);
        });

        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropColumn(['kd_tkp', 'jenis_daftar', 'kd_provider', 'nm_provider', 'no_antrean_bpjs', 'no_urut_bpjs', 'no_kunjungan_bpjs']);
        });
    }
};
