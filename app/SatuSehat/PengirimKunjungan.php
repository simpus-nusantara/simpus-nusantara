<?php

namespace App\SatuSehat;

use App\Enums\TahapKunjungan;
use App\Models\Asesmen;
use App\Models\Gudang;
use App\Models\Kunjungan;
use App\Models\LabKatalog;
use App\Models\LabKatalogParameter;
use App\Models\LabTindakan;
use App\Models\Nakes;
use App\Models\Obat;
use App\Models\Pasien as PasienModel;
use App\Models\Pemeriksaan;
use App\Models\SatuSehatResource;
use App\Models\Tarif;
use App\SatuSehat\Builder\ClinicalImpressionBuilder;
use App\SatuSehat\Builder\ConditionBuilder;
use App\SatuSehat\Builder\EncounterBuilder;
use App\SatuSehat\Builder\FarmasiBuilder;
use App\SatuSehat\Builder\LabBuilder;
use App\SatuSehat\Builder\ObservationBuilder;
use App\SatuSehat\Builder\ProcedureBuilder;
use App\SatuSehat\Master\LocationSync;
use App\SatuSehat\Master\MedicationSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Orkestrator pengiriman data satu kunjungan ke SatuSehat sesuai urutan ketergantungan (DAG). */
class PengirimKunjungan
{
    private const NIK_KOSONG = '0000000000000000';

    private int $terkirim = 0;

    private int $gagal = 0;

    private int $dilewati = 0;

    public function __construct(private Client $client) {}

