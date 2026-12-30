<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Enums\Modul;
use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Http\Requests\AsesmenRequest;
use App\Jobs\KirimPcareJob;
use App\Jobs\KirimSatuSehatJob;
use App\Models\Asesmen;
use App\Models\AturanPakai;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\LabTindakan;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\NomorUrut;
use App\Models\Obat;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\Surat;
use App\Models\Tarif;
use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Pemeriksaan dokter: keluhan utama, diagnosa ICD-10, tindakan, dan resep obat. */
class PemeriksaanController extends Controller
{
    private const TAHAP_AKTIF = [TahapKunjungan::Menunggu, TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa];

    /** @return Collection<int, Kunjungan> */
    private function antreanHariIni(): Collection
    {
        return Kunjungan::with('pasien', 'poli', 'nakes')
            ->whereDate('tanggal', today())
            ->whereNull('lab_permintaan')
            ->whereIn('tahap', array_map(fn (TahapKunjungan $t) => $t->value, self::TAHAP_AKTIF))
            ->orderBy('no_antrean')
            ->get();
    }

    public function index(): View
    {
        return view('pemeriksaan.index', ['daftar' => $this->antreanHariIni()]);
    }

    public function edit(string $id): View|RedirectResponse
    {
        $kunjungan = Kunjungan::with('pasien', 'poli', 'registrasi')->findOrFail($id);
        $pemeriksaan = Pemeriksaan::query()->where('kunjungan_id', $id)->first();

        if ($kunjungan->getAttribute('lab_permintaan')) {
            return redirect()->route('lab.hasil', $kunjungan->getKey());
        }

        if (! in_array($kunjungan->tahap, self::TAHAP_AKTIF, true) && ! $pemeriksaan) {
            return redirect()->route('modul.pemeriksaan')->with('galat', 'Kunjungan ini belum atau tidak lagi dalam tahap pemeriksaan.');
        }

        $pasien = $kunjungan->pasien;
        $vital = Asesmen::query()->where('registrasi_id', $kunjungan->getAttribute('registrasi_id'))->first()?->only(Asesmen::TTV);
        $vitalSebelumnya = null;

        // Belum ada TTV pada kunjungan ini: isi dari pemeriksaan TTV terakhir pasien.
        if ($vital === null) {
            $terakhir = Asesmen::query()->where('pasien_id', $pasien->getKey())->where('registrasi_id', '!=', $kunjungan->getAttribute('registrasi_id'))->latest()->first();
            $vital = $terakhir?->only(Asesmen::TTV) ?? [];
            $vitalSebelumnya = $terakhir?->getAttribute('created_at');
        }

        return view('pemeriksaan.form', [
            'kunjungan' => $kunjungan,
            'surat' => Surat::with('nakes')->where('kunjungan_id', $id)->oldest()->get()
                ->map(fn (Surat $s) => $s->baris($kunjungan->puskesmas?->zona_waktu ?? 'Asia/Jakarta'))->all(),
            'pasien' => $pasien,
            'alamat' => collect([$pasien->alamat, Wilayah::lengkap($pasien->wilayah_kode)])->filter()->implode(', '),
            'vital' => $vital,
            'vitalDariSebelumnya' => $vitalSebelumnya,
            'lama' => Registrasi::query()->where('pasien_id', $pasien->getKey())->where('id', '!=', $kunjungan->getAttribute('registrasi_id'))->exists(),
            'waktu' => [
                'datang' => $kunjungan->getAttribute('created_at'),
                'ttv' => Asesmen::query()->where('registrasi_id', $kunjungan->getAttribute('registrasi_id'))->value('created_at'),
                'periksa' => $pemeriksaan?->getAttribute('created_at'),
            ],
            'poliRujukan' => Poli::query()->where('arsip', false)->where('jenis', 'Pelayanan')->where('jenis_poli', 'Poli Sakit')->where('id', '!=', $kunjungan->getAttribute('poli_id'))->orderBy('nama')->get(['id', 'nama'])->toArray(),
            'jadwalRujukan' => NakesJadwal::query()->join('nakes', 'nakes.id', '=', 'nakes_jadwal.nakes_id')->where('nakes.arsip', false)
                ->orderBy('nakes.nama')->get(['nakes_jadwal.poli_id', 'nakes_jadwal.hari', 'nakes_jadwal.mulai', 'nakes_jadwal.selesai', 'nakes.id as nakes_id', 'nakes.nama'])->toArray(),
            'rujukanDari' => $kunjungan->perujuk()->with('poli', 'nakes')->first(),
            'rujukan' => $kunjungan->rujukanInternal()->with('poli', 'nakes')->orderBy('created_at')->get(),
            'dokterOrder' => $kunjungan->nakes?->nama ?? request()->user()?->nama ?? '',
            'labMaster' => LabTindakan::query()->where('arsip', false)->orderBy('kelompok')->orderBy('nama')->get(['kode', 'nama', 'kelompok'])
                ->map(fn (LabTindakan $l) => ['kode' => $l->getAttribute('kode'), 'nama' => $l->getAttribute('nama'), 'kelompok' => $l->getAttribute('kelompok')])->all(),
            'aturanPakai' => AturanPakai::daftar(),
            'nakes' => Nakes::query()->where('arsip', false)->orderBy('nama')->pluck('nama', 'id')->all(),
            'pulang' => [
                'status' => old('status_pulang', $pemeriksaan?->getAttribute('status_pulang') ?: 'Berobat Jalan'),
                'pemberi' => old('pemberi_layanan_id', $pemeriksaan?->getAttribute('pemberi_layanan_id') ?: $kunjungan->getAttribute('nakes_id')),
                'prognosa' => old('prognosa', $pemeriksaan?->getAttribute('prognosa') ?: Pemeriksaan::PROGNOSA[0]),
                'catatan' => old('catatan_prognosa', $pemeriksaan?->getAttribute('catatan_prognosa')),
                'masuk' => $this->waktu($pemeriksaan?->getAttribute('masuk_at') ?: ($kunjungan->dipanggil_at ?? $kunjungan->tanggal->copy()->setTimeFrom(now()))),
                'pulang' => $this->waktu($pemeriksaan?->getAttribute('pulang_at') ?: now()),
                'kontrol' => (bool) old('rencana_kontrol', $pemeriksaan?->getAttribute('rencana_kontrol')),
            ],
            'pulangTersimpan' => $pemeriksaan?->getAttribute('status_pulang'),
            'rujukanPcare' => (object) (old('rujukan') ?? $pemeriksaan?->getAttribute('rujukan_pcare') ?? []),
            'urlRujukan' => ['spesialis' => route('rujukan.spesialis'), 'sarana' => route('rujukan.sarana'), 'subspesialis' => route('rujukan.subspesialis', '__KODE__'), 'faskes' => route('rujukan.faskes')],
            'hariIni' => now($kunjungan->puskesmas?->zona_waktu ?? 'Asia/Jakarta')->toDateString(),
            'terkunci' => ($pemeriksaan && $pemeriksaan->getAttribute('terkunci')) || ! in_array($kunjungan->tahap, self::TAHAP_AKTIF, true),
            'awal' => [
                'keluhan' => old('keluhan_utama', $pemeriksaan ? $pemeriksaan->getAttribute('keluhan_utama') : $kunjungan->keluhan),
                'diagnosa' => old('diagnosa', $pemeriksaan ? $pemeriksaan->getAttribute('diagnosa') : []),
                'tindakan' => old('tindakan', $pemeriksaan ? $pemeriksaan->getAttribute('tindakan') : []),
                'resep' => old('resep', $pemeriksaan ? $pemeriksaan->getAttribute('resep') : []),
                'lab' => old('lab_order', $pemeriksaan ? $pemeriksaan->getAttribute('lab_order') : []),
            ],
            'tindakan' => Tarif::query()->where('arsip', false)->orderBy('nama')->get()
                ->map(fn (Tarif $t) => ['kode' => $t->getAttribute('kode'), 'nama' => $t->getAttribute('nama'), 'tarif' => $this->tarif($t)])->all(),
            'obat' => Obat::query()->where('arsip', false)->orderBy('nama')->get()
                ->map(fn (Obat $o) => ['id' => (string) $o->getKey(), 'kode' => $o->getAttribute('kode'), 'nama' => $o->getAttribute('nama'), 'sediaan' => $o->getAttribute('sediaan')])->all(),
        ]);
    }

