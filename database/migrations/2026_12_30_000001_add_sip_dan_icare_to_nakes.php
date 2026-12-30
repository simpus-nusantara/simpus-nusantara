<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nakes', function (Blueprint $table) {
            $table->date('sip_mulai')->nullable()->after('sip');
            $table->date('sip_akhir')->nullable()->after('sip_mulai');
            $table->string('icare_username', 100)->nullable()->after('sip_akhir');
            $table->text('icare_password')->nullable()->after('icare_username');
        });
    }

    public function down(): void
    {
        Schema::table('nakes', fn (Blueprint $table) => $table->dropColumn(['sip_mulai', 'sip_akhir', 'icare_username', 'icare_password']));
    }
};
