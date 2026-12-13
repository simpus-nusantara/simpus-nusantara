<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('obat')]
#[Fillable(['kode', 'kfa', 'nama', 'sediaan', 'tipe', 'satuan_besar', 'isi', 'satuan_kecil', 'stok_minimum', 'arsip'])]
class Obat extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['arsip' => 'boolean'];
    }
}
