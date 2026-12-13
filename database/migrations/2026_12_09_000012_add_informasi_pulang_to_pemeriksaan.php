<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->string('status_pulang', 30)->nullable();
            $table->foreignUuid('pemberi_layanan_id')->nullable()->constrained('nakes');
            $table->string('prognosa', 30)->nullable();
            $table->string('catatan_prognosa', 200)->nullable();
            $table->dateTime('masuk_at')->nullable();
            $table->dateTime('pulang_at')->nullable();
            $table->boolean('rencana_kontrol')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pemberi_layanan_id');
            $table->dropColumn(['status_pulang', 'prognosa', 'catatan_prognosa', 'masuk_at', 'pulang_at', 'rencana_kontrol']);
        });
    }
};
