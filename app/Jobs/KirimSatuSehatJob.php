<?php

namespace App\Jobs;

use App\Models\Kunjungan;
use App\SatuSehat\Client;
use App\SatuSehat\PengirimKunjungan;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;

/** Mengirim data satu kunjungan ke SatuSehat secara asinkron dengan isolasi puskesmas. */
class KirimSatuSehatJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(
        public string $puskesmasId,
        public string $kunjunganId,
    ) {}

    /** Jadwalkan pengiriman hanya bila integrasi SatuSehat aktif pada puskesmas terkait. */
    public static function jadwalkan(Kunjungan $kunjungan): void
    {
        if (Client::buat() === null) {
            return;
        }

        $puskesmasId = (string) ($kunjungan->getAttribute('puskesmas_id') ?: Context::get('puskesmas_id'));
        $kunjunganId = (string) ($kunjungan->getAttribute('lab_permintaan') && $kunjungan->getAttribute('rujukan_dari_id')
            ? $kunjungan->getAttribute('rujukan_dari_id')
            : $kunjungan->getKey());

        if ($puskesmasId === '' || $kunjunganId === '') {
            return;
        }

        self::dispatch($puskesmasId, $kunjunganId)->afterCommit();
    }

    public function handle(): void
    {
        Context::add('puskesmas_id', $this->puskesmasId);

        $client = Client::buat();
        if ($client === null) {
            return;
        }

        $kunjungan = Kunjungan::find($this->kunjunganId);
        if ($kunjungan === null) {
            return;
        }

        (new PengirimKunjungan($client))->kirim($kunjungan);
    }
}
