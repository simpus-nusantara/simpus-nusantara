<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puskesmas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kode_registrasi', 20)->nullable()->unique();
            $table->string('nama');
            $table->string('zona_waktu', 40)->default('Asia/Jakarta');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            // Username dipakai di log audit, jadi unik untuk semua puskesmas.
            $table->string('username', 60)->unique();
            $table->string('nama');
            $table->string('password');
            $table->string('peran', 20);
            $table->boolean('aktif')->default(true);
            $table->unsignedSmallInteger('gagal_login')->default(0);
            $table->timestamp('terkunci_sampai')->nullable();
            $table->timestamp('login_terakhir')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('puskesmas');
    }
};
