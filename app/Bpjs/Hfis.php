<?php

namespace App\Bpjs;

use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\Poli;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Jadwal dokter di HFIS BPJS (Antrean FKTP) untuk 7 hari berturut-turut sejak sebuah tanggal. */
class Hfis
{
    public const BUKAN_POLI_DOKTER = [
        'UGD', 'IGD', 'GAWAT DARURAT', 'KUNJUNGAN SAKIT', 'KUNJUNGAN SEHAT', 'KUNJUNGAN ONLINE',
        'HOME-VISIT', 'HOME VISIT', 'KONSELING', 'IMUNISASI', 'PROLANIS', 'EDUKASI', 'SENAM',
    ];

    /** @return Collection<string, Poli> poli aktif ber-kode BPJS yang punya jadwal dokter, per id */
    public static function poli(): Collection
    {
        $poli = Poli::where('arsip', false)->whereNotNull('bpjs')->orderBy('nama')->get()
            ->reject(fn (Poli $p) => $p->getAttribute('jenis_poli') === 'Poli Sehat'
                || in_array($p->getAttribute('bpjs'), ['005', '998', '999'], true)
                || Str::contains(mb_strtoupper((string) $p->getAttribute('nama')), self::BUKAN_POLI_DOKTER))
            ->keyBy(fn (Poli $p) => (string) $p->getKey());

        if ($poli->isEmpty()) {
            throw new BpjsException('Belum ada poli dengan Kode BPJS. Terapkan Referensi Poli PCare terlebih dahulu.');
        }

        return $poli;
    }

    /**
     * @return list<array{poli_id: string, poli: string, kode_dokter: string, nama_dokter: string, tanggal: string, hari: int, mulai: string, selesai: string, kuota: int}>
     */
    public static function pekan(Carbon $tanggal): array
    {
        $poli = self::poli();
        $path = [];
        foreach ($poli as $id => $p) {
            foreach (range(0, 6) as $i) {
                $path["{$id}|{$i}"] = 'ref/dokter/kodepoli/'.rawurlencode((string) $p->getAttribute('bpjs')).'/tanggal/'.$tanggal->copy()->addDays($i)->toDateString();
            }
        }

        $sesi = [];
        foreach (BpjsClient::buat()->banyak('antrol', $path) as $kunci => $daftar) {
            [$poliId, $i] = explode('|', $kunci);
            $hariIni = $tanggal->copy()->addDays((int) $i);

            foreach ($daftar ?? [] as $item) {
                $kode = trim((string) ($item['kodedokter'] ?? $item['kodeDokter'] ?? ''));
                $jam = (string) ($item['jampraktek'] ?? $item['jamPraktek'] ?? '');

                if ($kode === '' || ! preg_match('/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-3]):([0-5]\d)/', $jam, $m)) {
                    continue;
                }

                $mulai = sprintf('%02d:%02d', $m[1], $m[2]);
                $selesai = sprintf('%02d:%02d', $m[3], $m[4]);

                if ($selesai > $mulai) {
                    $sesi["{$poliId}|{$kode}|{$i}|{$mulai}|{$selesai}"] = [
                        'poli_id' => $poliId,
                        'poli' => (string) $poli[$poliId]->getAttribute('nama'),
                        'kode_dokter' => $kode,
                        'nama_dokter' => (string) ($item['namadokter'] ?? $item['namaDokter'] ?? $kode),
                        'tanggal' => $hariIni->toDateString(),
                        'hari' => $hariIni->dayOfWeekIso,
                        'mulai' => $mulai,
                        'selesai' => $selesai,
                        'kuota' => min(999, max(0, (int) ($item['kapasitas'] ?? 0))),
                    ];
                }
            }
        }

        return array_values($sesi);
    }

    /**
     * Ganti sesi lokal dengan sesi HFIS, per nakes × poli × hari yang ada di HFIS.
     *
     * @return array{0: int, 1: int} [sesi diterapkan, dilewati karena dokternya belum ada]
     */
    public static function terapkan(Carbon $tanggal, ?Nakes $hanya = null): array
    {
        $nakes = $hanya ? collect([$hanya]) : Nakes::where('arsip', false)->whereNotNull('kode_bpjs')->get();
        $id = $nakes->mapWithKeys(fn (Nakes $n) => [mb_strtolower((string) $n->getAttribute('kode_bpjs')) => (string) $n->getKey()]);
        $sesi = collect(self::pekan($tanggal));

        if ($hanya) {
            $sesi = $sesi->filter(fn (array $s) => $id->has(mb_strtolower($s['kode_dokter'])));
        }

        [$dikenal, $asing] = $sesi->partition(fn (array $s) => $id->has(mb_strtolower($s['kode_dokter'])));

        foreach ($dikenal->groupBy(fn (array $s) => $id[mb_strtolower($s['kode_dokter'])].'|'.$s['poli_id'].'|'.$s['hari']) as $kunci => $baru) {
            [$nakesId, $poliId, $hari] = explode('|', (string) $kunci);
            NakesJadwal::where(['nakes_id' => $nakesId, 'poli_id' => $poliId, 'hari' => $hari])->delete();

            foreach ($baru as $s) {
                NakesJadwal::create(['nakes_id' => $nakesId, ...collect($s)->only('poli_id', 'hari', 'mulai', 'selesai', 'kuota')->all()]);
            }
        }

        return [$dikenal->count(), $asing->count()];
    }
}
