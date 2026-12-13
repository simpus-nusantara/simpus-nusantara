<?php

namespace App\Enums;

/** Satu-satunya tempat yang menentukan perpindahan tahap kunjungan (SPEC §3). */
enum TahapKunjungan: string
{
    case Online = 'online';
    case Terdaftar = 'terdaftar';
    case Asesmen = 'asesmen';
    case Menunggu = 'menunggu';
    case Dipanggil = 'dipanggil';
    case Diperiksa = 'diperiksa';
    case Farmasi = 'farmasi';
    case Kasir = 'kasir';
    case Selesai = 'selesai';
    case Batal = 'batal';
    case TidakHadir = 'tidak_hadir';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Belum Check-in',
            self::Asesmen => 'Menunggu Asesmen',
            self::Menunggu => 'Menunggu Dokter',
            self::Farmasi => 'Menunggu Farmasi',
            self::Kasir => 'Menunggu Kasir',
            self::TidakHadir => 'Tidak Hadir',
            default => $this->name,
        };
    }

    public function bolehKe(self $tujuan): bool
    {
        return in_array($tujuan, match ($this) {
            self::Online => [self::Terdaftar, self::TidakHadir, self::Batal],
            self::Terdaftar => [self::Asesmen, self::Batal],
            self::Asesmen => [self::Menunggu, self::Batal],
            self::Menunggu => [self::Dipanggil, self::Batal],
            // Pemeriksaan, farmasi, dan kasir menambah perpindahannya di tahap berikutnya.
            default => [],
        }, true);
    }

    /**
     * Tombol alur di daftar: [tujuan, label, kelas].
     *
     * @return list<array{0: self, 1: string, 2: string}>
     */
    public function tombol(): array
    {
        return match ($this) {
            self::Online => [[self::Terdaftar, 'Check-in', 'p'], [self::TidakHadir, 'Tidak Hadir', 'd']],
            self::Terdaftar => [[self::Asesmen, 'Panggil Asesmen', 'p']],
            self::Asesmen => [[self::Menunggu, 'Asesmen Selesai', 'p']],
            self::Menunggu => [[self::Dipanggil, 'Panggil', 'p']],
            default => [],
        };
    }
}
