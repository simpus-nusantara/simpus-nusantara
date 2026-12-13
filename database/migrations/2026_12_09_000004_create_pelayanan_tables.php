<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puskesmas', function (Blueprint $table) {
            $table->string('layar_token', 40)->nullable()->unique();
        });

        Schema::create('nomor_urut', function (Blueprint $table) {
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('kunci', 80);
            $table->unsignedBigInteger('nilai');
            $table->primary(['puskesmas_id', 'kunci']);
        });

        Schema::create('pasien', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->string('no_rm', 20);
            $table->string('nik', 16)->nullable();
            $table->string('no_kk', 16)->nullable();
            $table->string('hubungan_keluarga', 30)->nullable();
            $table->string('no_bpjs', 20)->nullable()->index();
            $table->string('nama', 120);
            $table->char('jk', 1);
            $table->string('tempat_lahir', 80)->nullable();
            $table->date('tgl_lahir');
            $table->string('gol_darah', 3)->nullable();
            $table->string('alamat')->nullable();
            $table->string('rt', 3)->nullable();
            $table->string('rw', 3)->nullable();
            $table->string('wilayah_kode', 10)->nullable();
            $table->string('telepon', 30)->nullable();
            $table->string('jaminan', 10);
            $table->string('alergi')->nullable();
            $table->boolean('arsip')->default(false);
            $table->timestamps();
            // NIK 16 angka nol = pasien tanpa identitas; boleh berulang.
            $table->string('nik_aktif', 16)->nullable()->virtualAs("if(arsip or nik = '0000000000000000', null, nik)");

            $table->unique(['puskesmas_id', 'no_rm']);
            $table->unique(['puskesmas_id', 'nik_aktif']);
            $table->index(['puskesmas_id', 'nama']);
        });

        Schema::create('kunjungan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('pasien_id')->constrained('pasien');
            $table->foreignUuid('poli_id')->constrained('poli');
            $table->foreignUuid('nakes_id')->nullable()->constrained('nakes');
            $table->date('tanggal');
            $table->string('no_antrean', 10);
            $table->string('jaminan', 10);
            $table->string('keluhan', 500)->nullable();
            $table->string('tahap', 20);
            $table->string('pj_nama', 120);
            $table->string('pj_hubungan', 30);
            $table->timestamp('dipanggil_at')->nullable();
            $table->timestamps();

            // Awalan bisa sama di dua poli, jadi keunikan nomor dihitung per poli.
            $table->unique(['puskesmas_id', 'poli_id', 'tanggal', 'no_antrean']);
            $table->index(['puskesmas_id', 'tanggal', 'tahap']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kunjungan');
        Schema::dropIfExists('pasien');
        Schema::dropIfExists('nomor_urut');
        Schema::table('puskesmas', function (Blueprint $table) {
            $table->dropColumn('layar_token');
        });
    }
};