    /** @return array{terkirim: int, gagal: int, dilewati: int} */
    public function kirim(Kunjungan $kunjungan): array
    {
        $kunjungan->loadMissing(['pasien', 'poli.gudang', 'nakes', 'puskesmas', 'registrasi.asesmen.nakes', 'pemeriksaan.pemberiLayanan', 'pemeriksaan.petugasFarmasi']);

        // Kunjungan laboratorium memakai Encounter kunjungan poliklinik pengorder (rujukan_dari_id).
        if ($kunjungan->getAttribute('lab_permintaan') && $kunjungan->getAttribute('rujukan_dari_id')) {
            $asal = Kunjungan::find($kunjungan->getAttribute('rujukan_dari_id'));
            if ($asal !== null) {
                return $this->kirim($asal);
            }
        }

        if (in_array($kunjungan->tahap, [TahapKunjungan::Batal, TahapKunjungan::TidakHadir], true)) {
            return $this->ringkasan();
        }

        $zona = (string) ($kunjungan->puskesmas?->getAttribute('zona_waktu') ?: config('app.timezone', 'Asia/Jakarta'));
        $pasien = $kunjungan->pasien;
        $pemeriksaan = $kunjungan->pemeriksaan;
        $dokter = $pemeriksaan?->pemberiLayanan ?? $kunjungan->nakes;

        $patientIhs = $this->pastikanPasienIhs($pasien);
        if ($patientIhs === null) {
            $this->catatStatus((string) $kunjungan->getKey(), 'Encounter', 'kunjungan', (string) $kunjungan->getKey(), '', SatuSehatResource::STATUS_GAGAL, 'IHS pasien belum tersedia (NIK kosong atau tidak ditemukan di SatuSehat).');

            return $this->ringkasan();
        }

        $practitionerIhs = $this->pastikanNakesIhs($dokter);
        if ($practitionerIhs === null || $dokter === null) {
            $this->catatStatus((string) $kunjungan->getKey(), 'Encounter', 'kunjungan', (string) $kunjungan->getKey(), '', SatuSehatResource::STATUS_GAGAL, 'IHS dokter/tenaga kesehatan belum tersedia.');

            return $this->ringkasan();
        }

        $loc = LocationSync::pastikanPoli($this->client, $kunjungan->poli);
        if (! $loc['ok'] || empty($loc['location_id'])) {
            $this->catatStatus((string) $kunjungan->getKey(), 'Encounter', 'kunjungan', (string) $kunjungan->getKey(), '', SatuSehatResource::STATUS_GAGAL, $loc['pesan'] ?? 'Location ID poli belum tersedia.');

            return $this->ringkasan();
        }

        $locationId = $loc['location_id'];
        $practitionerNama = (string) $dokter->getAttribute('nama');

        // 1. Encounter (create jika belum ada)
        $encounterPayload = EncounterBuilder::buat($this->client->orgId(), $kunjungan, $patientIhs, $practitionerIhs, $practitionerNama, $locationId, $zona);
        $encounterId = $this->kirimTunggal((string) $kunjungan->getKey(), 'Encounter', 'kunjungan', (string) $kunjungan->getKey(), '', $encounterPayload);

        if ($encounterId === null) {
            return $this->ringkasan();
        }

        // 2. Observation TTV dari Asesmen
        $investigationIds = [];
        $asesmen = $kunjungan->registrasi?->asesmen;
        if ($asesmen instanceof Asesmen) {
            $perawatIhs = $this->pastikanNakesIhs($asesmen->nakes) ?? $practitionerIhs;
            foreach ([...Asesmen::TTV] as $kolom) {
                $obsPayload = ObservationBuilder::ttv($kunjungan, $asesmen, $encounterId, $patientIhs, $perawatIhs, $kolom, $zona);
                if ($obsPayload !== null) {
                    $obsId = $this->kirimTunggal((string) $kunjungan->getKey(), 'Observation', 'asesmen', (string) $asesmen->getKey(), "ttv:{$kolom}", $obsPayload);
                    if ($obsId !== null) {
                        $investigationIds[] = "Observation/{$obsId}";
                    }
                }
            }
        }

        if (! $pemeriksaan instanceof Pemeriksaan) {
            return $this->ringkasan();
        }

        // 3. Condition (Diagnosa ICD-10)
        $kondisiList = [];
        $diagnosaUtama = null;
        $diagnosaItems = is_array($pemeriksaan->getAttribute('diagnosa')) ? $pemeriksaan->getAttribute('diagnosa') : [];

        foreach ($diagnosaItems as $i => $diag) {
            if (! is_array($diag) || empty($diag['kode'])) {
                continue;
            }
            $diagItem = ['kode' => (string) $diag['kode'], 'nama' => (string) ($diag['nama'] ?? $diag['kode']), 'jenis' => (string) ($diag['jenis'] ?? 'Sekunder')];
            $diagnosaUtama ??= ['kode' => $diagItem['kode'], 'nama' => $diagItem['nama']];
            $condPayload = ConditionBuilder::diagnosis($kunjungan, $encounterId, $patientIhs, $diagItem);
            $condId = $this->kirimTunggal((string) $kunjungan->getKey(), 'Condition', 'pemeriksaan', (string) $pemeriksaan->getKey(), "diagnosa:{$i}", $condPayload);
            if ($condId !== null) {
                $kondisiList[] = ['id' => $condId, 'display' => $diagItem['nama']];
            }
        }

        // 4. Procedure (Tindakan ICD-9-CM)
        $this->kirimTindakan($kunjungan, $pemeriksaan, $encounterId, $patientIhs, $practitionerIhs, $practitionerNama, $diagnosaUtama, $zona);

        // 5. Lab: ServiceRequest -> Specimen -> Observation -> DiagnosticReport
        $diagReportIds = $this->kirimLab($kunjungan, $pemeriksaan, $encounterId, $patientIhs, $practitionerIhs, $practitionerNama, $diagnosaUtama, $zona);
        foreach ($diagReportIds as $drId) {
            $investigationIds[] = "DiagnosticReport/{$drId}";
        }

        // 6 & 7. Farmasi: Medication -> MedicationRequest -> MedicationDispense
        $this->kirimFarmasi($kunjungan, $pemeriksaan, $encounterId, $patientIhs, $practitionerIhs, $practitionerNama, $diagnosaUtama, $zona);

        // 8. ClinicalImpression (Prognosa) saat pemeriksaan terkunci dan ada diagnosa terkirim
        if ($pemeriksaan->getAttribute('terkunci') && $kondisiList !== []) {
            $ciPayload = ClinicalImpressionBuilder::buat(
                $this->client->orgId(),
                $kunjungan,
                $pemeriksaan,
                $encounterId,
                $patientIhs,
                $practitionerIhs,
                array_column($kondisiList, 'id'),
                $investigationIds,
                $diagnosaUtama,
                $zona,
            );
            $this->kirimTunggal((string) $kunjungan->getKey(), 'ClinicalImpression', 'pemeriksaan', (string) $pemeriksaan->getKey(), '', $ciPayload);
        }

        // 9. Update Encounter menjadi finished bila pemeriksaan selesai & tidak tertahan di farmasi
        $resep = is_array($pemeriksaan->getAttribute('resep')) ? $pemeriksaan->getAttribute('resep') : [];
        $siapSelesai = (bool) $pemeriksaan->getAttribute('terkunci')
            && ($resep === [] || $pemeriksaan->getAttribute('obat_diserahkan_at') !== null)
            && in_array($kunjungan->tahap, [TahapKunjungan::Kasir, TahapKunjungan::Selesai], true);

        if ($siapSelesai) {
            $finishedPayload = EncounterBuilder::selesai(
                $this->client->orgId(),
                $encounterId,
                $kunjungan,
                $pemeriksaan,
                $kondisiList,
                $patientIhs,
                $practitionerIhs,
                $practitionerNama,
                $locationId,
                $zona,
            );
            $this->kirimTunggal((string) $kunjungan->getKey(), 'Encounter', 'kunjungan', (string) $kunjungan->getKey(), '', $finishedPayload, izinkanPut: true);
        }

        return $this->ringkasan();
    }

