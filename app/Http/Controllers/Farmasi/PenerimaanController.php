<?php

namespace App\Http\Controllers\Farmasi;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\NomorUrut;
use App\Models\Obat;
use App\Models\Penerimaan;
use App\Models\PenerimaanItem;
use App\Support\StokGudang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Penerimaan barang (pembelian, hibah, dan sebab lain): mencatat batch dan menambah stok gudang. */
class PenerimaanController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $jenis = $request->string('jenis')->toString();
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $daftar = Penerimaan::query()->with('gudang')->withCount('item')
            ->when(isset(Penerimaan::JENIS[$jenis]), fn ($query) => $query->where('jenis', $jenis))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('nomor', 'like', $pola)->orWhere('sumber', 'like', $pola)->orWhere('no_dokumen', 'like', $pola)))
            ->when($dari, fn ($query) => $query->whereDate('tanggal', '>=', $dari))
            ->when($sampai, fn ($query) => $query->whereDate('tanggal', '<=', $sampai))
            ->orderByDesc('tanggal')->orderByDesc('nomor')
            ->paginate($ukuran)->withQueryString();

        return view('farmasi.penerimaan.index', ['daftar' => $daftar, 'q' => $q, 'jenis' => $jenis, 'ukuran' => $ukuran, 'dari' => $dari, 'sampai' => $sampai]);
    }

    public function create(): View
    {
        return view('farmasi.penerimaan.form', [
            'gudang' => Gudang::query()->where('arsip', false)->orderBy('nama')->get(['id', 'nama']),
            'obat' => Obat::query()->where('arsip', false)->orderBy('nama')->get()
                ->map(fn (Obat $o) => ['id' => $o->id, 'nama' => "{$o->kode} — {$o->nama}", 'tipe' => $o->tipe, 'besar' => $o->satuan_besar, 'kecil' => $o->satuan_kecil, 'isi' => (int) $o->isi])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $puskesmas = Context::get('puskesmas_id');
        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'jenis' => ['required', Rule::in(array_keys(Penerimaan::JENIS))],
            'gudang_id' => ['required', Rule::exists('gudang', 'id')->where('puskesmas_id', $puskesmas)->where('arsip', false)],
            'sumber' => ['nullable', 'string', 'max:150'],
            'no_dokumen' => ['nullable', 'string', 'max:80'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'item' => ['required', 'array', 'min:1', 'max:100'],
            'item.*.obat_id' => ['required', Rule::exists('obat', 'id')->where('puskesmas_id', $puskesmas)->where('arsip', false)],
            'item.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000000'],
            'item.*.satuan' => ['required', Rule::in(['besar', 'kecil'])],
            'item.*.batch' => ['nullable', 'string', 'max:50'],
            'item.*.kadaluarsa' => ['nullable', 'date', 'after:today'],
            'item.*.harga' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ], [
            'required' => ':Attribute wajib diisi.',
            'item.required' => 'Tambahkan sedikitnya satu barang.',
            'item.min' => 'Tambahkan sedikitnya satu barang.',
            'tanggal.before_or_equal' => 'Tanggal terima tidak boleh di masa depan.',
            'item.*.kadaluarsa.after' => 'Barang yang sudah kedaluwarsa tidak boleh diterima.',
            'item.*.jumlah.min' => 'Jumlah minimal 1.',
        ], ['tanggal' => 'tanggal terima', 'jenis' => 'jenis penerimaan', 'gudang_id' => 'gudang']);

        $obat = Obat::query()->whereKey(collect($data['item'])->pluck('obat_id'))->get()->keyBy('id');

        // Obat wajib punya batch dan tanggal kedaluwarsa; BHP boleh tanpa keduanya.
        $galat = [];
        foreach ($data['item'] as $i => $baris) {
            if ($obat[$baris['obat_id']]->tipe === 'Obat') {
                empty($baris['batch'] ?? null) && $galat["item.$i.batch"] = 'Nomor batch wajib diisi untuk obat (baris '.($i + 1).').';
                empty($baris['kadaluarsa'] ?? null) && $galat["item.$i.kadaluarsa"] = 'Tanggal kedaluwarsa wajib diisi untuk obat (baris '.($i + 1).').';
            }
        }
        $galat && throw ValidationException::withMessages($galat);

        $penerimaan = DB::transaction(function () use ($data, $obat): Penerimaan {
            $nomor = sprintf('PB-%s-%04d', now()->format('Y'), NomorUrut::ambil('penerimaan'.now()->format('Y')));
            $header = Penerimaan::create([...collect($data)->except('item')->all(), 'nomor' => $nomor, 'user_id' => auth()->id()]);

            foreach ($data['item'] as $baris) {
                $o = $obat[$baris['obat_id']];
                $kecil = $baris['satuan'] === 'besar' ? $baris['jumlah'] * max(1, (int) $o->isi) : $baris['jumlah'];

                PenerimaanItem::create([
                    'penerimaan_id' => $header->id, 'obat_id' => $o->id, 'jumlah' => $baris['jumlah'], 'satuan' => $baris['satuan'], 'jumlah_kecil' => $kecil,
                    'batch' => $baris['batch'] ?? null, 'kadaluarsa' => $baris['kadaluarsa'] ?? null, 'harga' => $baris['harga'] ?? null,
                ]);

                StokGudang::masuk($data['gudang_id'], $o->id, $kecil, $baris['batch'] ?? null, $baris['kadaluarsa'] ?? null);
            }

            AuditLog::catat('terima_barang', 'Penerimaan', $header->nomor, detail: ['jenis' => $header->jenis, 'gudang' => $header->gudang_id, 'item' => count($data['item'])]);

            return $header;
        });

        return redirect()->route('farmasi.penerimaan.show', $penerimaan->id)->with('status', "Penerimaan {$penerimaan->nomor} disimpan. Stok gudang bertambah.");
    }

    public function show(string $id): View
    {
        return view('farmasi.penerimaan.show', ['p' => Penerimaan::with('gudang', 'user', 'item.obat')->findOrFail($id)]);
    }

    private function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) && strtotime($nilai) !== false ? $nilai : null;
    }
}
