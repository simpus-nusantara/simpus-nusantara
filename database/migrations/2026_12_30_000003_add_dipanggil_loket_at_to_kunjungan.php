<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Panggilan farmasi/kasir dipisah dari panggilan poli, yang dipakai Mobile JKN dan SatuSehat.
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->timestamp('dipanggil_loket_at')->nullable()->after('dipanggil_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('kunjungan', fn (Blueprint $table) => $table->dropColumn('dipanggil_loket_at'));
    }
};