    private function tarif(Tarif $t): int
    {
        return (int) $t->getAttribute('sarana') + (int) $t->getAttribute('pelayanan');
    }

    /**
     * Tanda vital boleh dikosongkan, tetapi bila salah satu diisi, yang wajib pada asesmen harus lengkap.
     *
     * @return array<string, array<int, mixed>>
     */
    private function aturanVital(): array
    {
        $wajib = ['suhu', 'kesadaran', 'tinggi_badan', 'berat_badan', 'sistole', 'diastole', 'respiratory_rate', 'heart_rate'];
        $aturan = array_diff_key((new AsesmenRequest)->rules(), ['keluhan' => 1, 'catatan' => 1]);

        foreach ($aturan as $nama => $rules) {
            $aturan[$nama] = in_array($nama, $wajib, true)
                ? ['required_with:'.implode(',', array_diff($wajib, [$nama])), ...array_diff($rules, ['required'])]
                : $rules;
        }

        return $aturan;
    }

    /** @return array{tgl: string, jam: string} */
    private function waktu(mixed $nilai): array
    {
        $w = Carbon::parse($nilai);

        return ['tgl' => $w->format('Y-m-d'), 'jam' => $w->format('H:i')];
    }

    /**
     * Susun diagnosa, tindakan, dan resep dari masukan, dengan nama dan tarif diambil dari master.
     *
     * @param  array<string, mixed>  $isi
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function rakit(array $isi): array
    {
        // Urutan masukan dipertahankan: diagnosa pertama selalu Primer, sisanya Sekunder.
        $kodeDiagnosa = array_values(array_unique(array_column($isi['diagnosa'] ?? [], 'kode')));
        $namaIcd = DB::table('icd10')->whereIn('kode', $kodeDiagnosa)->pluck('nama_id', 'kode');
        $diagnosa = [];
        foreach ($kodeDiagnosa as $kode) {
            if ($namaIcd->has($kode)) {
                $diagnosa[] = ['kode' => $kode, 'nama' => $namaIcd[$kode], 'jenis' => $diagnosa === [] ? 'Primer' : 'Sekunder'];
            }
        }

        $qtyTindakan = array_column($isi['tindakan'] ?? [], 'qty', 'kode');
        $tindakan = Tarif::query()->where('arsip', false)->whereIn('kode', array_keys($qtyTindakan))->get()
            ->map(fn (Tarif $t) => ['kode' => $t->getAttribute('kode'), 'icd9' => $t->getAttribute('icd9'), 'nama' => $t->getAttribute('nama'), 'tarif' => $this->tarif($t), 'qty' => (int) ($qtyTindakan[$t->getAttribute('kode')] ?: 1)])->values()->all();

        $obat = Obat::query()->where('arsip', false)->whereIn('id', array_column($isi['resep'] ?? [], 'obat_id'))->get()->keyBy(fn (Obat $o) => (string) $o->getKey());
        $resep = [];
        foreach ($isi['resep'] ?? [] as $r) {
            if ($o = $obat->get($r['obat_id'])) {
                $resep[] = ['obat_id' => $r['obat_id'], 'kode' => $o->getAttribute('kode'), 'nama' => $o->getAttribute('nama'), 'qty' => (int) $r['qty'], 'aturan' => $r['aturan']];
            }
        }

        // Aturan pakai yang belum ada menjadi referensi untuk resep berikutnya.
        foreach (array_unique(array_column($resep, 'aturan')) as $aturan) {
            AturanPakai::query()->firstOrCreate(['nama' => $aturan]);
        }

        return [$diagnosa, $tindakan, $resep];
    }

    /** Simpan langsung diagnosa, tindakan, dan resep saat ditambah atau dihapus, tanpa menunggu tombol simpan. */
    public function daftar(Request $request, string $id): JsonResponse
    {
        $isi = $request->validate([
            'diagnosa' => ['nullable', 'array', 'max:20'],
            'diagnosa.*.kode' => ['required', 'string', Rule::exists('icd10', 'kode')],
            'tindakan' => ['nullable', 'array', 'max:30'],
            'tindakan.*.kode' => ['required', 'string'],
            'tindakan.*.qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'resep' => ['nullable', 'array', 'max:30'],
            'resep.*.obat_id' => ['required', 'uuid'],
            'resep.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
            'resep.*.aturan' => ['required', 'string', 'max:100'],
            'lab_order' => ['nullable', 'array', 'max:30'],
            'lab_order.*.nama' => ['required', 'string', 'max:120'],
            'lab_order.*.kode' => ['nullable', 'string', 'max:20'],
            'lab_order.*.permintaan' => ['nullable', 'regex:/^[A-Za-z0-9-]{1,40}$/'],
        ], [
            'diagnosa.*.kode.exists' => 'Kode diagnosa tidak dikenal.',
            'resep.*.aturan.required' => 'Aturan pakai obat wajib diisi.',
            'resep.*.qty.required' => 'Jumlah obat wajib diisi.',
        ]);

        $lab = null;
        $tersimpan = DB::transaction(function () use ($isi, $id, &$lab): bool {
            $kunjungan = Kunjungan::lockForUpdate()->findOrFail($id);
            $ada = Pemeriksaan::query()->where('kunjungan_id', $id)->first();

            if (($ada && $ada->getAttribute('terkunci')) || ! in_array($kunjungan->tahap, self::TAHAP_AKTIF, true)) {
                return false;
            }

            [$diagnosa, $tindakan, $resep] = $this->rakit($isi);
            // Order lab ikut tersimpan otomatis (dan membuat kunjungan Laboratorium) hanya bila dikirim.
            $lab = array_key_exists('lab_order', $isi) ? $this->rakitLab($isi['lab_order'] ?? [], $ada, $kunjungan) : null;
            $pemeriksaan = $ada ?? new Pemeriksaan(['kunjungan_id' => $kunjungan->getKey(), 'pasien_id' => $kunjungan->getAttribute('pasien_id'), 'keluhan_utama' => $kunjungan->keluhan ?: '-', 'diagnosa' => [], 'tindakan' => [], 'resep' => []]);
            $pemeriksaan->fill(['diagnosa' => $diagnosa, 'tindakan' => $tindakan, 'resep' => $resep, ...($lab !== null ? ['lab_order' => $lab] : [])])->save();
            $lab !== null && $this->sinkronKunjunganLab($kunjungan, $lab);
            $kunjungan->tahap !== TahapKunjungan::Diperiksa && $kunjungan->update(['tahap' => TahapKunjungan::Diperiksa]);
            AuditLog::catat('ubah', 'Pemeriksaan', (string) $pemeriksaan->getKey(), detail: ['diagnosa' => count($diagnosa), 'tindakan' => count($tindakan), 'resep' => count($resep)]);

            return true;
        });

        return $tersimpan
            ? response()->json(['ok' => true, 'lab' => $lab])
            : response()->json(['message' => 'Pemeriksaan sudah dikunci atau status kunjungan berubah.'], 409);
    }

