<?php

namespace App\Http\Controllers\Farmasi;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\NomorUrut;
use App\Models\Obat;
use App\Models\Opname;
use App\Models\OpnameItem;
use App\Support\StokGudang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Stock opname: hasil hitung fisik per batch menggantikan stok sistem; selisih tercatat. */
class OpnameController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $daftar = Opname::query()->with('gudang')->withCount('item')
            ->withSum('item as total_selisih', 'selisih')
            ->when($q !== '', fn ($query) => $query->where('nomor', 'like', $pola))
            ->when($dari, fn ($query) => $query->whereDate('tanggal', '>=', $dari))
            ->when($sampai, fn ($query) => $query->whereDate('tanggal', '<=', $sampai))
            ->orderByDesc('tanggal')->orderByDesc('nomor')
            ->paginate($ukuran)->withQueryString();

        return view('farmasi.opname.index', ['daftar' => $daftar, 'q' => $q, 'ukuran' => $ukuran, 'dari' => $dari, 'sampai' => $sampai]);
    }

    public function create(): View
    {
        return view('farmasi.opname.form', [
            'gudang' => Gudang::query()->where('arsip', false)->orderBy('nama')->get(['id', 'nama']),
            'obat' => Obat::query()->orderBy('nama')->get()
                ->map(fn (Obat $o) => ['id' => $o->id, 'nama' => "{$o->kode} — {$o->nama}", 'kecil' => $o->satuan_kecil])->values(),
            'stok' => StokGudang::rincian(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $puskesmas = Context::get('puskesmas_id');
        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'gudang_id' => ['required', Rule::exists('gudang', 'id')->where('puskesmas_id', $puskesmas)->where('arsip', false)],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'item' => ['required', 'array', 'min:1', 'max:2000'],
            'item.*.obat_id' => ['required', Rule::exists('obat', 'id')->where('puskesmas_id', $puskesmas)],
            'item.*.batch' => ['nullable', 'string', 'max:50'],
            'item.*.kadaluarsa' => ['nullable', 'date'],
            'item.*.fisik' => ['required', 'integer', 'min:0', 'max:100000000'],
            'item.*.keterangan' => ['nullable', 'string', 'max:200'],
        ], [
            'required' => ':Attribute wajib diisi.',
            'item.required' => 'Tidak ada barang yang dihitung.',
            'item.*.fisik.required' => 'Stok fisik wajib diisi untuk setiap baris.',
            'item.*.fisik.min' => 'Stok fisik tidak boleh negatif.',
            'tanggal.before_or_equal' => 'Tanggal opname tidak boleh di masa depan.',
        ], ['tanggal' => 'tanggal opname', 'gudang_id' => 'gudang']);

        // Baris dengan obat dan batch yang sama digabung agar tidak saling menimpa.
        $dobel = collect($data['item'])->map(fn ($b) => $b['obat_id'].'|'.($b['batch'] ?? ''))->duplicates();
        if ($dobel->isNotEmpty()) {
            return back()->withInput()->with('galat', 'Ada barang dengan batch yang sama pada lebih dari satu baris. Gabungkan jadi satu baris.');
        }

        $opname = DB::transaction(function () use ($data): Opname {
            $nomor = sprintf('SO-%s-%04d', now()->format('Y'), NomorUrut::ambil('opname'.now()->format('Y')));
            $header = Opname::create([...collect($data)->except('item')->all(), 'nomor' => $nomor, 'user_id' => auth()->id()]);
            $berubah = 0;

            foreach ($data['item'] as $baris) {
                $batch = (string) ($baris['batch'] ?? '');
                $kadaluarsa = $baris['kadaluarsa'] ?? null;
                $sistem = StokGudang::sesuaikan($data['gudang_id'], $baris['obat_id'], $batch, $kadaluarsa, (int) $baris['fisik']);
                $selisih = (int) $baris['fisik'] - $sistem;
                $berubah += $selisih !== 0 ? 1 : 0;

                OpnameItem::create([
                    'opname_id' => $header->id, 'obat_id' => $baris['obat_id'], 'batch' => $batch, 'kadaluarsa' => $kadaluarsa,
                    'stok_sistem' => $sistem, 'stok_fisik' => (int) $baris['fisik'], 'selisih' => $selisih, 'keterangan' => $baris['keterangan'] ?? null,
                ]);
            }

            AuditLog::catat('stock_opname', 'Opname', $header->nomor, detail: ['gudang' => $header->gudang_id, 'item' => count($data['item']), 'berselisih' => $berubah]);

            return $header;
        });

        return redirect()->route('farmasi.opname.show', $opname->id)->with('status', "Stock opname {$opname->nomor} disimpan. Stok gudang disesuaikan dengan hasil hitung.");
    }

    public function show(string $id): View
    {
        return view('farmasi.opname.show', ['o' => Opname::with('gudang', 'user', 'item.obat')->findOrFail($id)]);
    }

    private function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) && strtotime($nilai) !== false ? $nilai : null;
    }
}
