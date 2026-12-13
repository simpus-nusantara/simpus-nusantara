<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puskesmas', function (Blueprint $table) {
            $table->string('kode_bpjs', 20)->nullable();
            $table->string('alamat')->nullable();
            $table->string('wilayah_kode', 10)->nullable();
            $table->string('telepon', 30)->nullable();
            $table->string('email')->nullable();
        });

        $this->master('gudang', ['kode', 'nama'], function (Blueprint $table) {
            $table->string('kode', 20);
            $table->string('nama', 120);
        });

        $this->master('poli', ['bpjs'], function (Blueprint $table) {
            $table->string('nama', 120);
            $table->char('awalan', 1);
            $table->string('bpjs', 20)->nullable();
            $table->string('jenis', 20);
            $table->string('jenis_poli', 20)->nullable();
            $table->foreignUuid('gudang_id')->nullable()->constrained('gudang');
        });

        $this->master('nakes', ['nik', 'str', 'kode_bpjs'], function (Blueprint $table) {
            $table->string('nama', 120);
            $table->string('nik', 16)->nullable();
            $table->string('profesi', 30);
            $table->string('str', 40);
            $table->date('str_exp');
            $table->string('sip', 40)->nullable();
            $table->string('kode_bpjs', 20)->nullable();
            $table->foreignUuid('poli_id')->nullable()->constrained('poli');
        });

        $this->master('tarif', ['kode'], function (Blueprint $table) {
            $table->string('kode', 20);
            $table->string('icd9', 8)->nullable();
            $table->string('nama', 120);
            $table->string('kategori', 20);
            $table->unsignedBigInteger('sarana');
            $table->unsignedBigInteger('pelayanan');
        });

        $this->master('obat', ['kode'], function (Blueprint $table) {
            $table->string('kode', 20);
            $table->string('kfa', 40)->nullable();
            $table->string('nama', 120);
            $table->string('sediaan', 20);
            $table->string('tipe', 10);
            $table->string('satuan_besar', 20);
            $table->unsignedInteger('isi');
            $table->string('satuan_kecil', 20);
            $table->unsignedInteger('stok_minimum');
        });

        Schema::create('nakes_jadwal', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('nakes_id')->constrained('nakes')->cascadeOnDelete();
            $table->foreignUuid('poli_id')->constrained('poli');
            $table->unsignedTinyInteger('hari'); // 1 Senin … 7 Minggu
            $table->string('mulai', 5);
            $table->string('selesai', 5);
            $table->unsignedSmallInteger('kuota')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['nakes_jadwal', 'obat', 'tarif', 'nakes', 'poli', 'gudang'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('puskesmas', function (Blueprint $table) {
            $table->dropColumn(['kode_bpjs', 'alamat', 'wilayah_kode', 'telepon', 'email']);
        });
    }

    /**
     * Tabel master: unik hanya untuk data aktif, lewat generated column yang NULL bila diarsipkan.
     *
     * @param  list<string>  $unik
     */
    private function master(string $nama, array $unik, Closure $kolom): void
    {
        Schema::create($nama, function (Blueprint $table) use ($unik, $kolom) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $kolom($table);
            $table->boolean('arsip')->default(false);
            $table->timestamps();

            foreach ($unik as $k) {
                $table->string("{$k}_aktif", 120)->nullable()->virtualAs("if(arsip, null, `{$k}`)");
                $table->unique(['puskesmas_id', "{$k}_aktif"]);
            }
        });
    }
};