    /**
     * Rujuk internal: pasien dikirim ke poli sakit lain pada registrasi yang sama. Antrean baru langsung
     * mendapat nomor terakhir poli tujuan dan berstatus menunggu dokter (asesmen sudah dilakukan).
     */
    public function rujukInternal(Request $request, string $id): JsonResponse
    {
        $isi = $request->validate([
            'poli_id' => ['required', Rule::exists('poli', 'id')->where('puskesmas_id', Context::get('puskesmas_id'))->where('arsip', false)->where('jenis', 'Pelayanan')->where('jenis_poli', 'Poli Sakit')],
            'nakes_id' => ['nullable', Rule::exists('nakes', 'id')->where('puskesmas_id', Context::get('puskesmas_id'))->where('arsip', false)],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], ['poli_id.required' => 'Pilih poli tujuan rujukan.', 'poli_id.exists' => 'Rujuk internal hanya ke poli sakit.', 'nakes_id.exists' => 'Dokter tidak valid.']);

        $baru = DB::transaction(function () use ($isi, $id): Kunjungan {
            $asal = Kunjungan::lockForUpdate()->findOrFail($id);
            $pemeriksaan = Pemeriksaan::query()->where('kunjungan_id', $id)->first();

            if (($pemeriksaan && $pemeriksaan->getAttribute('terkunci')) || ! in_array($asal->tahap, self::TAHAP_AKTIF, true)) {
                abort(409, 'Pemeriksaan sudah dikunci atau status kunjungan berubah.');
            }

            $poli = Poli::findOrFail($isi['poli_id']);
            $tanggal = $asal->tanggal->toDateString();

            if ($poli->getKey() === $asal->getAttribute('poli_id')) {
                throw ValidationException::withMessages(['poli_id' => 'Poli tujuan harus berbeda dari poli asal.']);
            }

            $ganda = Kunjungan::query()->where('pasien_id', $asal->getAttribute('pasien_id'))->where('poli_id', $poli->getKey())->where('tanggal', $tanggal)
                ->whereNotIn('tahap', [TahapKunjungan::Selesai, TahapKunjungan::Batal, TahapKunjungan::TidakHadir])->exists();

            if ($ganda) {
                throw ValidationException::withMessages(['poli_id' => "Pasien sudah terdaftar di {$poli->getAttribute('nama')} pada tanggal tersebut."]);
            }

            $nomor = NomorUrut::ambil("antrean:{$poli->getKey()}:{$tanggal}");
            $baru = Kunjungan::create([
                'registrasi_id' => $asal->getAttribute('registrasi_id'),
                'rujukan_dari_id' => $asal->getKey(),
                'pasien_id' => $asal->getAttribute('pasien_id'),
                'poli_id' => $poli->getKey(),
                'nakes_id' => $isi['nakes_id'] ?? null,
                'keluhan' => $asal->keluhan,
                'rujukan_catatan' => $isi['catatan'] ?? null,
                'jaminan' => $asal->jaminan,
                'tanggal' => $tanggal,
                'no_antrean' => sprintf('%s-%03d', $poli->getAttribute('awalan'), $nomor),
                'tahap' => TahapKunjungan::Menunggu,
                'pj_nama' => $asal->getAttribute('pj_nama'),
                'pj_hubungan' => $asal->getAttribute('pj_hubungan'),
            ]);
            AuditLog::catat('buat', 'Kunjungan', (string) $baru->getKey(), detail: ['rujuk_internal_dari' => $asal->no_antrean, 'no_antrean' => $baru->no_antrean]);

            return $baru;
        }, 3);

        $baru->load('poli', 'nakes');

        return response()->json(['ok' => true, 'rujukan' => [
            'id' => $baru->getKey(), 'no_antrean' => $baru->no_antrean, 'poli' => $baru->poli->nama, 'dokter' => $baru->nakes?->nama ?? 'Tidak ditentukan', 'catatan' => $baru->rujukan_catatan, 'status' => $baru->tahap->label(),
        ]]);
    }

