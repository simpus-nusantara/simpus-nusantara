<?php

namespace App\Models;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/** Penghitung per puskesmas yang aman terhadap pendaftaran bersamaan. */
class NomorUrut
{
    /** Panggil di dalam transaksi, supaya nomor kembali bila penyimpanan gagal. */
    public static function ambil(string $kunci): int
    {
        DB::statement(
            'insert into nomor_urut (puskesmas_id, kunci, nilai) values (?, ?, last_insert_id(1))
             on duplicate key update nilai = last_insert_id(nilai + 1)',
            [Context::get('puskesmas_id'), $kunci],
        );

        return (int) DB::scalar('select last_insert_id()');
    }
}
