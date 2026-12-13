<?php

namespace App\Enums;

enum Modul: string
{
    case Pendaftaran = 'pendaftaran';
    case Antrean = 'antrean';
    case Pemeriksaan = 'pemeriksaan';
    case Lab = 'lab';
    case Farmasi = 'farmasi';
    case Kasir = 'kasir';
    case Laporan = 'laporan';
    case Display = 'display';
    case Konfigurasi = 'konfigurasi';
    case Log = 'log';

    public function label(): string
    {
        return match ($this) {
            self::Pendaftaran => 'Pendaftaran & Kunjungan',
            self::Antrean => 'Antrean Poli',
            self::Lab => 'Laboratorium',
            self::Farmasi => 'Farmasi & Stok',
            self::Display => 'Layar Antrean',
            self::Log => 'Log Aktivitas',
            default => $this->name,
        };
    }
}