    /** @param  array{kode: string, nama: string}|null  $diagnosaUtama */
    private function kirimTindakan(
        Kunjungan $kunjungan,
        Pemeriksaan $pemeriksaan,
        string $encounterId,
        string $patientIhs,
        string $practitionerIhs,
        string $practitionerNama,
        ?array $diagnosaUtama,
        string $zona,
    ): void {
        $items = is_array($pemeriksaan->getAttribute('tindakan')) ? $pemeriksaan->getAttribute('tindakan') : [];
        if ($items === []) {
            return;
        }

        $kodes = array_values(array_filter(array_column($items, 'kode')));
        $icd9Map = Tarif::query()->whereIn('kode', $kodes)->pluck('icd9', 'kode');
        $icd9Nama = DB::table('icd9')->whereIn('kode', $icd9Map->filter()->unique()->values()->all())->pluck('nama', 'kode');
        $mulaiIso = Terminologi::waktuIso($pemeriksaan->getAttribute('masuk_at') ?? $kunjungan->getAttribute('created_at') ?? now(), $zona);
        $selesaiIso = Terminologi::waktuIso($pemeriksaan->getAttribute('pulang_at') ?? $pemeriksaan->getAttribute('updated_at') ?? now(), $zona);

        foreach ($items as $i => $tindakan) {
            if (! is_array($tindakan)) {
                continue;
            }
            $kodeTarif = (string) ($tindakan['kode'] ?? '');
            $icd9 = (string) ($tindakan['icd9'] ?? ($icd9Map[$kodeTarif] ?? ''));

            if ($icd9 === '') {
                $this->catatStatus((string) $kunjungan->getKey(), 'Procedure', 'pemeriksaan', (string) $pemeriksaan->getKey(), "tindakan:{$i}", SatuSehatResource::STATUS_DILEWATI, "Tindakan {$tindakan['nama']} belum memiliki kode ICD-9-CM.");
                continue;
            }

            $payload = ProcedureBuilder::buat(
                $kunjungan,
                $encounterId,
                $patientIhs,
                $practitionerIhs,
                $practitionerNama,
                $tindakan,
                $icd9,
                (string) ($icd9Nama[$icd9] ?? $tindakan['nama'] ?? $icd9),
                $diagnosaUtama['kode'] ?? null,
                $diagnosaUtama['nama'] ?? null,
                $mulaiIso,
                $selesaiIso,
            );
            $this->kirimTunggal((string) $kunjungan->getKey(), 'Procedure', 'pemeriksaan', (string) $pemeriksaan->getKey(), "tindakan:{$i}", $payload);
        }
    }

