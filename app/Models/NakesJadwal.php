<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('nakes_jadwal')]
#[Fillable(['nakes_id', 'poli_id', 'hari', 'mulai', 'selesai', 'kuota'])]
class NakesJadwal extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public $timestamps = false;
}
