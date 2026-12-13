<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->foreignUuid('kasir_id')->nullable()->after('kasir')->constrained('users')->nullOnDelete();
            $table->timestamp('batal_at')->nullable();
            $table->string('batal_alasan', 255)->nullable();
            $table->string('batal_oleh', 120)->nullable();
            // Kunjungan yang pembayarannya dibatalkan boleh dibayar lagi, jadi kunjungan_id tidak lagi unik.
            $table->index('kunjungan_id');
            $table->dropUnique(['kunjungan_id']);
        });

        Schema::create('tutup_kasir', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->date('tanggal');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('kasir', 120);
            $table->unsignedInteger('jumlah_transaksi');
            $table->unsignedInteger('jumlah_batal')->default(0);
            $table->unsignedBigInteger('total');
            $table->json('per_metode');
            $table->unsignedBigInteger('tunai_sistem');
            $table->unsignedBigInteger('tunai_fisik');
            $table->bigInteger('selisih');
            $table->string('catatan', 500)->nullable();
            $table->timestamp('ditutup_at');
            $table->timestamps();

            $table->unique(['puskesmas_id', 'tanggal', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutup_kasir');
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->unique('kunjungan_id');
            $table->dropForeign(['kasir_id']);
            $table->dropColumn(['kasir_id', 'batal_at', 'batal_alasan', 'batal_oleh']);
            $table->dropIndex(['kunjungan_id']);
        });
    }
};