    /**
     * @param  array{kode: string, nama: string}|null  $diagnosaUtama
     * @return list<string>
     */
    private function kirimLab(
        Kunjungan $kunjungan,
        Pemeriksaan $pemeriksaan,
        string $encounterId,
        string $patientIhs,
        string $practitionerIhs,
        string $practitionerNama,
        ?array $diagnosaUtama,
        string $zona,
    ): array {
        $orders = is_array($pemeriksaan->getAttribute('lab_order')) ? $pemeriksaan->getAttribute('lab_order') : [];
        if ($orders === []) {
            return [];
        }

        $kodeTindakan = array_values(array_filter(array_column($orders, 'kode')));
        $masterLab = LabTindakan::query()->whereIn('kode', $kodeTindakan)->get()->keyBy('kode');
        $katalogKodes = $masterLab->pluck('katalog_kode')->filter()->unique()->values()->all();
        $katalog = LabKatalog::query()->whereIn('kode', $katalogKodes)->get()->keyBy('kode');
        $paramKatalog = LabKatalogParameter::query()->whereIn('katalog_kode', $katalogKodes)->orderBy('urut')->get()->groupBy('katalog_kode');
        $diagReportIds = [];

        foreach ($orders as $i => $order) {
            if (! is_array($order)) {
                continue;
            }

            $kode = (string) ($order['kode'] ?? '');
            /** @var LabTindakan|null $tindakan */
            $tindakan = $masterLab->get($kode);
            $katKode = (string) ($tindakan?->getAttribute('katalog_kode') ?? '');
            /** @var LabKatalog|null $kat */
            $kat = $katKode !== '' ? $katalog->get($katKode) : null;
            $loincPanel = trim((string) ($order['loinc_kode'] ?? $kat?->getAttribute('loinc_kode') ?? ''));

            if ($loincPanel === '') {
                $this->catatStatus((string) $kunjungan->getKey(), 'ServiceRequest', 'pemeriksaan', (string) $pemeriksaan->getKey(), "lab:{$i}", SatuSehatResource::STATUS_DILEWATI, "Pemeriksaan lab {$order['nama']} belum memiliki kode LOINC.");
                continue;
            }

            $waktuOrderIso = Terminologi::waktuIso($pemeriksaan->getAttribute('updated_at') ?? now(), $zona);
            $srPayload = LabBuilder::permintaan(
                $this->client->orgId(),
                $kunjungan,
                $encounterId,
                $patientIhs,
                $practitionerIhs,
                $practitionerNama,
                $practitionerIhs,
                $practitionerNama,
                $order,
                $loincPanel,
                $diagnosaUtama ? "{$diagnosaUtama['kode']} - {$diagnosaUtama['nama']}" : null,
                $waktuOrderIso,
                $i,
            );

            $srId = $this->kirimTunggal((string) $kunjungan->getKey(), 'ServiceRequest', 'pemeriksaan', (string) $pemeriksaan->getKey(), "lab:{$i}", $srPayload);
            if ($srId === null) {
                continue;
            }

            $params = is_array($order['parameter'] ?? null) ? $order['parameter'] : [];
            $adaHasil = ($order['status'] ?? '') === 'Selesai' || collect($params)->contains(fn (mixed $p): bool => is_array($p) && trim((string) ($p['hasil'] ?? '')) !== '');

            if (! $adaHasil) {
                continue;
            }

            $waktuHasilIso = Terminologi::waktuIso($pemeriksaan->getAttribute('updated_at') ?? now(), $zona);
            $spesimenTeks = (string) ($tindakan?->getAttribute('spesimen') ?? $kat?->getAttribute('spesimen') ?? '');
            $specPayload = LabBuilder::spesimen($this->client->orgId(), $kunjungan, $patientIhs, $srId, $spesimenTeks, $waktuOrderIso, $waktuHasilIso, $i);
            $specId = $this->kirimTunggal((string) $kunjungan->getKey(), 'Specimen', 'pemeriksaan', (string) $pemeriksaan->getKey(), "lab:{$i}", $specPayload);

            if ($specId === null) {
                continue;
            }

            $katParams = $paramKatalog->get($katKode, collect())->values();
            $obsIds = [];
            $petugasLab = ! empty($order['petugas_nakes_id']) ? Nakes::find($order['petugas_nakes_id']) : null;
            $petugasIhs = $this->pastikanNakesIhs($petugasLab) ?? $practitionerIhs;

            foreach ($params as $j => $p) {
                if (! is_array($p) || trim((string) ($p['hasil'] ?? '')) === '') {
                    continue;
                }
                $loincParam = trim((string) ($p['loinc_kode'] ?? $katParams->get($j)?->getAttribute('loinc_kode') ?? (count($params) === 1 ? $loincPanel : '')));
                if ($loincParam === '') {
                    $this->catatStatus((string) $kunjungan->getKey(), 'Observation', 'pemeriksaan', (string) $pemeriksaan->getKey(), "lab:{$i}:param:{$j}", SatuSehatResource::STATUS_DILEWATI, "Parameter {$p['nama']} belum memiliki kode LOINC.");
                    continue;
                }

                $obsPayload = ObservationBuilder::lab($this->client->orgId(), $kunjungan, $encounterId, $patientIhs, $petugasIhs, $srId, $specId, $p, $loincParam, $waktuHasilIso, "lab:{$i}:param:{$j}");
                $obsId = $this->kirimTunggal((string) $kunjungan->getKey(), 'Observation', 'pemeriksaan', (string) $pemeriksaan->getKey(), "lab:{$i}:param:{$j}", $obsPayload);
                if ($obsId !== null) {
                    $obsIds[] = $obsId;
                }
            }

            if ($obsIds !== [] && ($order['status'] ?? '') === 'Selesai') {
                $drPayload = LabBuilder::laporan($this->client->orgId(), $kunjungan, $encounterId, $patientIhs, $petugasIhs, $loincPanel, (string) ($order['nama'] ?? 'Laboratorium'), $specId, $obsIds, $waktuHasilIso, $i, $srId);
                $drId = $this->kirimTunggal((string) $kunjungan->getKey(), 'DiagnosticReport', 'pemeriksaan', (string) $pemeriksaan->getKey(), "lab:{$i}", $drPayload);
                if ($drId !== null) {
                    $diagReportIds[] = $drId;
                }
            }
        }

        return $diagReportIds;
    }

