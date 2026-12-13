<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pelacakan pengiriman dan UUID balasan tiap resource FHIR SatuSehat per puskesmas.
 *
 * @property string $puskesmas_id
 * @property string|null $kunjungan_id
 * @property string $resource_type
 * @property string $sumber_type
 * @property string $sumber_id
 * @property string $sub_kunci
 * @property string|null $satusehat_id
 * @property string $status
 * @property int $percobaan
 * @property int|null $kode_http
 * @property string|null $pesan_galat
 * @property string|null $payload_hash
 * @property Carbon|null $terkirim_at
 */
#[Table('satusehat_resource')]
#[Fillable([
    'kunjungan_id',
    'resource_type',
    'sumber_type',
    'sumber_id',
    'sub_kunci',
    'satusehat_id',
    'status',
    'percobaan',
    'kode_http',
    'pesan_galat',
    'payload_hash',
    'terkirim_at',
])]
class SatuSehatResource extends Model
{
    use BelongsToPuskesmas, HasUuids;

    public const STATUS_MENUNGGU = 'menunggu';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_TERKIRIM = 'terkirim';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_DILEWATI = 'dilewati';

    /** Urutan 19 resource FHIR sesuai ringkasan transaksi SatuSehat. */
    public const DAFTAR_RESOURCE = [
        'Encounter',
        'Condition',
        'Observation',
        'Procedure',
        'Composition',
        'Medication',
        'MedicationRequest',
        'MedicationDispense',
        'AllergyIntolerance',
        'ImagingStudy',
        'ServiceRequest',
        'ClinicalImpression',
        'Immunization',
        'QuestionnaireResponse',
        'MedicationStatement',
        'CarePlan',
        'Specimen',
        'DiagnosticReport',
        'EpisodeOfCare',
    ];

    /** @return BelongsTo<Kunjungan, $this> */
    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    protected function casts(): array
    {
        return [
            'percobaan' => 'integer',
            'kode_http' => 'integer',
            'terkirim_at' => 'datetime',
        ];
    }
}
