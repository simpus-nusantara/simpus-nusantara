<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stok obat per gudang. Diisi oleh penerimaan barang dan opname; dipotong saat obat diserahkan.
        Schema::create('gudang_item', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('puskesmas_id')->constrained('puskesmas');
            $table->foreignUuid('gudang_id')->constrained('gudang');
            $table->foreignUuid('obat_id')->constrained('obat');
            $table->integer('stok')->default(0);
            $table->timestamps();

            $table->unique(['gudang_id', 'obat_id']);
        });

        Schema::table('pemeriksaan', function (Blueprint $table) {
            $table->timestamp('obat_diserahkan_at')->nullable()->after('terkunci');
        });
    }

    public function down(): void
    {
        Schema::table('pemeriksaan', fn (Blueprint $table) => $table->dropColumn('obat_diserahkan_at'));
        Schema::dropIfExists('gudang_item');
    }
};
