<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembayaran kunjungan di kasir. */
#[Table('pembayaran')]
#[Fillable(['kunjungan_id', 'pasien_id', 'no_kwitansi', 'total', 'metode', 'dibayar', 'kembalian', 'rincian', 'kasir', 'kasir_id', 'dibayar_at', 'batal_at', 'batal_alasan', 'batal_oleh'])]
class Pembayaran extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public const METODE = ['Tunai', 'Transfer Bank', 'QRIS', 'Kartu Debit'];

    protected function casts(): array
    {
        return ['rincian' => 'array', 'dibayar_at' => 'datetime', 'batal_at' => 'datetime', 'total' => 'integer', 'dibayar' => 'integer', 'kembalian' => 'integer'];
    }

    /** Pembayaran yang berlaku (belum dibatalkan). */
    public function scopeAktif(Builder $query): void
    {
        $query->whereNull('batal_at');
    }

    /** Pembayaran yang diterima kasir ini; data lama yang belum punya kasir_id dicocokkan lewat nama. */
    public function scopeMilikKasir(Builder $query, User $kasir): void
    {
        $query->where(fn ($w) => $w->where('kasir_id', $kasir->getKey())->orWhere(fn ($x) => $x->whereNull('kasir_id')->where('kasir', $kasir->nama)));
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
