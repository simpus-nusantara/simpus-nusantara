<?php

namespace App\Models;

use App\Enums\TahapKunjungan;
use App\Events\PanggilanAntrean;
use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property TahapKunjungan $tahap
 * @property Carbon $tanggal
 * @property Pasien $pasien
 * @property Poli $poli
 */
#[Table('kunjungan')]
#[Fillable(['registrasi_id', 'pasien_id', 'poli_id', 'nakes_id', 'tanggal', 'no_antrean', 'jaminan', 'keluhan', 'tahap', 'pj_nama', 'pj_hubungan', 'dipanggil_at', 'dipanggil_loket_at', 'rujukan_dari_id', 'rujukan_catatan', 'lab_permintaan', 'kd_tkp', 'jenis_daftar', 'kd_provider', 'nm_provider', 'no_antrean_bpjs', 'no_urut_bpjs', 'no_kunjungan_bpjs'])]
class Kunjungan extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected static function booted(): void
    {
        // Berlaku untuk semua jalur panggilan (tombol panggil maupun perpindahan tahap).
        static::saved(function (Kunjungan $kunjungan) {
            if ($kunjungan->wasChanged(['dipanggil_at', 'dipanggil_loket_at'])) {
                DB::afterCommit(fn () => PanggilanAntrean::siarkan($kunjungan));
            }
        });
    }

    /** @return BelongsTo<Registrasi, $this> */
    public function registrasi(): BelongsTo
    {
        return $this->belongsTo(Registrasi::class);
    }

    /** Antrean poli asal bila kunjungan ini hasil rujuk internal. @return BelongsTo<Kunjungan, $this> */
    public function perujuk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rujukan_dari_id');
    }

    /** Antrean poli lain yang dirujuk dari kunjungan ini. @return HasMany<Kunjungan, $this> */
    public function rujukanInternal(): HasMany
    {
        return $this->hasMany(self::class, 'rujukan_dari_id')->whereNull('lab_permintaan');
    }

    /** Kunjungan ke Laboratorium yang lahir dari order lab kunjungan ini. @return HasMany<Kunjungan, $this> */
    public function orderLab(): HasMany
    {
        return $this->hasMany(self::class, 'rujukan_dari_id')->whereNotNull('lab_permintaan');
    }

    /** Pemeriksaan dokter pada kunjungan ini (memuat diagnosa, resep, dan order lab). @return HasOne<Pemeriksaan, $this> */
    public function pemeriksaan(): HasOne
    {
        return $this->hasOne(Pemeriksaan::class);
    }

    /** @return HasOne<Pembayaran, $this> */
    public function pembayaran(): HasOne
    {
        return $this->hasOne(Pembayaran::class)->whereNull('batal_at');
    }

    /** @return HasMany<BpjsPengiriman, $this> */
    public function pengirimanBpjs(): HasMany
    {
        return $this->hasMany(BpjsPengiriman::class);
    }

    /** @return BelongsTo<Pasien, $this> */
    public function pasien(): BelongsTo
    {
        return $this->belongsTo(Pasien::class);
    }

    /** @return BelongsTo<Poli, $this> */
    public function poli(): BelongsTo
    {
        return $this->belongsTo(Poli::class);
    }

    /** @return BelongsTo<Nakes, $this> */
    public function nakes(): BelongsTo
    {
        return $this->belongsTo(Nakes::class);
    }

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d', 'tahap' => TahapKunjungan::class, 'dipanggil_at' => 'datetime', 'dipanggil_loket_at' => 'datetime'];
    }
}
