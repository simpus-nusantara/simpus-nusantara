<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('asesmen')]
#[Fillable(['registrasi_id', 'pasien_id', 'nakes_id', 'suhu', 'saturasi_oksigen', 'kesadaran', 'tinggi_badan', 'berat_badan', 'lingkar_perut', 'sistole', 'diastole', 'respiratory_rate', 'heart_rate', 'catatan'])]
class Asesmen extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public const KESADARAN = ['Compos mentis', 'Apatis', 'Delirium', 'Somnolen', 'Sopor', 'Koma'];

    /** Kolom yang boleh dibawa ke kunjungan berikutnya. */
    public const TTV = ['suhu', 'saturasi_oksigen', 'kesadaran', 'tinggi_badan', 'berat_badan', 'lingkar_perut', 'sistole', 'diastole', 'respiratory_rate', 'heart_rate'];

    /** @return BelongsTo<Nakes, $this> */
    public function nakes(): BelongsTo
    {
        return $this->belongsTo(Nakes::class);
    }
}
