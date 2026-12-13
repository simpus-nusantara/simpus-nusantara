<?php

namespace App\Http\Controllers\Farmasi;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\GudangBatch;
use App\Models\Mutasi;
use App\Models\MutasiItem;
use App\Models\NomorUrut;
use App\Models\Obat;
use App\Support\StokGudang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Mutasi barang antargudang: stok dipindah per batch, tanggal kedaluwarsa ikut terbawa. */
class MutasiController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $daftar = Mutasi::query()->with('asal', 'tujuan')->withCount('item')
            ->when($q !== '', fn ($query) => $query->where('nomor', 'like', $pola))
            ->when($dari, fn ($query) => $query->whereDate('tanggal', '>=', $dari))
            ->when($sampai, fn ($query) => $query->whereDate('tanggal', '<=', $sampai))
            ->orderByDesc('tanggal')->orderByDesc('nomor')
            ->paginate($ukuran)->withQueryString();

        return view('farmasi.mutasi.index', ['daftar' => $daftar, 'q' => $q, 'ukuran' => $ukuran, 'dari' => $dari, 'sampai' => $sampai]);
    }

    public function create(): View
    {
        return view('farmasi.mutasi.form', [
            'gudang' => Gudang::query()->where('arsip', false)->orderBy('nama')->get(['id', 'nama']),
            'obat' => Obat::query()->orderBy('nama')->get()
                ->map(fn (Obat $o) => ['id' => $o->id, 'nama' => "{$o->kode} — {$o->nama}", 'besar' => $o->satuan_besar, 'kecil' => $o->satuan_kecil, 'isi' => max(1, (int) $o->isi)])->values(),
            'stok' => StokGudang::rincian(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $puskesmas = Context::get('puskesmas_id');
        $gudang = Rule::exists('gudang', 'id')->where('puskesmas_id', $puskesmas)->where('arsip', false);
        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'gudang_asal_id' => ['required', $gudang],
            'gudang_tujuan_id' => ['required', $gudang, 'different:gudang_asal_id'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'item' => ['required', 'array', 'min:1', 'max:100'],
            'item.*.obat_id' => ['required', Rule::exists('obat', 'id')->where('puskesmas_id', $puskesmas)],
            'item.*.batch' => ['nullable', 'string', 'max:50'],
            'item.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000000'],
            'item.*.satuan' => ['required', Rule::in(['besar', 'kecil'])],
        ], [
            'required' => ':Attribute wajib diisi.',
            'item.required' => 'Tambahkan sedikitnya satu barang.',
            'item.min' => 'Tambahkan sedikitnya satu barang.',
            'gudang_tujuan_id.different' => 'Gudang tujuan harus berbeda dari gudang asal.',
            'tanggal.before_or_equal' => 'Tanggal mutasi tidak boleh di masa depan.',
            'item.*.jumlah.min' => 'Jumlah minimal 1.',
        ], ['tanggal' => 'tanggal mutasi', 'gudang_asal_id' => 'gudang asal', 'gudang_tujuan_id' => 'gudang tujuan']);

        $obat = Obat::query()->whereKey(collect($data['item'])->pluck('obat_id'))->get()->keyBy('id');

        $mutasi = DB::transaction(function () use ($data, $obat): Mutasi {
            $nomor = sprintf('MT-%s-%04d', now()->format('Y'), NomorUrut::ambil('mutasi'.now()->format('Y')));
            $header = Mutasi::create([...collect($data)->except('item')->all(), 'nomor' => $nomor, 'user_id' => auth()->id()]);

            foreach ($data['item'] as $i => $baris) {
                $o = $obat[$baris['obat_id']];
                $batch = (string) ($baris['batch'] ?? '');
                $kecil = $baris['satuan'] === 'besar' ? $baris['jumlah'] * max(1, (int) $o->isi) : $baris['jumlah'];
                // Tanggal kedaluwarsa diambil dari batch di gudang asal, bukan dari kiriman.
                $kadaluarsa = $batch === '' ? null : GudangBatch::query()->where('gudang_id', $data['gudang_asal_id'])->where('obat_id', $o->id)->where('batch', $batch)->first()?->kadaluarsa?->toDateString();

                if (! StokGudang::keluar($data['gudang_asal_id'], $o->id, $kecil, $batch)) {
                    throw ValidationException::withMessages(["item.$i.jumlah" => "Stok {$o->nama}".($batch !== '' ? " batch {$batch}" : ' tanpa batch').' di gudang asal tidak cukup (baris '.($i + 1).').']);
                }

                StokGudang::masuk($data['gudang_tujuan_id'], $o->id, $kecil, $batch, $kadaluarsa);
                MutasiItem::create(['mutasi_id' => $header->id, 'obat_id' => $o->id, 'batch' => $batch, 'kadaluarsa' => $kadaluarsa, 'jumlah' => $baris['jumlah'], 'satuan' => $baris['satuan'], 'jumlah_kecil' => $kecil]);
            }

            AuditLog::catat('mutasi_barang', 'Mutasi', $header->nomor, detail: ['asal' => $header->gudang_asal_id, 'tujuan' => $header->gudang_tujuan_id, 'item' => count($data['item'])]);

            return $header;
        });

        return redirect()->route('farmasi.mutasi.show', $mutasi->id)->with('status', "Mutasi {$mutasi->nomor} disimpan. Stok kedua gudang diperbarui.");
    }

    public function show(string $id): View
    {
        return view('farmasi.mutasi.show', ['m' => Mutasi::with('asal', 'tujuan', 'user', 'item.obat')->findOrFail($id)]);
    }

    private function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) && strtotime($nilai) !== false ? $nilai : null;
    }
}
