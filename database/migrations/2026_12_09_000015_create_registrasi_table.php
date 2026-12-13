<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Satu registrasi (nomor registrasi) bisa memiliki beberapa antrean poli (tabel kunjungan).
        // Tanda-tanda vital dicatat per registrasi; keluhan, pemeriksaan, dan status pulang per antrean poli.
        Schema::create('registrasi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('pasien_id')->constrained('pasien');
            $table->date('tanggal');
            $table->string('no_registrasi', 20);
            $table->string('jaminan', 10);
            $table->string('pj_nama', 120);
            $table->string('pj_hubungan', 30);
            $table->timestamps();

            $table->unique(['puskesmas_id', 'no_registrasi']);
            $table->index(['puskesmas_id', 'tanggal']);
            $table->index(['pasien_id', 'tanggal']);
        });

        Schema::table('kunjungan', function (Blueprint $table) {
            $table->foreignUuid('registrasi_id')->nullable()->after('puskesmas_id')->constrained('registrasi');
        });

        Schema::table('asesmen', function (Blueprint $table) {
            $table->foreignUuid('registrasi_id')->nullable()->after('puskesmas_id')->constrained('registrasi');
        });

        // Data lama: tiap kunjungan menjadi satu registrasi sendiri.
        $urut = [];
        foreach (DB::table('kunjungan')->orderBy('created_at')->get() as $k) {
            $tgl = (string) $k->tanggal;
            $kunci = $k->puskesmas_id.'|'.$tgl;
            $urut[$kunci] = ($urut[$kunci] ?? 0) + 1;
            $id = (string) Str::uuid7();

            DB::table('registrasi')->insert([
                'id' => $id, 'puskesmas_id' => $k->puskesmas_id, 'pasien_id' => $k->pasien_id, 'tanggal' => $tgl,
                'no_registrasi' => sprintf('REG-%s-%03d', str_replace('-', '', $tgl), $urut[$kunci]),
                'jaminan' => $k->jaminan, 'pj_nama' => $k->pj_nama, 'pj_hubungan' => $k->pj_hubungan,
                'created_at' => $k->created_at, 'updated_at' => $k->updated_at,
            ]);
            DB::table('kunjungan')->where('id', $k->id)->update(['registrasi_id' => $id]);
            DB::table('asesmen')->where('kunjungan_id', $k->id)->update(['registrasi_id' => $id]);
        }

        // Penghitung nomor registrasi harian melanjutkan dari data lama.
        foreach ($urut as $kunci => $nilai) {
            [$puskesmas, $tgl] = explode('|', $kunci);
            DB::table('nomor_urut')->updateOrInsert(['puskesmas_id' => $puskesmas, 'kunci' => "registrasi:{$tgl}"], ['nilai' => $nilai]);
        }

        Schema::table('kunjungan', fn (Blueprint $table) => $table->foreignUuid('registrasi_id')->nullable(false)->change());

        Schema::table('asesmen', function (Blueprint $table) {
            $table->dropForeign(['kunjungan_id']);
            $table->dropUnique(['kunjungan_id']);
            $table->dropColumn('kunjungan_id');
            $table->foreignUuid('registrasi_id')->nullable(false)->change();
            $table->unique('registrasi_id');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Migrasi registrasi tidak bisa dibatalkan.');
    }
};
