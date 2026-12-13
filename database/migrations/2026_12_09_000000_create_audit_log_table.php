<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Jejak audit tambah-saja (Permenkes 24/2022). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->timestamp('waktu')->useCurrent();
            // Kosong untuk percobaan login dengan username yang tidak dikenal.
            $table->foreignUuid('puskesmas_id')->nullable()->constrained('puskesmas');
            $table->foreignUuid('user_id')->nullable()->constrained('users');
            $table->string('aksi', 40);
            $table->string('entitas', 60);
            $table->string('entitas_id', 100)->nullable();
            $table->json('detail')->nullable();
            $table->string('ip', 45)->nullable();
            $table->index(['puskesmas_id', 'waktu']);
        });

        foreach (['UPDATE', 'DELETE'] as $operasi) {
            $nama = 'audit_log_tanpa_'.strtolower($operasi);
            DB::unprepared("CREATE TRIGGER {$nama} BEFORE {$operasi} ON audit_log FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log bersifat tambah-saja'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
