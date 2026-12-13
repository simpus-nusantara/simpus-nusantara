<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('tutup_kasir')]
#[Fillable(['tanggal', 'user_id', 'kasir', 'jumlah_transaksi', 'jumlah_batal', 'total', 'per_metode', 'tunai_sistem', 'tunai_fisik', 'selisih', 'catatan', 'ditutup_at'])]
class TutupKasir extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'per_metode' => 'array', 'ditutup_at' => 'datetime'];
    }
}
