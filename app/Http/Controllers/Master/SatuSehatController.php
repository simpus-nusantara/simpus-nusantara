<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Jobs\KirimSatuSehatJob;
use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Poli;
use App\Models\SatuSehatResource;
use App\SatuSehat\Client;
use App\SatuSehat\Master\LocationSync;
use App\SatuSehat\PengirimKunjungan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Ringkasan transaksi FHIR SatuSehat, sinkronisasi Location, dan kirim ulang kunjungan. */
class SatuSehatController extends Controller
{
    public function index(Request $request): View
    {
        $zona = (string) ($request->user()?->puskesmas->zona_waktu ?: config('app.timezone', 'Asia/Jakarta'));
        $hariIni = now($zona)->toDateString();
        $awalDefault = now($zona)->subDays(30)->toDateString();

        $tgl = fn (string $kunci, string $baku): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->string($kunci)->toString())
            ? $request->string($kunci)->toString()
            : $baku;

        $dari = $tgl('dari', $awalDefault);
        $sampai = $tgl('sampai', $hariIni);
        $status = $request->string('status')->toString();
        $resourceFilter = $request->string('resource')->toString();

        $mulaiUtc = Carbon::parse($dari, $zona)->startOfDay()->utc();
        $selesaiUtc = Carbon::parse($sampai, $zona)->endOfDay()->utc();

        $ringkas = SatuSehatResource::query()
            ->selectRaw('resource_type, count(*) as total')
            ->where('status', SatuSehatResource::STATUS_TERKIRIM)
            ->whereBetween('terkirim_at', [$mulaiUtc, $selesaiUtc])
            ->groupBy('resource_type')
            ->pluck('total', 'resource_type');

        $kartu = array_map(fn (string $nama): array => [
            'nama' => $nama,
            'jumlah' => (int) ($ringkas[$nama] ?? 0),
        ], SatuSehatResource::DAFTAR_RESOURCE);

        $terakhir = SatuSehatResource::query()
            ->where('status', SatuSehatResource::STATUS_TERKIRIM)
            ->latest('terkirim_at')
            ->value('terkirim_at');

        $daftar = SatuSehatResource::query()
            ->with(['kunjungan.pasien', 'kunjungan.poli'])
            ->whereBetween('updated_at', [$mulaiUtc, $selesaiUtc])
            ->when(in_array($status, [
                SatuSehatResource::STATUS_TERKIRIM,
                SatuSehatResource::STATUS_GAGAL,
                SatuSehatResource::STATUS_DILEWATI,
                SatuSehatResource::STATUS_MENUNGGU,
            ], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($resourceFilter, SatuSehatResource::DAFTAR_RESOURCE, true), fn ($q) => $q->where('resource_type', $resourceFilter))
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        $poliTanpaLokasi = Poli::query()->where('arsip', false)->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', ''))->count();
        $gudangTanpaLokasi = Gudang::query()->where('arsip', false)->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', ''))->count();
        $jumlahGagal = SatuSehatResource::query()->where('status', SatuSehatResource::STATUS_GAGAL)->count();

        return view('konfigurasi.satusehat', [
            'aktif' => (Integrasi::untuk('satusehat')->pengaturan['status'] ?? '') === 'Aktif',
            'dari' => $dari,
            'sampai' => $sampai,
            'status' => $status,
            'resourceFilter' => $resourceFilter,
            'zona' => $zona,
            'kartu' => $kartu,
            'terakhir' => $terakhir ? Carbon::parse($terakhir)->timezone($zona) : null,
            'daftar' => $daftar,
            'belumLokasi' => $poliTanpaLokasi + $gudangTanpaLokasi,
            'jumlahGagal' => $jumlahGagal,
        ]);
    }

    public function sinkronLocation(): RedirectResponse
    {
        $client = Client::buat();
        if ($client === null) {
            return back()->with('galat', 'Status SatuSehat masih Nonaktif atau Organization ID belum diisi.');
        }

        $berhasil = 0;
        $gagal = 0;

        foreach (Poli::query()->where('arsip', false)->get() as $poli) {
            if ($poli->getAttribute('location_id')) {
                continue;
            }
            $res = LocationSync::pastikanPoli($client, $poli);
            $res['ok'] ? $berhasil++ : $gagal++;
        }

        foreach (Gudang::query()->where('arsip', false)->get() as $gudang) {
            if ($gudang->getAttribute('location_id')) {
                continue;
            }
            $res = LocationSync::pastikanGudang($client, $gudang);
            $res['ok'] ? $berhasil++ : $gagal++;
        }

        AuditLog::catat('ubah', 'SatuSehat', 'location', detail: ['berhasil' => $berhasil, 'gagal' => $gagal]);

        if ($gagal > 0 && $berhasil === 0) {
            return back()->with('galat', "Sinkronisasi Location gagal ({$gagal} unit). Periksa kredensial dan alamat puskesmas.");
        }

        return back()->with('status', "Sinkronisasi Location selesai: {$berhasil} unit terhubung".($gagal ? ", {$gagal} gagal" : '').'.');
    }

    public function kirimKunjungan(string $id): RedirectResponse
    {
        // Kunjungan dicari lebih dulu: milik puskesmas lain harus 404, bukan sekadar "integrasi nonaktif".
        $kunjungan = Kunjungan::findOrFail($id);
        $client = Client::buat();
        if ($client === null) {
            return back()->with('galat', 'Status SatuSehat masih Nonaktif atau Organization ID belum diisi.');
        }

        $hasil = (new PengirimKunjungan($client))->kirim($kunjungan);

        AuditLog::catat('kirim', 'SatuSehat', (string) $kunjungan->getKey(), detail: $hasil);

        return back()->with(
            $hasil['gagal'] > 0 ? 'galat' : 'status',
            "Pengiriman kunjungan {$kunjungan->no_antrean}: {$hasil['terkirim']} terkirim, {$hasil['gagal']} gagal, {$hasil['dilewati']} dilewati."
        );
    }

    public function kirimUlang(Request $request): RedirectResponse
    {
        $client = Client::buat();
        if ($client === null) {
            return back()->with('galat', 'Status SatuSehat masih Nonaktif atau Organization ID belum diisi.');
        }

        $kunjunganIds = SatuSehatResource::query()
            ->where('status', SatuSehatResource::STATUS_GAGAL)
            ->whereNotNull('kunjungan_id')
            ->distinct()
            ->limit(100)
            ->pluck('kunjungan_id');

        $jumlah = 0;
        foreach (Kunjungan::query()->whereIn('id', $kunjunganIds)->get() as $kunjungan) {
            KirimSatuSehatJob::jadwalkan($kunjungan);
            $jumlah++;
        }

        AuditLog::catat('kirim_ulang', 'SatuSehat', 'batch', detail: ['kunjungan' => $jumlah]);

        return back()->with('status', $jumlah > 0 ? "{$jumlah} kunjungan dijadwalkan untuk dikirim ulang ke SatuSehat." : 'Tidak ada antrean gagal untuk dikirim ulang.');
    }
}
