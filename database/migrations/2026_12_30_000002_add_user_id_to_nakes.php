<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nakes', function (Blueprint $table) {
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('nakes', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
    }
};
