<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jejak satu langkah pengiriman ke PCare / Antrean FKTP untuk satu kunjungan.
 *
 * @property string $tahap
 * @property string $status
 * @property int $percobaan
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $terkirim_at
 */
#[Table('bpjs_pengiriman')]
#[Fillable(['kunjungan_id', 'tahap', 'sub_kunci', 'status', 'percobaan', 'kode_http', 'pesan_galat', 'payload', 'respons', 'kode_bpjs', 'terkirim_at'])]
class BpjsPengiriman extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public const MENUNGGU = 'menunggu';

    public const TERKIRIM = 'terkirim';

    public const GAGAL = 'gagal';

    public const DILEWATI = 'dilewati';

    /** Urutan langkah, dipakai untuk tampilan. */
    public const TAHAP = ['antrean', 'peserta', 'pendaftaran', 'kunjungan', 'tindakan', 'obat', 'mcu', 'panggil', 'batal'];

    /** @return BelongsTo<Kunjungan, $this> */
    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    protected function casts(): array
    {
        return ['payload' => 'array', 'respons' => 'array', 'terkirim_at' => 'datetime'];
    }
}
