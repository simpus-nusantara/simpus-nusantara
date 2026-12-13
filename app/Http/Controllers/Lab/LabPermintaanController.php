<?php

namespace App\Http\Controllers\Lab;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Jobs\KirimSatuSehatJob;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\LabKatalogParameter;
use App\Models\LabTindakan;
use App\Models\Nakes;
use App\Models\Pemeriksaan;
use App\Models\Wilayah;
use App\Support\NilaiRujukan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Permintaan lab dari dokter dan pengisian hasil per parameter. */
class LabPermintaanController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        // Alamat lama master (modul/lab?tab=katalog) dialihkan ke halaman master.
        if (in_array($request->query('tab'), ['katalog', 'digunakan'], true)) {
            return redirect()->route('lab.master', $request->query());
        }

        $hariIni = now($request->user()?->puskesmas->zona_waktu)->toDateString();
        $tanggal = fn (string $n) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->string($n)->toString()) ? $request->string($n)->toString() : $hariIni;
        [$dari, $sampai] = [$tanggal('dari'), $tanggal('sampai')];
        $q = $request->string('q')->trim()->toString();
        $tab = $request->query('tab') === 'selesai' ? 'selesai' : 'menunggu';
        $ukuran = in_array($request->integer('ukuran'), [10, 25, 50, 100], true) ? $request->integer('ukuran') : 25;

        // Permintaan lab = kunjungan ke unit Laboratorium; isinya (pemeriksaan) ada pada pemeriksaan dokter yang mengorder.
        $semua = Kunjungan::query()
            ->with('pasien', 'poli', 'nakes', 'registrasi', 'perujuk.poli')
            ->whereNotNull('lab_permintaan')
            ->where('tahap', '!=', TahapKunjungan::Batal)
            ->whereBetween('tanggal', [$dari, $sampai])
            ->when($q !== '', fn ($w) => $w->where(fn ($c) => $c
                ->where('no_antrean', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhereHas('registrasi', fn ($r) => $r->where('no_registrasi', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->orWhereHas('pasien', fn ($p) => $p->cari($q))))
            ->latest()->limit(1000)->get();

        $asal = Pemeriksaan::query()->whereIn('kunjungan_id', $semua->pluck('rujukan_dari_id')->filter())->get()->keyBy('kunjungan_id');
        $semua->each(function (Kunjungan $k) use ($asal): void {
            $item = $this->itemPermintaan($asal->get($k->getAttribute('rujukan_dari_id')), (int) $k->getAttribute('lab_permintaan'));
            $k->setAttribute('item', $item);
            $k->setAttribute('jumlah_tes', count($item));
            $k->setAttribute('tes_selesai', collect($item)->where('status', 'Selesai')->count());
        });

        $selesai = $semua->filter(fn (Kunjungan $k) => $k->tahap === TahapKunjungan::Selesai);
        $menunggu = $semua->diff($selesai);
        $tampil = $tab === 'selesai' ? $selesai : $menunggu;
        $halaman = max(1, $request->integer('page', 1));

        return view('lab.permintaan', [
            'tab' => $tab,
            'daftar' => new LengthAwarePaginator($tampil->forPage($halaman, $ukuran)->values(), $tampil->count(), $ukuran, $halaman, ['path' => $request->url(), 'query' => $request->query()]),
            'jumlah' => ['menunggu' => $menunggu->count(), 'selesai' => $selesai->count()],
            'dari' => $dari,
            'sampai' => $sampai,
            'q' => $q,
            'ukuran' => $ukuran,
        ]);
    }

    /**
     * Pemeriksaan milik satu permintaan; kunci array = urutan asli pada order dokter (dipakai sebagai nama input).
     *
     * @return array<int, array<string, mixed>>
     */
    private function itemPermintaan(?Pemeriksaan $asal, int $nomor): array
    {
        return collect($asal?->lab_order ?? [])->filter(fn (array $l) => (int) ($l['permintaan'] ?? 1) === $nomor)->all();
    }

    /** @return array{0: Kunjungan, 1: Pemeriksaan} */
    private function muat(string $id, bool $kunci = false): array
    {
        $lab = Kunjungan::query()->with('pasien', 'poli', 'nakes', 'registrasi')->whereNotNull('lab_permintaan')->findOrFail($id);
        $pemeriksaan = Pemeriksaan::query()->when($kunci, fn ($w) => $w->lockForUpdate())->where('kunjungan_id', $lab->getAttribute('rujukan_dari_id'))->firstOrFail();

        return [$lab, $pemeriksaan];
    }

    /**
     * Pemeriksaan satu permintaan lengkap dengan parameter, hasil, dan penanda; kunci = urutan asli pada order dokter.
     *
     * @return array<int, array<string, mixed>>
     */
    private function susunTes(Pemeriksaan $pemeriksaan, Kunjungan $lab): array
    {
        $jk = $lab->pasien->jk;

        return collect($this->itemPermintaan($pemeriksaan, (int) $lab->getAttribute('lab_permintaan')))->map(function (array $item) use ($jk): array {
            $isi = $item['parameter'] ?? [];
            $param = collect($this->definisi($item))->map(function (array $d, int $j) use ($isi, $item, $jk): array {
                // Order lama (teks bebas) membawa hasilnya sebagai satu nilai.
                $hasil = $isi[$j]['hasil'] ?? (isset($item['parameter']) ? '' : ($item['hasil'] ?? ''));

                return [...$d, 'hasil' => (string) $hasil, 'tanda' => NilaiRujukan::tandai($d['rujukan'] ?? null, $hasil, $jk)];
            })->all();

            return [...$item, 'parameter' => $param];
        })->all();
    }

    public function edit(string $id): View|RedirectResponse
    {
        [$lab, $pemeriksaan] = $this->muat($id);
        $tes = $this->susunTes($pemeriksaan, $lab);

        if (! $tes) {
            return redirect()->route('modul.lab')->with('galat', 'Permintaan ini tidak punya pemeriksaan lab.');
        }

        return view('lab.hasil', ['lab' => $lab, 'kunjungan' => $pemeriksaan->kunjungan()->with('poli', 'nakes', 'registrasi')->first(), 'pasien' => $lab->pasien, 'tes' => $tes, 'nomor' => (int) $lab->getAttribute('lab_permintaan')]);
    }

    /** Lembar hasil lab siap cetak: kop puskesmas, data pasien, dokter pengorder, hasil, dan petugas yang memberikan hasil. */
    public function cetak(Request $request, string $id): View|RedirectResponse
    {
        [$lab, $pemeriksaan] = $this->muat($id);
        $tes = $this->susunTes($pemeriksaan, $lab);

        if (! $tes) {
            return redirect()->route('modul.lab')->with('galat', 'Permintaan ini tidak punya pemeriksaan lab.');
        }

        $puskesmas = $request->user()->puskesmas;

        return view('lab.cetak', [
            'lab' => $lab, 'pasien' => $lab->pasien, 'asal' => $pemeriksaan->kunjungan()->with('poli', 'nakes', 'registrasi')->first(), 'tes' => $tes,
            'nomor' => (int) $lab->getAttribute('lab_permintaan'), 'puskesmas' => $puskesmas, 'wilayah' => Wilayah::lengkap($puskesmas->wilayah_kode),
            'alamatPasien' => collect([$lab->pasien->alamat, Wilayah::lengkap($lab->pasien->wilayah_kode)])->filter()->implode(', '),
            'dicetak' => now($puskesmas->zona_waktu)->format('d M Y H:i'),
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $request->validate(['hasil' => ['nullable', 'array'], 'hasil.*' => ['nullable', 'array'], 'hasil.*.*' => ['nullable', 'string', 'max:100']], ['hasil.*.*.max' => 'Hasil maksimal 100 karakter.']);

        $ringkas = DB::transaction(function () use ($request, $id): array {
            [$lab, $pemeriksaan] = $this->muat($id, true);
            $lab = Kunjungan::lockForUpdate()->findOrFail($id)->setRelation('pasien', $lab->pasien);
            $jk = $lab->pasien->jk;
            $nomor = (int) $lab->getAttribute('lab_permintaan');
            $selesai = 0;
            $total = 0;

            $order = collect($pemeriksaan->lab_order ?? [])->map(function (array $item, int $i) use ($request, $jk, $nomor, &$selesai, &$total): array {
                // Pemeriksaan milik permintaan lain tidak disentuh.
                if ((int) ($item['permintaan'] ?? 1) !== $nomor) {
                    return $item;
                }

                $total++;
                $param = collect($this->definisi($item))->map(function (array $d, int $j) use ($request, $i, $item, $jk): array {
                    $hasil = trim((string) $request->input("hasil.{$i}.{$j}", $item['parameter'][$j]['hasil'] ?? ''));

                    return [...$d, 'hasil' => $hasil, 'flag' => NilaiRujukan::tandai($d['rujukan'] ?? null, $hasil, $jk)];
                })->all();

                $terisi = collect($param)->filter(fn (array $p) => $p['hasil'] !== '')->count();
                // Petugas yang terakhir mengubah hasil pemeriksaan ini dicatat bersama waktunya.
                $berubah = $terisi > 0 && array_column($param, 'hasil') !== array_column($item['parameter'] ?? [], 'hasil');
                $petugasId = $berubah && $request->user()?->nama ? Nakes::query()->where('nama', $request->user()->nama)->value('id') : null;
                $petugas = $berubah ? ['petugas' => $request->user()?->nama, 'petugas_nakes_id' => $petugasId, 'waktu_hasil' => now($request->user()?->puskesmas->zona_waktu)->format('d M Y H:i')] : [];
                $lengkap = $terisi === count($param);
                $lengkap && $selesai++;

                return [
                    ...$item,
                    ...$petugas,
                    'parameter' => $param,
                    'status' => $lengkap ? 'Selesai' : 'Menunggu',
                    // Ringkasan untuk tampilan lama: satu parameter menampilkan nilainya, banyak parameter menampilkan kemajuan.
                    'hasil' => count($param) === 1 ? $param[0]['hasil'] : ($terisi ? "{$terisi}/".count($param).' parameter' : ''),
                    'satuan' => count($param) === 1 ? (string) ($param[0]['satuan'] ?? '') : '',
                ];
            })->all();

            $pemeriksaan->update(['lab_order' => $order]);

            // Kunjungan lab: selesai bila semua pemeriksaannya lengkap, sedang dikerjakan bila baru sebagian.
            $tahap = $selesai === $total ? TahapKunjungan::Selesai : (collect($order)->contains(fn (array $l) => (int) ($l['permintaan'] ?? 1) === $nomor && ! empty($l['petugas'])) ? TahapKunjungan::Diperiksa : $lab->tahap);
            $lab->update(['tahap' => $tahap]);
            AuditLog::catat('ubah', 'Hasil Lab', (string) $lab->getKey(), detail: ['tes' => $total, 'selesai' => $selesai]);
            if ($selesai > 0) {
                KirimSatuSehatJob::jadwalkan($lab);
            }

            return [$total, $selesai];
        });

        return redirect()->route('lab.hasil', $id)->with('status', "Hasil lab tersimpan: {$ringkas[1]} dari {$ringkas[0]} pemeriksaan selesai.");
    }

    /**
     * Parameter yang diisi untuk satu order: salinan yang sudah tersimpan, atau dari katalog, atau satu isian bebas.
     *
     * @param  array<string, mixed>  $item
     * @return list<array{nama: string, satuan: string|null, rujukan: string|null}>
     */
    private function definisi(array $item): array
    {
        if (! empty($item['parameter'])) {
            return array_map(fn (array $p) => ['nama' => $p['nama'], 'satuan' => $p['satuan'] ?? null, 'rujukan' => $p['rujukan'] ?? null], $item['parameter']);
        }

        $katalog = ! empty($item['kode']) ? LabTindakan::query()->where('kode', $item['kode'])->value('katalog_kode') : null;
        $param = $katalog ? LabKatalogParameter::query()->where('katalog_kode', $katalog)->orderBy('urut')->get(['nama', 'satuan', 'rujukan'])
            ->map(fn (LabKatalogParameter $p) => ['nama' => $p->nama, 'satuan' => $p->satuan, 'rujukan' => $p->rujukan])->all() : [];

        return $param ?: [['nama' => $item['nama'], 'satuan' => ($item['satuan'] ?? null) ?: null, 'rujukan' => null]];
    }
}