    /**
     * Order lab dari form: item baru wajib dari master tindakan lab puskesmas (nama diambil dari master) dan dikelompokkan
     * jadi permintaan bernomor; item lama dipertahankan, dan yang sudah ada hasilnya tidak ikut terhapus.
     *
     * @param  list<array<string, mixed>>  $input
     * @return list<array<string, mixed>>
     */
    private function rakitLab(array $input, ?Pemeriksaan $ada, Kunjungan $kunjungan): array
    {
        $hasilLab = [];
        foreach ($ada?->getAttribute('lab_order') ?? [] as $l) {
            $hasilLab[$l['nama']] = $l;
        }
        // Order lab baru wajib dari master tindakan lab puskesmas; nama diambil dari master. Order lama tetap dipertahankan.
        $masterLab = LabTindakan::query()->where('arsip', false)->pluck('nama', 'kode');
        // Satu kali tambah (kunci "baru-…" dari form) = satu permintaan lab baru dengan nomor berikutnya.
        $nomorBaru = collect($hasilLab)->map(fn (array $l) => (int) ($l['permintaan'] ?? 1))->max() ?? 0;
        $petaPermintaan = [];
        $dokter = $kunjungan->nakes?->nama ?? request()->user()?->nama ?? '';
        $waktuOrder = now($kunjungan->puskesmas?->zona_waktu ?? config('app.timezone'))->format('d M Y H:i');
        $lab = array_map(function (array $l) use ($hasilLab, $masterLab, &$nomorBaru, &$petaPermintaan, $dokter, $waktuOrder): array {
            if (isset($hasilLab[$l['nama']])) {
                return $hasilLab[$l['nama']];
            }

            if (empty($l['kode']) || ! $masterLab->has($l['kode'])) {
                throw ValidationException::withMessages(['lab_order' => 'Pilih tindakan lab dari master Laboratorium.']);
            }

            $kunci = (string) ($l['permintaan'] ?? 'baru');
            $petaPermintaan[$kunci] ??= ++$nomorBaru;

            return ['kode' => $l['kode'], 'nama' => $masterLab[$l['kode']], 'hasil' => '', 'satuan' => '', 'permintaan' => $petaPermintaan[$kunci], 'dokter' => $dokter, 'waktu_order' => $waktuOrder];
        }, $input);

        // Order yang sudah punya hasil dari laboratorium tidak ikut terhapus lewat form dokter.
        foreach ($hasilLab as $nama => $l) {
            if (! in_array($nama, array_column($lab, 'nama'), true) && (! empty($l['parameter']) || ($l['hasil'] ?? '') !== '')) {
                $lab[] = $l;
            }
        }

        return $lab;
    }

