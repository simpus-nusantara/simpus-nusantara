<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $jenis
 * @property string $nomor
 * @property array<string, mixed> $isi
 * @property Nakes $nakes
 * @property Carbon $created_at
 */
#[Table('surat')]
#[Fillable(['kunjungan_id', 'nakes_id', 'jenis', 'nomor', 'isi'])]
class Surat extends Model
{
    use BelongsToPuskesmas, HasUuids, SoftDeletes;

    /** jenis => [judul, kode nomor surat] */
    public const JENIS = ['sehat' => ['Surat Keterangan Sehat', 'SKSH'], 'sakit' => ['Surat Keterangan Sakit', 'SKS']];

    public const BUTA_WARNA = ['Tidak buta warna', 'Buta warna parsial', 'Buta warna total'];

    /** @return BelongsTo<Nakes, $this> */
    public function nakes(): BelongsTo
    {
        return $this->belongsTo(Nakes::class);
    }

    /**
     * Baris pada daftar surat di halaman pemeriksaan.
     *
     * @return array<string, mixed>
     */
    public function baris(string $zona): array
    {
        return [
            'id' => (string) $this->getKey(),
            'jenis' => $this->jenis,
            'judul' => self::JENIS[$this->jenis][0],
            'nomor' => $this->nomor,
            'ringkas' => $this->jenis === 'sakit' ? "Istirahat {$this->isi['hari']} hari mulai ".Carbon::parse($this->isi['mulai'])->format('d-m-Y') : "{$this->isi['hasil']} — {$this->isi['keperluan']}",
            'dokter' => $this->nakes->nama,
            'tanggal' => $this->created_at->timezone($zona)->format('d-m-Y'),
            'nakes_id' => (string) $this->getAttribute('nakes_id'),
            'isi' => $this->isi,
            'url' => route('pemeriksaan.surat.ubah', [$this->getAttribute('kunjungan_id'), $this->getKey()]),
            'cetak' => route('pemeriksaan.surat.cetak', [$this->getAttribute('kunjungan_id'), $this->getKey()]),
        ];
    }

    protected function casts(): array
    {
        return ['isi' => 'array'];
    }
}
