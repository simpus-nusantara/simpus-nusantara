<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Isian formulir laporan program yang dientri manual, per formulir dan periode. */
#[Table('laporan_manual')]
#[Fillable(['formulir', 'periode', 'data', 'diisi_oleh'])]
class LaporanManual extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
