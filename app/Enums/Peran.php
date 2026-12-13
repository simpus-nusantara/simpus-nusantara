<?php

namespace App\Enums;

/** Satu-satunya tempat yang menentukan peran boleh membuka modul apa (SPEC §2). */
enum Peran: string
{
    case Admin = 'admin';
    case Loket = 'loket';
    case Perawat = 'perawat';
    case Dokter = 'dokter';
    case Lab = 'lab';
    case Apotek = 'apotek';
    case Kasir = 'kasir';
    case Kepala = 'kepala';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin Puskesmas',
            self::Loket => 'Petugas Loket / RM',
            self::Perawat => 'Perawat / Bidan',
            self::Dokter => 'Dokter / Dokter Gigi',
            self::Lab => 'Petugas Laboratorium',
            self::Apotek => 'Apoteker / Farmasi',
            self::Kasir => 'Kasir',
            self::Kepala => 'Kepala Puskesmas',
        };
    }

    /** @return list<Modul> */
    public function modul(): array
    {
        return match ($this) {
            self::Admin => Modul::cases(),
            self::Loket => [Modul::Pendaftaran, Modul::Display],
            self::Perawat, self::Dokter => [Modul::Antrean, Modul::Pemeriksaan],
            self::Lab => [Modul::Lab],
            self::Apotek => [Modul::Farmasi],
            self::Kasir => [Modul::Kasir],
            self::Kepala => [Modul::Laporan],
        };
    }

    public function boleh(Modul $modul): bool
    {
        return in_array($modul, $this->modul(), true);
    }
}
