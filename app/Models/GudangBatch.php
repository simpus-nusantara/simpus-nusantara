<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('gudang_batch')]
#[Fillable(['gudang_id', 'obat_id', 'batch', 'kadaluarsa', 'stok'])]
class GudangBatch extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['kadaluarsa' => 'date'];
    }
}
