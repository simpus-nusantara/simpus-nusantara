<?php

namespace App\Support;

use App\Models\GudangBatch;
use App\Models\GudangItem;

/**
 * Satu-satunya pintu perubahan stok gudang (satuan terkecil). Panggil di dalam transaksi.
 * gudang_item.stok adalah total; gudang_batch merinci per batch. Selisihnya adalah stok tanpa batch.
 */
class StokGudang
{
    public static function masuk(string $gudang, string $obat, int $jumlah, ?string $batch = null, ?string $kadaluarsa = null): void
    {
        self::baris($gudang, $obat)->increment('stok', $jumlah);

        if ($batch !== null && $batch !== '') {
            GudangBatch::query()->firstOrCreate(['gudang_id' => $gudang, 'obat_id' => $obat, 'batch' => $batch], ['kadaluarsa' => $kadaluarsa, 'stok' => 0]);
            $b = self::kunciBatch($gudang, $obat, $batch);
            $b->increment('stok', $jumlah);
            // Batch yang sama dengan tanggal kedaluwarsa kosong dilengkapi bila penerimaan berikutnya mengisinya.
            ! $b->kadaluarsa && $kadaluarsa && $b->update(['kadaluarsa' => $kadaluarsa]);
        }
    }

    /**
     * Keluarkan dari batch tertentu ('' = stok tanpa batch). False bila stoknya tidak cukup (tidak ada yang berubah).
     */
    public static function keluar(string $gudang, string $obat, int $jumlah, string $batch = ''): bool
    {
        $total = self::baris($gudang, $obat);

        if ($batch === '') {
            $tanpa = (int) $total->stok - (int) GudangBatch::query()->where('gudang_id', $gudang)->where('obat_id', $obat)->sum('stok');

            if ($tanpa < $jumlah) {
                return false;
            }
        } else {
            $b = self::kunciBatch($gudang, $obat, $batch);

            if (! $b || $b->stok < $jumlah) {
                return false;
            }
            $b->decrement('stok', $jumlah);
        }

        $total->decrement('stok', $jumlah);

        return true;
    }

    /**
     * Keluarkan otomatis (penyerahan resep), batch yang paling cepat kedaluwarsa lebih dulu.
     * Stok tidak pernah di bawah nol. Mengembalikan true bila stok kurang dari yang diminta.
     */
    public static function keluarOtomatis(string $gudang, string $obat, int $jumlah): bool
    {
        $total = GudangItem::query()->where('gudang_id', $gudang)->where('obat_id', $obat)->lockForUpdate()->first();

        if (! $total) {
            return false;
        }

        $sisa = $jumlah;
        $batch = GudangBatch::query()->where('gudang_id', $gudang)->where('obat_id', $obat)->where('stok', '>', 0)
            ->orderByRaw('kadaluarsa is null')->orderBy('kadaluarsa')->lockForUpdate()->get();

        foreach ($batch as $b) {
            $ambil = min($sisa, (int) $b->stok);
            $b->decrement('stok', $ambil);
            $sisa -= $ambil;

            if ($sisa === 0) {
                break;
            }
        }

        $kurang = (int) $total->stok < $jumlah;
        $total->update(['stok' => max(0, (int) $total->stok - $jumlah)]);

        return $kurang;
    }

    /**
     * Samakan stok dengan hasil hitung fisik (stock opname). Mengembalikan stok sistem sebelum disesuaikan.
     * Batch '' berarti stok tanpa batch.
     */
    public static function sesuaikan(string $gudang, string $obat, string $batch, ?string $kadaluarsa, int $fisik): int
    {
        $total = self::baris($gudang, $obat);

        if ($batch === '') {
            $sistem = (int) $total->stok - (int) GudangBatch::query()->where('gudang_id', $gudang)->where('obat_id', $obat)->sum('stok');
        } else {
            GudangBatch::query()->firstOrCreate(['gudang_id' => $gudang, 'obat_id' => $obat, 'batch' => $batch], ['kadaluarsa' => $kadaluarsa, 'stok' => 0]);
            $b = self::kunciBatch($gudang, $obat, $batch);
            $sistem = (int) $b->stok;
            $b->update(['stok' => $fisik] + (! $b->kadaluarsa && $kadaluarsa ? ['kadaluarsa' => $kadaluarsa] : []));
        }

        $total->update(['stok' => (int) $total->stok + $fisik - $sistem]);

        return $sistem;
    }

    /**
     * Stok tersedia per batch untuk satu gudang: baris [obat_id, batch, kadaluarsa, stok]; batch '' = tanpa batch.
     *
     * @return list<array{obat_id: string, batch: string, kadaluarsa: ?string, stok: int}>
     */
    public static function rincian(): array
    {
        $batch = GudangBatch::query()->where('stok', '>', 0)->get();
        $hasil = [];

        foreach (GudangItem::query()->where('stok', '>', 0)->get() as $i) {
            $punya = $batch->where('gudang_id', $i->gudang_id)->where('obat_id', $i->obat_id);

            foreach ($punya as $b) {
                $hasil[] = ['gudang_id' => $i->gudang_id, 'obat_id' => $i->obat_id, 'batch' => $b->batch, 'kadaluarsa' => $b->kadaluarsa?->toDateString(), 'stok' => (int) $b->stok];
            }

            $tanpa = (int) $i->stok - (int) $punya->sum('stok');
            $tanpa > 0 && $hasil[] = ['gudang_id' => $i->gudang_id, 'obat_id' => $i->obat_id, 'batch' => '', 'kadaluarsa' => null, 'stok' => $tanpa];
        }

        return $hasil;
    }

    private static function baris(string $gudang, string $obat): GudangItem
    {
        GudangItem::query()->firstOrCreate(['gudang_id' => $gudang, 'obat_id' => $obat], ['stok' => 0]);

        return GudangItem::query()->where('gudang_id', $gudang)->where('obat_id', $obat)->lockForUpdate()->firstOrFail();
    }

    private static function kunciBatch(string $gudang, string $obat, string $batch): ?GudangBatch
    {
        return GudangBatch::query()->where('gudang_id', $gudang)->where('obat_id', $obat)->where('batch', $batch)->lockForUpdate()->first();
    }
}