    /**
     * Tiap permintaan lab adalah kunjungan ke unit Laboratorium pada registrasi yang sama (seperti rujuk internal).
     * Permintaan baru dibuatkan antrean; permintaan yang seluruh pemeriksaannya dihapus dibatalkan.
     *
     * @param  list<array<string, mixed>>  $lab
     */
    private function sinkronKunjunganLab(Kunjungan $asal, array $lab): void
    {
        $nomor = collect($lab)->map(fn (array $l) => (int) ($l['permintaan'] ?? 1))->unique()->values();
        $ada = Kunjungan::query()->where('rujukan_dari_id', $asal->getKey())->whereNotNull('lab_permintaan')->get()->keyBy('lab_permintaan');

        foreach ($ada as $n => $k) {
            if (! $nomor->contains($n) && ! in_array($k->tahap, [TahapKunjungan::Selesai, TahapKunjungan::Batal], true)) {
                $k->update(['tahap' => TahapKunjungan::Batal]);
                AuditLog::catat('ubah', 'Kunjungan', (string) $k->getKey(), detail: ['tahap' => 'batal', 'alasan' => 'order lab dihapus']);
            }
        }

        $baru = $nomor->reject(fn (int $n) => $ada->has($n));

        if ($baru->isEmpty()) {
            return;
        }

        // Pakai unit Laboratorium yang sudah ada (jenis Penunjang, atau poli bernama Laboratorium); buat bila belum ada.
        $poli = Poli::query()->where('jenis', 'Penunjang')->where('awalan', 'L')->first()
            ?? Poli::query()->where('arsip', false)->whereRaw('lower(nama) = ?', ['laboratorium'])->first()
            ?? Poli::query()->create(['nama' => 'Laboratorium', 'awalan' => 'L', 'jenis' => 'Penunjang']);
        $tanggal = $asal->tanggal->toDateString();

        foreach ($baru as $n) {
            $kunjungan = Kunjungan::create([
                'registrasi_id' => $asal->getAttribute('registrasi_id'),
                'rujukan_dari_id' => $asal->getKey(),
                'lab_permintaan' => $n,
                'pasien_id' => $asal->getAttribute('pasien_id'),
                'poli_id' => $poli->getKey(),
                'nakes_id' => $asal->getAttribute('nakes_id'),
                'keluhan' => $asal->keluhan,
                'jaminan' => $asal->jaminan,
                'tanggal' => $tanggal,
                'no_antrean' => sprintf('%s-%03d', $poli->getAttribute('awalan'), NomorUrut::ambil("antrean:{$poli->getKey()}:{$tanggal}")),
                'tahap' => TahapKunjungan::Menunggu,
                'pj_nama' => $asal->getAttribute('pj_nama'),
                'pj_hubungan' => $asal->getAttribute('pj_hubungan'),
            ]);
            AuditLog::catat('buat', 'Kunjungan', (string) $kunjungan->getKey(), detail: ['order_lab_dari' => $asal->no_antrean, 'permintaan' => $n, 'no_antrean' => $kunjungan->no_antrean]);
        }
    }

