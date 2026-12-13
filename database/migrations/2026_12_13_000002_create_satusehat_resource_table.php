<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('satusehat_resource', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('kunjungan_id')->nullable()->constrained('kunjungan');
            $table->string('resource_type', 40);
            $table->string('sumber_type', 60);
            $table->uuid('sumber_id');
            $table->string('sub_kunci', 80)->default('');
            $table->string('satusehat_id', 64)->nullable();
            $table->string('status', 20)->default('menunggu');
            $table->unsignedSmallInteger('percobaan')->default(0);
            $table->unsignedSmallInteger('kode_http')->nullable();
            $table->text('pesan_galat')->nullable();
            $table->string('payload_hash', 64)->nullable();
            $table->timestamp('terkirim_at')->nullable();
            $table->timestamps();

            $table->unique(['puskesmas_id', 'resource_type', 'sumber_type', 'sumber_id', 'sub_kunci'], 'ss_resource_unik');
            $table->index(['puskesmas_id', 'resource_type', 'status', 'terkirim_at'], 'ss_resource_ringkas_idx');
            $table->index(['puskesmas_id', 'kunjungan_id'], 'ss_resource_kunjungan_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satusehat_resource');
    }
};