    /** @param  array{kode: string, nama: string}|null  $diagnosaUtama */
    private function kirimFarmasi(
        Kunjungan $kunjungan,
        Pemeriksaan $pemeriksaan,
        string $encounterId,
        string $patientIhs,
        string $practitionerIhs,
        string $practitionerNama,
        ?array $diagnosaUtama,
        string $zona,
    ): void {
        $resep = is_array($pemeriksaan->getAttribute('resep')) ? $pemeriksaan->getAttribute('resep') : [];
        if ($resep === []) {
            return;
        }

        $obatIds = array_values(array_filter(array_column($resep, 'obat_id')));
        $obatMap = Obat::query()->whereIn('id', $obatIds)->get()->keyBy(fn (Obat $o) => (string) $o->getKey());
        // SatuSehat menolak tanggal tanpa jam pada authoredOn (aturan 10337): kirim dateTime lengkap.
        $authoredOn = Terminologi::waktuIso($pemeriksaan->getAttribute('created_at') ?? now(), $zona);

        $sudahSerah = $pemeriksaan->getAttribute('obat_diserahkan_at') !== null;
        $gudang = null;
        $locFarmasi = null;
        $petugasFarmasiIhs = null;
        $petugasFarmasiNama = $practitionerNama;

        if ($sudahSerah) {
            $gudang = $kunjungan->poli->getAttribute('gudang_id')
                ? Gudang::find($kunjungan->poli->getAttribute('gudang_id'))
                : Gudang::query()->where('arsip', false)->orderBy('created_at')->first();
            if ($gudang instanceof Gudang) {
                $resLoc = LocationSync::pastikanGudang($this->client, $gudang);
                if ($resLoc['ok'] && ! empty($resLoc['location_id'])) {
                    $locFarmasi = $resLoc['location_id'];
                }
            }
            $farmasiNakes = $pemeriksaan->petugasFarmasi;
            $petugasFarmasiIhs = $this->pastikanNakesIhs($farmasiNakes) ?? $practitionerIhs;
            if ($farmasiNakes !== null) {
                $petugasFarmasiNama = (string) $farmasiNakes->getAttribute('nama');
            }
        }

        foreach ($resep as $i => $item) {
            if (! is_array($item) || empty($item['obat_id'])) {
                continue;
            }
            /** @var Obat|null $obat */
            $obat = $obatMap->get((string) $item['obat_id']);
            if ($obat === null) {
                continue;
            }

            $med = MedicationSync::pastikan($this->client, $obat, (string) $kunjungan->getKey());
            if (! $med['ok'] || empty($med['satusehat_id'])) {
                $this->gagal++;
                continue;
            }

            $mrPayload = FarmasiBuilder::resep(
                $this->client->orgId(),
                $kunjungan,
                $encounterId,
                $patientIhs,
                $practitionerIhs,
                $practitionerNama,
                $med['satusehat_id'],
                $obat,
                $item,
                $i,
                $diagnosaUtama,
                $authoredOn,
            );
            $mrId = $this->kirimTunggal((string) $kunjungan->getKey(), 'MedicationRequest', 'pemeriksaan', (string) $pemeriksaan->getKey(), "resep:{$i}", $mrPayload);

            if ($sudahSerah && $mrId !== null) {
                if ($locFarmasi === null || $gudang === null) {
                    $this->catatStatus((string) $kunjungan->getKey(), 'MedicationDispense', 'pemeriksaan', (string) $pemeriksaan->getKey(), "resep:{$i}", SatuSehatResource::STATUS_GAGAL, 'Location ID gudang farmasi belum tersedia.');
                    continue;
                }

                $waktuSiapIso = Terminologi::waktuIso($pemeriksaan->getAttribute('created_at') ?? now(), $zona);
                $waktuSerahIso = Terminologi::waktuIso($pemeriksaan->getAttribute('obat_diserahkan_at'), $zona);

                $mdPayload = FarmasiBuilder::serah(
                    $this->client->orgId(),
                    $kunjungan,
                    $encounterId,
                    $patientIhs,
                    $petugasFarmasiIhs ?? $practitionerIhs,
                    $petugasFarmasiNama,
                    $locFarmasi,
                    (string) $gudang->getAttribute('nama'),
                    $med['satusehat_id'],
                    $mrId,
                    $obat,
                    $item,
                    $i,
                    $waktuSiapIso,
                    $waktuSerahIso,
                );
                $this->kirimTunggal((string) $kunjungan->getKey(), 'MedicationDispense', 'pemeriksaan', (string) $pemeriksaan->getKey(), "resep:{$i}", $mdPayload);
            }
        }
    }