    /** Pencarian ICD-10 untuk kotak pilih diagnosa. */
    /**
     * Tujuan rujukan vertikal (spesialis). Null bila status pulangnya bukan Rujuk Vertikal. Isian TACC yang sudah ada dipertahankan.
     *
     * @param  array<string, mixed>  $isi
     * @return array<string, mixed>|null
     */
    private function rujukanPcare(array $isi, ?Pemeriksaan $ada): ?array
    {
        $r = (array) ($isi['rujukan'] ?? []);

        if (($isi['status_pulang'] ?? null) !== 'Rujuk Vertikal' || blank($r['kdppk'] ?? null)) {
            return null;
        }

        $sarana = ($r['kdSarana'] ?? '') === '0' ? null : ($r['kdSarana'] ?? null);
        $lama = (array) $ada?->getAttribute('rujukan_pcare');

        return array_filter([
            'jenis' => 'spesialis',
            'kdppk' => $r['kdppk'],
            'nmppk' => $r['nmppk'] ?? null,
            'tglEstRujuk' => $r['tglEstRujuk'] ?? null,
            'kdSpesialis' => $r['kdSpesialis'] ?? null,
            'nmSpesialis' => $r['nmSpesialis'] ?? null,
            'kdSubSpesialis' => $r['kdSubSpesialis'] ?? null,
            'nmSubSpesialis' => $r['nmSubSpesialis'] ?? null,
            'kdSarana' => $sarana,
            'nmSarana' => $sarana === null ? null : ($r['nmSarana'] ?? null),
            'kdTacc' => $lama['kdTacc'] ?? null,
            'alasanTacc' => $lama['alasanTacc'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function icd(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';

        $hasil = DB::table('icd10')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('kode', 'like', $pola)->orWhere('nama_id', 'like', $pola)->orWhere('nama_en', 'like', $pola)))
            ->orderBy('kode')->limit(30)->get(['kode', 'nama_id']);

        return response()->json($hasil->map(fn (object $r) => ['kode' => $r->kode, 'nama' => $r->nama_id])->all());
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $selesai = $request->input('aksi') === 'selesai';
        // Rujuk vertikal yang diselesaikan wajib punya faskes tujuan dan subspesialis; draft boleh belum lengkap.
        $wajibRujukan = $selesai && $request->input('status_pulang') === 'Rujuk Vertikal' ? 'required' : 'nullable';
        $isi = $request->validate([
            'keluhan_utama' => ['required', 'string', 'max:500'],
            'lab_order' => ['nullable', 'array', 'max:30'],
            'lab_order.*.nama' => ['required', 'string', 'max:120'],
            'lab_order.*.kode' => ['nullable', 'string', 'max:20'],
            'lab_order.*.permintaan' => ['nullable', 'regex:/^[A-Za-z0-9-]{1,40}$/'],
            'status_pulang' => [$selesai ? 'required' : 'nullable', Rule::in(Pemeriksaan::STATUS_PULANG)],
            'pemberi_layanan_id' => [$selesai ? 'required' : 'nullable', Rule::exists('nakes', 'id')->where('puskesmas_id', Context::get('puskesmas_id'))->where('arsip', false)],
            'prognosa' => [$selesai ? 'required' : 'nullable', Rule::in(Pemeriksaan::PROGNOSA)],
            'catatan_prognosa' => ['nullable', 'string', 'max:200'],
            'masuk_tgl' => ['nullable', 'date_format:Y-m-d'],
            'masuk_jam' => ['nullable', 'date_format:H:i'],
            'pulang_tgl' => [$selesai ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'pulang_jam' => [$selesai ? 'required' : 'nullable', 'date_format:H:i'],
            'rencana_kontrol' => ['nullable', 'boolean'],
            'rujukan' => ['nullable', 'array'],
            'rujukan.kdppk' => [$wajibRujukan, 'string', 'max:20'],
            'rujukan.nmppk' => ['nullable', 'string', 'max:150'],
            'rujukan.tglEstRujuk' => [$wajibRujukan, 'date_format:Y-m-d'],
            'rujukan.kdSpesialis' => ['nullable', 'string', 'max:10'],
            'rujukan.nmSpesialis' => ['nullable', 'string', 'max:120'],
            'rujukan.kdSubSpesialis' => [$wajibRujukan, 'regex:/^\d{1,6}$/'],
            'rujukan.nmSubSpesialis' => ['nullable', 'string', 'max:120'],
            'rujukan.kdSarana' => ['nullable', 'regex:/^\d{1,6}$/'],
            'rujukan.nmSarana' => ['nullable', 'string', 'max:150'],
            ...$this->aturanVital(),
            'diagnosa' => [$selesai ? 'required' : 'nullable', 'array', 'max:20'],
            'diagnosa.*.kode' => ['required', 'string', Rule::exists('icd10', 'kode')],
            'tindakan' => ['nullable', 'array', 'max:30'],
            'tindakan.*.kode' => ['required', 'string'],
            'tindakan.*.qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'resep' => ['nullable', 'array', 'max:30'],
            'resep.*.obat_id' => ['required', 'uuid'],
            'resep.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
            'resep.*.aturan' => ['required', 'string', 'max:100'],
        ], [
            'diagnosa.required' => 'Isi minimal satu diagnosa sebelum menyelesaikan pemeriksaan.',
            'keluhan_utama.required' => 'Keluhan utama wajib diisi.',
            'diagnosa.*.kode.exists' => 'Kode diagnosa tidak dikenal.',
            'resep.*.aturan.required' => 'Aturan pakai obat wajib diisi.',
            'rujukan.kdppk.required' => 'Pilih faskes rujukan untuk status Rujuk Vertikal.',
            'rujukan.tglEstRujuk.required' => 'Isi tanggal rujuk untuk status Rujuk Vertikal.',
            'rujukan.kdSubSpesialis.required' => 'Pilih subspesialis rujukan untuk status Rujuk Vertikal.',
        ]);

        $masuk = ($isi['masuk_tgl'] ?? null) ? Carbon::parse($isi['masuk_tgl'].' '.($isi['masuk_jam'] ?? '00:00')) : null;
        $pulang = ($isi['pulang_tgl'] ?? null) ? Carbon::parse($isi['pulang_tgl'].' '.($isi['pulang_jam'] ?? '00:00')) : null;

        if ($masuk && $pulang && $pulang->lt($masuk)) {
            return back()->withInput()->withErrors(['pulang_tgl' => 'Tanggal dan jam pulang tidak boleh sebelum tanggal dan jam masuk.']);
        }

        $hasil = DB::transaction(function () use ($isi, $id, $selesai, $masuk, $pulang): string {
            $kunjungan = Kunjungan::lockForUpdate()->findOrFail($id);
            $ada = Pemeriksaan::query()->where('kunjungan_id', $id)->first();

            if (($ada && $ada->getAttribute('terkunci')) || ! in_array($kunjungan->tahap, self::TAHAP_AKTIF, true)) {
                return 'berubah';
            }

            [$diagnosa, $tindakan, $resep] = $this->rakit($isi);

            $lab = $this->rakitLab($isi['lab_order'] ?? [], $ada, $kunjungan);

            $vital = array_intersect_key($isi, array_flip(Asesmen::TTV));
            if (($vital['suhu'] ?? null) !== null) {
                Asesmen::updateOrCreate(['registrasi_id' => $kunjungan->getAttribute('registrasi_id')], ['pasien_id' => $kunjungan->getAttribute('pasien_id'), ...$vital]);
            }

            $pemeriksaan = Pemeriksaan::updateOrCreate(['kunjungan_id' => $kunjungan->getKey()], [
                'pasien_id' => $kunjungan->getAttribute('pasien_id'),
                'keluhan_utama' => $isi['keluhan_utama'],
                'lab_order' => $lab,
                'diagnosa' => $diagnosa,
                'tindakan' => $tindakan,
                'resep' => $resep,
                'terkunci' => $selesai,
                'status_pulang' => $isi['status_pulang'] ?? null,
                'pemberi_layanan_id' => $isi['pemberi_layanan_id'] ?? null,
                'prognosa' => $isi['prognosa'] ?? null,
                'catatan_prognosa' => $isi['catatan_prognosa'] ?? null,
                'masuk_at' => $masuk,
                'pulang_at' => $pulang,
                'rencana_kontrol' => (bool) ($isi['rencana_kontrol'] ?? false),
                'rujukan_pcare' => $this->rujukanPcare($isi, $ada),
            ]);

            $this->sinkronKunjunganLab($kunjungan, $lab);

            $tahap = match (true) {
                ! $selesai => TahapKunjungan::Diperiksa,
                $resep !== [] => TahapKunjungan::Farmasi,
                default => $pemeriksaan->tahapSetelahLayanan((string) $kunjungan->jaminan),
            };
            $kunjungan->update(['keluhan' => $isi['keluhan_utama'], 'tahap' => $tahap]);
            AuditLog::catat($selesai ? 'selesai' : 'ubah', 'Pemeriksaan', (string) $pemeriksaan->getKey(), detail: ['tahap' => $tahap->value]);
            if ($selesai) {
                KirimSatuSehatJob::jadwalkan($kunjungan);
                KirimPcareJob::jadwalkan($kunjungan);
            }

            return $tahap->value;
        });

        if ($hasil === 'berubah') {
            return redirect()->route('modul.pemeriksaan')->with('galat', 'Pemeriksaan sudah dikunci atau status kunjungan berubah.');
        }

        // Selesai & terkunci: kembali ke daftar antrean (bila perannya punya akses), selain itu ke daftar pemeriksaan.
        $daftar = in_array(Modul::Antrean, $request->user()->peran->modul(), true) ? 'modul.antrean' : 'modul.pemeriksaan';

        return $selesai
            ? redirect()->route($daftar)->with('status', 'Pemeriksaan selesai dan dikunci. Pasien diteruskan ke tahap: '.TahapKunjungan::from($hasil)->label().'.')
            : back()->with('status', 'Draft pemeriksaan tersimpan.');
    }
}
