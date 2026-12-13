<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Isian Formulir 1 (Laporan Tahunan Data Dasar Puskesmas) per tahun. */
#[Table('laporan_data_dasar')]
#[Fillable(['tahun', 'data', 'diisi_oleh'])]
class LaporanDataDasar extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
