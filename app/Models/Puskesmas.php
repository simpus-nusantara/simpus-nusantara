<?php

namespace App\Models;

use Database\Factories\PuskesmasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('puskesmas')]
#[Fillable(['kode_registrasi', 'nama', 'zona_waktu', 'kode_bpjs', 'kode_faskes', 'alamat', 'wilayah_kode', 'telepon', 'email'])]
class Puskesmas extends Model
{
    /** @use HasFactory<PuskesmasFactory> */
    use HasFactory, HasUuids;

    /** Pilihan tempat suara panggilan antrean dibunyikan: nilai => label. */
    public const SUARA_PANGGILAN = [
        'layar' => 'Hanya di display antrean (TV)',
        'petugas' => 'Hanya di komputer yang memanggil',
        'keduanya' => 'Keduanya',
    ];

    public function suaraDiLayar(): bool
    {
        return $this->getAttribute('suara_panggilan') !== 'petugas';
    }

    public function suaraDiPetugas(): bool
    {
        return $this->getAttribute('suara_panggilan') !== 'layar';
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
