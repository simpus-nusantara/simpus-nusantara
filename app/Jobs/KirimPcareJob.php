<?php

namespace App\Jobs;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Bpjs\Pcare\PengirimPcare;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Puskesmas;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use RuntimeException;

/** Mengirim satu kunjungan ke PCare / Antrean FKTP di antrean kerja, terisolasi per puskesmas. */
class KirimPcareJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 180, 600];

    /** @param  string  $aksi kirim | panggil | tidak_hadir | batal */
    public function __construct(
        public string $puskesmasId,
        public string $kunjunganId,
        public string $aksi = 'kirim',
    ) {}

    /** Jadwalkan hanya bila bridging BPJS aktif untuk puskesmas ini. */
    public static function jadwalkan(Kunjungan $kunjungan, string $aksi = 'kirim'): void
    {
        $puskesmasId = (string) ($kunjungan->getAttribute('puskesmas_id') ?: Context::get('puskesmas_id'));

        if ($puskesmasId === '' || ($kunjungan->getAttribute('jaminan') !== 'BPJS') || $kunjungan->getAttribute('lab_permintaan')) {
            return;
        }

        if ((Integrasi::untuk('bpjs')->pengaturan['status'] ?? '') !== 'Aktif') {
            return;
        }

        self::dispatch($puskesmasId, (string) $kunjungan->getKey(), $aksi)->afterCommit();
    }

    public function handle(): void
    {
        Context::add('puskesmas_id', $this->puskesmasId);

        $kunjungan = Kunjungan::find($this->kunjunganId);
        if ($kunjungan === null) {
            return;
        }

        try {
            $pengirim = new PengirimPcare(BpjsClient::buat(), Puskesmas::find($this->puskesmasId)?->telepon);
        } catch (BpjsException) {
            return; // Bridging dinonaktifkan atau belum lengkap: tidak ada yang bisa dicoba ulang.
        }

        if ($this->aksi !== 'kirim') {
            $pengirim->statusAntrean($kunjungan, $this->aksi);

            return;
        }

        $pengirim->kirim($kunjungan);

        // Kegagalan sementara (BPJS tak terjangkau / 5xx) dicoba lagi dengan jeda; kegagalan data tidak.
        if ($pengirim->perluUlang) {
            throw new RuntimeException('BPJS belum dapat dijangkau; pengiriman dicoba ulang.');
        }
    }
}