    private function pastikanPasienIhs(PasienModel $pasien): ?string
    {
        $ihs = trim((string) ($pasien->getAttribute('ihs') ?? ''));
        if ($ihs !== '') {
            return $ihs;
        }

        $nik = trim((string) ($pasien->getAttribute('nik') ?? ''));
        if (preg_match('/^\d{16}$/', $nik) !== 1 || $nik === self::NIK_KOSONG) {
            return null;
        }

        $hasil = Pasien::cari($this->client->integrasi(), [
            'nik' => $nik,
            'nama' => (string) $pasien->getAttribute('nama'),
            'tgl_lahir' => $pasien->tgl_lahir->format('Y-m-d'),
        ]);

        $temuan = $hasil['pasien'] ?? [];
        if (count($temuan) === 1 && ! empty($temuan[0]['ihs'])) {
            $pasien->update(['ihs' => $temuan[0]['ihs']]);

            return $temuan[0]['ihs'];
        }

        return null;
    }

    private function pastikanNakesIhs(?Nakes $nakes): ?string
    {
        if ($nakes === null) {
            return null;
        }

        $ihs = trim((string) ($nakes->getAttribute('ihs') ?? ''));
        if ($ihs !== '') {
            return $ihs;
        }

        $nik = trim((string) ($nakes->getAttribute('nik') ?? ''));
        if (preg_match('/^\d{16}$/', $nik) !== 1) {
            return null;
        }

        $hasil = Praktisi::ihsDariNik($this->client->integrasi(), [$nik]);
        $found = $hasil['ihs'][$nik] ?? null;

        if ($found !== null && $found !== '') {
            $nakes->update(['ihs' => $found]);

            return $found;
        }

        return null;
    }

