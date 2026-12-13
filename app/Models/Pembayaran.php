<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembayaran kunjungan di kasir. */
#[Table('pembayaran')]
#[Fillable(['kunjungan_id', 'pasien_id', 'no_kwitansi', 'total', 'metode', 'dibayar', 'kembalian', 'rincian', 'kasir', 'dibayar_at'])]
class Pembayaran extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public const METODE = ['Tunai', 'Transfer Bank', 'QRIS', 'Kartu Debit'];

    protected function casts(): array
    {
        return ['rincian' => 'array', 'dibayar_at' => 'datetime', 'total' => 'integer', 'dibayar' => 'integer', 'kembalian' => 'integer'];
    }

    /** @return BelongsTo<Kunjungan, $this> */
    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    /** @return BelongsTo<Pasien, $this> */
    public function pasien(): BelongsTo
    {
        return $this->belongsTo(Pasien::class);
    }
}
