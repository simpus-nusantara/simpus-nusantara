<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('aturan_pakai')]
#[Fillable(['nama'])]
class AturanPakai extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** Pilihan awal; aturan baru yang diinput dokter ditambahkan ke tabel. */
    public const BAKU = ['1x1 sesudah makan', '2x1 sesudah makan', '3x1 sesudah makan', '3x1 sebelum makan', '1x1 malam hari', '2x1 sehari', '3x1 sehari', 'Bila perlu', 'Dioleskan tipis 2x sehari'];

    /** @return list<string> */
    public static function daftar(): array
    {
        $semua = [...self::BAKU, ...self::query()->orderBy('nama')->pluck('nama')->all()];
        $unik = [];

        foreach ($semua as $nama) {
            $unik[mb_strtolower($nama)] ??= $nama;
        }

        return array_values($unik);
    }
}