    /** @param  array<string, mixed>  $payload */
    private function kirimTunggal(
        string $kunjunganId,
        string $resourceType,
        string $sumberType,
        string $sumberId,
        string $subKunci,
        array $payload,
        bool $izinkanPut = false,
    ): ?string {
        $hash = hash('sha256', (string) json_encode($payload));

        $rekam = SatuSehatResource::query()->firstOrNew([
            'resource_type' => $resourceType,
            'sumber_type' => $sumberType,
            'sumber_id' => $sumberId,
            'sub_kunci' => $subKunci,
        ]);

        if ($rekam->status === SatuSehatResource::STATUS_TERKIRIM && $rekam->satusehat_id) {
            if (! $izinkanPut || $rekam->payload_hash === $hash) {
                return $rekam->satusehat_id;
            }
        }

        $respons = ($izinkanPut && $rekam->satusehat_id)
            ? $this->client->put($resourceType, $rekam->satusehat_id, $payload)
            : $this->client->post($resourceType, $payload);

        $rekam->fill([
            'kunjungan_id' => $kunjunganId,
            'status' => $respons['ok'] ? SatuSehatResource::STATUS_TERKIRIM : SatuSehatResource::STATUS_GAGAL,
            'percobaan' => $rekam->percobaan + 1,
            'kode_http' => $respons['kode'],
            'pesan_galat' => $respons['pesan'],
            'payload_hash' => $hash,
            // PUT memperbarui resource yang sama: id SatuSehat-nya tidak berganti.
            'satusehat_id' => $respons['ok'] ? ($rekam->satusehat_id ?: ($respons['id'] ?? null)) : $rekam->satusehat_id,
            'terkirim_at' => $respons['ok'] ? now() : $rekam->terkirim_at,
        ])->save();

        if ($respons['ok'] && $rekam->satusehat_id) {
            $this->terkirim++;

            return $rekam->satusehat_id;
        }

        $this->gagal++;

        return null;
    }

    private function catatStatus(
        string $kunjunganId,
        string $resourceType,
        string $sumberType,
        string $sumberId,
        string $subKunci,
        string $status,
        string $pesan,
    ): void {
        $rekam = SatuSehatResource::query()->firstOrNew([
            'resource_type' => $resourceType,
            'sumber_type' => $sumberType,
            'sumber_id' => $sumberId,
            'sub_kunci' => $subKunci,
        ]);

        $rekam->fill([
            'kunjungan_id' => $kunjunganId,
            'status' => $status,
            'pesan_galat' => $pesan,
        ])->save();

        if ($status === SatuSehatResource::STATUS_DILEWATI) {
            $this->dilewati++;
        } else {
            $this->gagal++;
        }
    }

    /** @return array{terkirim: int, gagal: int, dilewati: int} */
    private function ringkasan(): array
    {
        return ['terkirim' => $this->terkirim, 'gagal' => $this->gagal, 'dilewati' => $this->dilewati];
    }
}
