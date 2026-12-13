<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Wilayah, ICD-10, dan ICD-9-CM. Dibutuhkan juga di produksi. */
class ReferensiSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['wilayah', 'icd10', 'icd9'] as $tabel) {
            if (DB::table($tabel)->exists()) {
                continue;
            }

            DB::transaction(fn () => DB::unprepared((string) file_get_contents(__DIR__."/data/{$tabel}.sql")));
        }
    }
}
