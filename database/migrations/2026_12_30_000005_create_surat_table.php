<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Surat keterangan adalah dokumen klinis: yang dihapus hanya ditandai, datanya tetap ada.
        Schema::create('surat', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('kunjungan_id')->constrained('kunjungan');
            $table->foreignUuid('nakes_id')->constrained('nakes');
            $table->string('jenis', 10);
            $table->string('nomor', 40);
            $table->json('isi');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat');
    }
};
