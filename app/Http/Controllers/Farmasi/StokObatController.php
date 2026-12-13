<?php

namespace App\Http\Controllers\Farmasi;

use App\Http\Controllers\Controller;
use App\Models\Gudang;
use App\Models\GudangBatch;
use App\Models\GudangItem;
use App\Models\Obat;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/** Stok satu obat di setiap gudang, dirinci per batch; bisa dicari dan disaring menurut kedaluwarsa. */
class StokObatController extends Controller
{
    /** Batas "segera kedaluwarsa" dalam hari (3 bulan). */
    public const HARI_SEGERA = 90;

    public function __invoke(Request $request, string $id): View
    {
        $obat = Obat::findOrFail($id);
        $q = $request->string('q')->trim()->toString();
        $ed = in_array($request->query('ed'), ['segera', 'lewat'], true) ? $request->query('ed') : '';
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $item = GudangItem::query()->where('obat_id', $obat->id)->pluck('stok', 'gudang_id');
        $batch = GudangBatch::query()->where('obat_id', $obat->id)->where('stok', '>', 0)->get();
        $gudang = Gudang::query()->where(fn ($w) => $w->where('arsip', false)->orWhereIn('id', $item->keys()))->orderBy('nama')->get();
        $pilih = $request->string('gudang')->toString();
        $pilih = $gudang->contains('id', $pilih) ? $pilih : '';

        $ringkas = $gudang->map(fn (Gudang $g) => ['gudang' => $g, 'total' => (int) ($item[$g->id] ?? 0)]);

        // Satu baris per batch; selisih total dengan jumlah batch menjadi baris "tanpa batch".
        $baris = collect();
        foreach ($gudang as $g) {
            $punya = $batch->where('gudang_id', $g->id);
            foreach ($punya as $b) {
                $baris->push(['gudang' => $g, 'batch' => $b->batch, 'kadaluarsa' => $b->kadaluarsa, 'stok' => (int) $b->stok]);
            }
            $tanpa = (int) ($item[$g->id] ?? 0) - (int) $punya->sum('stok');
            $tanpa > 0 && $baris->push(['gudang' => $g, 'batch' => '', 'kadaluarsa' => null, 'stok' => $tanpa]);
        }

        $sisa = $baris
            ->when($pilih !== '', fn ($c) => $c->where('gudang.id', $pilih))
            ->when($q !== '', fn ($c) => $c->filter(fn (array $r) => $r['batch'] !== '' && mb_stripos($r['batch'], $q) !== false))
            ->when($ed !== '', fn ($c) => $c->filter(function (array $r) use ($ed): bool {
                if (! $r['kadaluarsa']) {
                    return false;
                }
                $hari = (int) today()->diffInDays($r['kadaluarsa'], false);

                return $ed === 'lewat' ? $hari < 0 : ($hari >= 0 && $hari <= self::HARI_SEGERA);
            }))
            ->sortBy([fn ($a, $b) => strcmp($a['gudang']->nama, $b['gudang']->nama), fn ($a, $b) => ($a['kadaluarsa']?->timestamp ?? PHP_INT_MAX) <=> ($b['kadaluarsa']?->timestamp ?? PHP_INT_MAX), fn ($a, $b) => strcmp($a['batch'], $b['batch'])])
            ->values();

        $halaman = LengthAwarePaginator::resolveCurrentPage();
        $daftar = new LengthAwarePaginator($sisa->forPage($halaman, $ukuran)->values(), $sisa->count(), $ukuran, $halaman, ['path' => $request->url(), 'query' => $request->query()]);

        return view('farmasi.stok', [
            'obat' => $obat, 'ringkas' => $ringkas, 'total' => $ringkas->sum('total'), 'daftar' => $daftar, 'gudang' => $gudang,
            'q' => $q, 'ed' => $ed, 'pilih' => $pilih, 'ukuran' => $ukuran, 'jumlahSegera' => $batch->filter(fn ($b) => $b->kadaluarsa && today()->diffInDays($b->kadaluarsa, false) >= 0 && today()->diffInDays($b->kadaluarsa, false) <= self::HARI_SEGERA)->count(),
        ]);
    }
}
