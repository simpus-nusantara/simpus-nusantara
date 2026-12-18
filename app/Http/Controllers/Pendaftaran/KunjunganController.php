<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Http\Requests\KunjunganRequest;
use App\Jobs\KirimPcareJob;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\NomorUrut;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Registrasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KunjunganController extends Controller
{
    /** Tab per halaman: label => tahap yang termasuk. */
    private const TAB_KUNJUNGAN = [
        'Online · Belum Check-in' => ['online'], 'Terdaftar di Poli' => ['terdaftar'], 'Menunggu Asesmen' => ['asesmen'],
        'Menunggu Dokter' => ['menunggu', 'dipanggil', 'diperiksa'], 'Menunggu Farmasi' => ['farmasi'], 'Menunggu Kasir' => ['kasir'],
        'Selesai' => ['selesai'],
    ];

    private const TAB_ANTREAN = [
        'Pendaftaran Online' => ['online'], 'Pendaftaran Onsite' => ['terdaftar'], 'Asesmen Keperawatan' => ['asesmen'],
        'Pelayanan Medis' => ['menunggu', 'dipanggil', 'diperiksa'], 'Farmasi' => ['farmasi'], 'Kasir' => ['kasir'], 'Selesai Pelayanan' => ['selesai'],
    ];

    private const URUT = ['no' => 'no_antrean', 'tanggal' => 'tanggal', 'jaminan' => 'jaminan'];

    /** Dipakai halaman Kunjungan Hari Ini (loket) dan Papan Kunjungan (poli). */
    public function index(Request $request): View
    {
        $antrean = $request->routeIs('modul.antrean');
        $tabs = $antrean ? self::TAB_ANTREAN : self::TAB_KUNJUNGAN;
        // Tanpa pilihan, loket membuka "Terdaftar di Poli" (pasien yang baru didaftarkan), bukan antrean online.
        $tab = min(max(0, $request->integer('tab', $antrean ? 0 : 1)), count($tabs) - 1);
        $hariIni = now($request->user()?->puskesmas->zona_waktu)->toDateString();
        $tanggal = fn (string $n) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->string($n)->toString()) ? $request->string($n)->toString() : $hariIni;
        [$dari, $sampai] = [$tanggal('dari'), $tanggal('sampai')];
        $q = $request->string('q')->trim()->toString();
        $nama = $request->string('nama')->trim()->toString();
        $urut = $request->string('urut')->toString();
        $arah = $request->query('arah') === 'desc' ? 'desc' : 'asc';
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $dasar = fn () => Kunjungan::query()
            ->whereBetween('tanggal', [$dari, $sampai])
            ->where('tahap', '!=', TahapKunjungan::Batal)
            ->when($request->filled('jaminan'), fn ($w) => $w->where('jaminan', $request->string('jaminan')->toString()))
            ->when($request->filled('poli'), fn ($w) => $w->where('poli_id', $request->string('poli')->toString()))
            ->when($request->filled('dokter'), fn ($w) => $w->where('nakes_id', $request->string('dokter')->toString()))
            ->when($nama !== '', fn ($w) => $w->whereHas('pasien', fn ($p) => $p->where('nama', 'like', '%'.addcslashes($nama, '%_\\').'%')))
            ->when($q !== '', fn ($w) => $w->where(fn ($c) => $c
                ->where('no_antrean', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhereHas('registrasi', fn ($r) => $r->where('no_registrasi', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->orWhereHas('pasien', fn ($p) => $p->cari($q))));

        $termasuk = array_values($tabs)[$tab];

        return view('pendaftaran.kunjungan', [
            'antrean' => $antrean,
            'rute' => $antrean ? 'modul.antrean' : 'modul.pendaftaran',
            'tabs' => collect($tabs)->map(fn (array $t, string $label) => [
                'label' => $label,
                'jumlah' => $dasar()->when($t, fn ($w) => $w->whereIn('tahap', $t))->count(),
            ])->values(),
            'tab' => $tab,
            // Tab yang hanya berisi kunjungan selesai menampilkan kolom Status Pulang di ujung kanan.
            'tampilPulang' => $termasuk === ['selesai'],
            'daftar' => $dasar()
                ->with('pasien', 'poli', 'nakes', 'registrasi', 'pemeriksaan:id,kunjungan_id,resep,tindakan,lab_order,obat_diserahkan_at,status_pulang', 'pembayaran:id,kunjungan_id')
                ->when($termasuk, fn ($w) => $w->whereIn('tahap', $termasuk))
                ->orderBy(self::URUT[$urut] ?? 'created_at', $arah)->orderBy('no_antrean')
                ->paginate($ukuran)->withQueryString(),
            'dari' => $dari,
            'sampai' => $sampai,
            'q' => $q,
            'nama' => $nama,
            'urut' => $urut,
            'arah' => $arah,
            'ukuran' => $ukuran,
            'poli' => Poli::where('arsip', false)->orderBy('nama')->pluck('nama', 'id'),
            'dokter' => Nakes::where('arsip', false)->orderBy('nama')->pluck('nama', 'id'),
        ]);
    }

    /** Daftar Kunjungan: pilih pasien, lalu isi data kunjungan. */
    public function create(Request $request): View
    {
        $pasien = $request->filled('pasien') ? Pasien::where('arsip', false)->findOrFail($request->string('pasien')->toString()) : null;
        $q = $request->string('q')->trim()->toString();
        $sekarang = now($request->user()?->puskesmas->zona_waktu);

        return view('pendaftaran.daftar', [
            'pasien' => $pasien,
            'q' => $q,
            'hasil' => $pasien ? collect() : Pasien::where('arsip', false)->when($q !== '', fn ($w) => $w->cari($q))->latest()->limit($q === '' ? 5 : 20)->get(),
            'sekarang' => $sekarang,
            'poli' => Poli::where('arsip', false)->where('jenis', 'Pelayanan')->orderBy('nama')->get(['id', 'nama', 'jenis_poli'])->toArray(),
            // Dokter ditampilkan sesuai jadwal praktik pada poli dan hari kunjungan.
            'jadwal' => NakesJadwal::query()
                ->join('nakes', 'nakes.id', '=', 'nakes_jadwal.nakes_id')->where('nakes.arsip', false)
                ->orderBy('nakes.nama')->get(['nakes_jadwal.poli_id', 'nakes_jadwal.hari', 'nakes_jadwal.mulai', 'nakes_jadwal.selesai', 'nakes.id as nakes_id', 'nakes.nama'])->toArray(),
        ]);
    }

    /** Tiket registrasi: satu nomor registrasi, satu nomor antrean per poli. */
    public function tiket(string $id): View
    {
        $registrasi = Registrasi::with('pasien', 'antrean.poli', 'antrean.nakes')->findOrFail($id);

        return view('pendaftaran.tiket', [
            'r' => $registrasi,
            'didepan' => $registrasi->antrean->mapWithKeys(fn (Kunjungan $k) => [$k->getKey() => Kunjungan::where('poli_id', $k->getAttribute('poli_id'))->where('tanggal', $k->tanggal->toDateString())
                ->where('no_antrean', '<', $k->no_antrean)
                ->whereIn('tahap', ['terdaftar', 'asesmen', 'menunggu', 'dipanggil'])->count()]),
        ]);
    }

    public function store(KunjunganRequest $request, string $id): RedirectResponse
    {
        $pasien = Pasien::where('arsip', false)->findOrFail($id);
        $data = $request->safe()->except('no_bpjs', 'items');
        $tanggal = $data['tanggal'] ?? now($request->user()?->puskesmas->zona_waktu)->toDateString();

        $registrasi = DB::transaction(function () use ($request, $pasien, $tanggal, $data): Registrasi {
            // Penghitung diambil lebih dulu: barisnya terkunci, jadi pendaftaran ganda ikut antre.
            $registrasi = Registrasi::create([
                'pasien_id' => $pasien->getKey(),
                'tanggal' => $tanggal,
                'no_registrasi' => sprintf('REG-%s-%03d', str_replace('-', '', $tanggal), NomorUrut::ambil("registrasi:{$tanggal}")),
                'jaminan' => $data['jaminan'],
                'pj_nama' => $data['pj_nama'] ?? $pasien->nama,
                'pj_hubungan' => $data['pj_hubungan'] ?? 'Pasien Sendiri',
            ]);

            if ($request->filled('no_bpjs')) {
                $pasien->update(['no_bpjs' => $request->validated('no_bpjs')]);
            }

            foreach ($request->validated('items') as $item) {
                $poli = Poli::findOrFail($item['poli_id']);
                $nomor = NomorUrut::ambil("antrean:{$poli->getKey()}:{$tanggal}");

                $ganda = $pasien->kunjungan()->where('poli_id', $poli->getKey())->where('tanggal', $tanggal)
                    ->whereNotIn('tahap', [TahapKunjungan::Selesai, TahapKunjungan::Batal, TahapKunjungan::TidakHadir])->exists();

                if ($ganda) {
                    throw ValidationException::withMessages(['items' => "Pasien sudah terdaftar di {$poli->getAttribute('nama')} pada tanggal tersebut."]);
                }

                $kunjungan = Kunjungan::create([
                    'registrasi_id' => $registrasi->getKey(),
                    'pasien_id' => $pasien->getKey(),
                    'poli_id' => $poli->getKey(),
                    'nakes_id' => $item['nakes_id'] ?? null,
                    'keluhan' => $data['keluhan'],
                    'jaminan' => $registrasi->jaminan,
                    'tanggal' => $tanggal,
                    'no_antrean' => sprintf('%s-%03d', $poli->getAttribute('awalan'), $nomor),
                    'tahap' => TahapKunjungan::Terdaftar,
                    'pj_nama' => $registrasi->pj_nama,
                    'pj_hubungan' => $registrasi->pj_hubungan,
                ]);
                AuditLog::catat('buat', 'Kunjungan', (string) $kunjungan->getKey(), detail: ['no_registrasi' => $registrasi->no_registrasi, 'no_antrean' => $kunjungan->no_antrean]);
                KirimPcareJob::jadwalkan($kunjungan);
            }

            return $registrasi;
        }, 3);

        return redirect()->route('kunjungan.tiket', $registrasi->getKey())->with('status', "Registrasi {$registrasi->no_registrasi} terdaftar: ".$registrasi->antrean->pluck('no_antrean')->implode(', '));
    }

    /** Ubah dokter dan keluhan dari tombol Detail. */
    public function update(Request $request, string $id): RedirectResponse
    {
        $kunjungan = Kunjungan::findOrFail($id);
        $data = $request->validate([
            'nakes_id' => ['nullable', Rule::exists('nakes', 'id')->where('puskesmas_id', Context::get('puskesmas_id'))],
            'keluhan' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($kunjungan, $data) {
            $kunjungan->update($data);
            AuditLog::catat('ubah', 'Kunjungan', (string) $kunjungan->getKey());
        });

        return back()->with('status', 'Perubahan berhasil disimpan');
    }

    /**
     * Panggil nomor antrean: waktu panggilan dicatat sehingga layar ruang tunggu menampilkan nomor ini,
     * dan peramban pemanggil membacakannya. Tahap kunjungan tidak berubah.
     */
    public function panggil(string $id): JsonResponse
    {
        $kunjungan = Kunjungan::with('poli')->findOrFail($id);

        if (! in_array($kunjungan->tahap, [TahapKunjungan::Terdaftar, TahapKunjungan::Asesmen, TahapKunjungan::Menunggu, TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa], true)) {
            return response()->json(['message' => 'Antrean ini sudah tidak aktif, tidak bisa dipanggil.'], 409);
        }

        $kunjungan->update(['dipanggil_at' => now()]);
        AuditLog::catat('panggil', 'Kunjungan', (string) $kunjungan->getKey(), detail: ['no_antrean' => $kunjungan->no_antrean]);
        KirimPcareJob::jadwalkan($kunjungan, 'panggil');

        return response()->json(['ok' => true, 'nomor' => $kunjungan->no_antrean, 'poli' => $kunjungan->poli->nama]);
    }

    public function tahap(Request $request, string $id): RedirectResponse
    {
        $tujuan = TahapKunjungan::tryFrom($request->string('tahap')->toString());
        abort_if($tujuan === null, 422);

        $berhasil = DB::transaction(function () use ($id, $tujuan): bool {
            $kunjungan = Kunjungan::lockForUpdate()->findOrFail($id);

            if (! $kunjungan->tahap->bolehKe($tujuan)) {
                return false;
            }

            // Check-in, panggilan asesmen, dan tidak hadir berlaku untuk seluruh registrasi (satu pasien, satu loket).
            // Setelah asesmen, tiap antrean poli berjalan sendiri-sendiri.
            $serentak = in_array($tujuan, [TahapKunjungan::Terdaftar, TahapKunjungan::Asesmen, TahapKunjungan::TidakHadir], true)
                || ($tujuan === TahapKunjungan::Menunggu && $kunjungan->tahap === TahapKunjungan::Asesmen);
            $sasaran = $serentak
                ? Kunjungan::lockForUpdate()->where('registrasi_id', $kunjungan->getAttribute('registrasi_id'))->where('tahap', $kunjungan->tahap)->get()
                : collect([$kunjungan]);

            foreach ($sasaran as $k) {
                $k->update([
                    'tahap' => $tujuan,
                    ...($tujuan === TahapKunjungan::Dipanggil ? ['dipanggil_at' => now()] : []),
                ]);
                AuditLog::catat('ubah', 'Kunjungan', (string) $k->getKey(), detail: ['tahap' => $tujuan->value]);
                // Mobile JKN dikabari soal kehadiran dan pembatalan; check-in dari antrean online memulai pengiriman.
                match ($tujuan) {
                    TahapKunjungan::Dipanggil => KirimPcareJob::jadwalkan($k, 'panggil'),
                    TahapKunjungan::TidakHadir => KirimPcareJob::jadwalkan($k, 'tidak_hadir'),
                    TahapKunjungan::Batal => KirimPcareJob::jadwalkan($k, 'batal'),
                    TahapKunjungan::Terdaftar => KirimPcareJob::jadwalkan($k),
                    default => null,
                };
            }

            return true;
        });

        // "Isi Asesmen": pasien dipanggil, lalu perawat langsung diarahkan ke formulir tanda-tanda vital.
        if ($berhasil && $tujuan === TahapKunjungan::Asesmen && $request->routeIs('antrean.tahap') && $request->boolean('isi')) {
            return redirect()->route('asesmen.edit', $id)->with('status', 'Pasien dipanggil ke asesmen. Isi tanda-tanda vital.');
        }

        return $berhasil
            ? back()->with('status', 'Status antrean diperbarui.')
            : back()->with('galat', 'Status kunjungan sudah berubah. Periksa daftar terbaru.');
    }
}
