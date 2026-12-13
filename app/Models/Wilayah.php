<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class Wilayah
{
    /**
     * Rantai kode dari provinsi sampai kode yang diberikan.
     *
     * @return list<string>
     */
    public static function rantai(?string $kode): array
    {
        $rantai = [];

        while ($kode && count($rantai) < 4) {
            array_unshift($rantai, $kode);
            $kode = DB::table('wilayah')->where('kode', $kode)->value('induk');
        }

        return $rantai;
    }

    public static function lengkap(?string $kode): string
    {
        return DB::table('wilayah')->whereIn('kode', self::rantai($kode))->orderByDesc('level')->pluck('nama')->implode(', ');
    }
}
