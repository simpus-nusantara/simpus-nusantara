<?php

namespace App\Models;

use App\Enums\TahapKunjungan;
use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('pemeriksaan')]
#[Fillable(['kunjungan_id', 'pasien_id', 'keluhan_utama', 'diagnosa', 'tindakan', 'resep', 'lab_order', 'terkunci', 'obat_diserahkan_at', 'petugas_farmasi_id', 'status_pulang', 'pemberi_layanan_id', 'prognosa', 'catatan_prognosa', 'masuk_at', 'pulang_at', 'rencana_kontrol', 'alergi_makan', 'alergi_udara', 'alergi_obat', 'rujukan_pcare'])]
class Pemeriksaan extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public const STATUS_PULANG = ['Berobat Jalan', 'Rujuk Vertikal', 'Rujuk Horizontal', 'Rujuk Atas Permintaan (APS)', 'Meninggal'];

    public const PROGNOSA = ['Sanam (Sembuh)', 'Bonam (Baik)', 'Malam (Buruk/Jelek)', 'Dubia ad Sanam (Tidak tentu/Ragu-ragu, Sembuh)', 'Dubia ad Bonam (Tidak tentu/Ragu-ragu, Baik)', 'Dubia ad Malam (Tidak tentu/Ragu-ragu, Buruk/Jelek)'];

    protected function casts(): array
    {
        return ['diagnosa' => 'array', 'tindakan' => 'array', 'resep' => 'array', 'lab_order' => 'array', 'terkunci' => 'boolean', 'obat_diserahkan_at' => 'datetime', 'masuk_at' => 'datetime', 'pulang_at' => 'datetime', 'rencana_kontrol' => 'boolean', 'rujukan_pcare' => 'array'];
    }

    /**
     * Rincian tagihan: tindakan (tarif x jumlah) dan tindakan lab yang diorder. Obat belum ditarif.
     *
     * @return list<array{jenis: string, nama: string, qty: int, tarif: int, subtotal: int}>
     */
    public function rincianTagihan(): array
    {
        $baris = collect($this->getAttribute('tindakan') ?? [])->map(fn (array $t) => [
            'jenis' => 'Tindakan', 'nama' => (string) ($t['nama'] ?? '—'), 'qty' => (int) ($t['qty'] ?? 1), 'tarif' => (int) ($t['tarif'] ?? 0),
        ]);
        $lab = collect($this->getAttribute('lab_order') ?? []);
        $tarifLab = $lab->isEmpty() ? collect() : LabTindakan::query()->whereIn('kode', $lab->pluck('kode')->filter()->unique()->all())->pluck('tarif', 'kode');
        $baris = $baris->concat($lab->map(fn (array $l) => ['jenis' => 'Laboratorium', 'nama' => (string) $l['nama'], 'qty' => 1, 'tarif' => (int) ($tarifLab[$l['kode'] ?? ''] ?? 0)]));

        return $baris->map(fn (array $b) => [...$b, 'subtotal' => $b['tarif'] * $b['qty']])->values()->all();
    }

    /** Nilai tagihan: jumlah seluruh rincian. */
    public function tagihan(): int
    {
        return (int) array_sum(array_column($this->rincianTagihan(), 'subtotal'));
    }

    /** Tahap setelah pelayanan (dan farmasi) selesai: kasir hanya bila penjamin Umum dan ada tagihan, selain itu langsung selesai. */
    public function tahapSetelahLayanan(string $jaminan): TahapKunjungan
    {
        return $jaminan === 'Umum' && $this->tagihan() > 0 ? TahapKunjungan::Kasir : TahapKunjungan::Selesai;
    }

    /** @return BelongsTo<Kunjungan, $this> */
    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    /** @return BelongsTo<Nakes, $this> */
    public function pemberiLayanan(): BelongsTo
    {
        return $this->belongsTo(Nakes::class, 'pemberi_layanan_id');
    }

    /** @return BelongsTo<Nakes, $this> */
    public function petugasFarmasi(): BelongsTo
    {
        return $this->belongsTo(Nakes::class, 'petugas_farmasi_id');
    }
}
