<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puskesmas', function (Blueprint $table) {
            $table->mediumText('kop_surat')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('puskesmas', fn (Blueprint $table) => $table->dropColumn('kop_surat'));
    }
};
