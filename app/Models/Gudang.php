<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('gudang')]
#[Fillable(['kode', 'nama', 'location_id', 'arsip'])]
class Gudang extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['arsip' => 'boolean'];
    }
}
