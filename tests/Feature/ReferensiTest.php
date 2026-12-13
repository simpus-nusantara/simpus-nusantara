<?php

use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Facades\DB;

test('data referensi terimpor utuh dan aman dijalankan dua kali', function () {
    $this->seed(ReferensiSeeder::class);
    $this->seed(ReferensiSeeder::class);

    expect(DB::table('icd10')->count())->toBe(12176)
        ->and(DB::table('icd9')->count())->toBe(4650)
        ->and(DB::table('wilayah')->where('level', 1)->count())->toBe(34)
        // Setiap wilayah di bawah provinsi harus punya induk.
        ->and(DB::table('wilayah as w')->leftJoin('wilayah as i', 'i.kode', '=', 'w.induk')
            ->where('w.level', '>', 1)->whereNull('i.kode')->count())->toBe(0);
});
