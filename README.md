<p align="center">
  <img src="public/SIMPUS%20Nusantara%20Across%20Every%20Screen.png" alt="SIMPUS Nusantara di HP, laptop, dan tablet" width="900">
</p>

<h1 align="center">SIMPUS Nusantara</h1>

<p align="center">Sistem informasi puskesmas dan rekam medis elektronik, dari pendaftaran sampai laporan ke Dinas Kesehatan.</p>

<p align="center">
  <a href="LICENSE"><img alt="Lisensi AGPL-3.0" src="https://img.shields.io/badge/lisensi-AGPL--3.0-blue.svg"></a>
  <img alt="Open source" src="https://img.shields.io/badge/open%20source-ya-brightgreen.svg">
</p>

## Tentang

**SIMPUS Nusantara adalah proyek open source** berlisensi [GNU AGPL-3.0](LICENSE). Siapa pun boleh memakai, mempelajari, mengubah, dan membagikannya, termasuk puskesmas, dinas kesehatan, dan pengembang. Jika Anda menjalankan versi yang sudah diubah sebagai layanan di jaringan, kode sumber hasil perubahannya wajib tersedia bagi penggunanya.

SIMPUS Nusantara membantu puskesmas mengelola alur pelayanan pasien dalam satu aplikasi web: pendaftaran, antrean poli, pemeriksaan dokter, laboratorium, farmasi, kasir, hingga laporan sesuai Permenkes Nomor 31 Tahun 2019 tentang Sistem Informasi Puskesmas. Satu instalasi dapat melayani banyak puskesmas, dan data setiap puskesmas terisolasi satu sama lain.

## Alur pelayanan

```
Pendaftaran → Asesmen → Antrean poli → Pemeriksaan dokter ─┬→ Farmasi ─┬→ Kasir → Selesai
                                                            ├→ Order lab → kunjungan ke Laboratorium
                                                            └→ Rujuk internal ke poli lain
```

Pasien umum dengan tagihan lebih dari nol melewati kasir; pasien lain langsung selesai setelah layanan terakhir.

## Modul

| Modul | Fungsi |
| --- | --- |
| Pendaftaran & Kunjungan | Data pasien, registrasi, daftar kunjungan, panggil antrean (suara dan layar ruang tunggu) |
| Antrean Poli | Antrean per poli, asesmen awal, rujukan internal |
| Pemeriksaan | Keluhan, diagnosa ICD-10, tindakan (ICD-9-CM), resep, order lab multi-pilih, autosave |
| Laboratorium | Permintaan lab per kunjungan, input hasil per parameter dengan nilai rujukan, cetak hasil A4 |
| Farmasi & Stok | Resep masuk, data obat, gudang, distribusi, stok opname, penerimaan barang |
| Kasir | Rincian tagihan, pembayaran, kwitansi HTML yang bisa dicetak |
| Laporan | Laporan Permenkes 31/2019 (lihat bawah) |
| Layar Antrean | Tampilan antrean untuk ruang tunggu |
| Konfigurasi | Puskesmas, poli, nakes, jadwal, tarif, pengguna, integrasi BPJS dan SatuSehat |
| Log & Audit Trail | Jejak aktivitas pengguna; data klinis tidak pernah dihapus permanen |

Hak akses diatur per peran: Admin, Loket, Perawat, Dokter, Lab, Apotek, Kasir, dan Kepala Puskesmas.

## Laporan Permenkes 31/2019

- **Formulir 1:** laporan tahunan data dasar (identitas, wilayah kerja, manajemen, bangunan dan prasarana, ruangan). Bagian SDM, alat kesehatan, dan sasaran program belum ada.
- **Formulir 10–15, 17:** dihitung otomatis dari data kunjungan (pelayanan puskesmas, kesakitan umum, kesakitan menurut gejala/penyebab, gigi dan mulut, kesakitan terbanyak, kematian, mingguan penyakit potensi KLB). **Formulir 16 (LPLPO)** baru bagian pemakaian obat dan jumlah resep.
- **Formulir 2–9, 18–20:** formulir isian manual per periode, karena datanya belum dicatat di SIMPUS. Kolom per desa/kelurahan diringkas menjadi total wilayah kerja.
- Semua laporan dapat dicetak ke A4. Rekap bulanan juga tersedia.

## Integrasi SatuSehat

Kunjungan dapat dikirim ke SatuSehat (FHIR R4): Encounter, Observation (tanda vital dan hasil lab), Condition, Procedure, ServiceRequest, Specimen, DiagnosticReport, Medication, MedicationRequest, MedicationDispense, dan ClinicalImpression. Status pengiriman dipantau di halaman monitoring, dan pengiriman yang gagal dapat diulang. Kode terminologi (LOINC, KFA, ICD-9/10) harus valid di lingkungan tujuan.

## Teknologi

- Laravel 13, PHP 8.4, MySQL 8.4
- Blade dan Alpine.js, CSS desain dan Tailwind (tanpa preflight), Vite
- Pest untuk tes

## Menjalankan di komputer lokal

Prasyarat: PHP 8.4, Composer, Node.js, MySQL.

```bash
composer install
cp .env.example .env        # atur koneksi DB_*
php artisan key:generate
php artisan migrate --seed  # data referensi; akun demo hanya di lingkungan local
npm install && npm run build
php artisan serve           # http://localhost:8000
```

Di lingkungan `local`, seeder membuat puskesmas demo dan akun untuk tiap peran (lihat `database/seeders/DatabaseSeeder.php`). Di produksi, hanya data referensi (wilayah, ICD-10, ICD-9-CM, katalog lab) yang di-seed. Buat puskesmas dan akun admin pertama secara manual.

## Pengembangan

```bash
composer lint   # gaya kode
composer test   # seluruh tes
```

Konvensi kode ada di [AGENTS.md](AGENTS.md): controller tipis, validasi di Form Request, istilah domain berbahasa Indonesia, dan setiap fitur disertai tes, termasuk isolasi data antar puskesmas.

## Berkontribusi

Kontribusi sangat diterima, baik laporan masalah (issue), usulan fitur, maupun pull request.

1. Fork repositori ini dan buat branch dari `main`.
2. Ikuti konvensi di [AGENTS.md](AGENTS.md), sertakan tes untuk setiap perubahan, lalu jalankan `composer lint` dan `composer test`.
3. Kirim pull request dengan deskripsi singkat tentang apa dan mengapa.

Jangan menyertakan data pasien asli, kredensial, atau file `.env` dalam issue maupun pull request.

## Maintainer

<a href="https://github.com/nurisakbar"><img src="https://github.com/nurisakbar.png?size=120" alt="Nuris Akbar" width="120" align="left" hspace="12"></a>

**Nuris Akbar** ([@nurisakbar](https://github.com/nurisakbar))<br>
Repositori: [github.com/simpus-nusantara/simpus-nusantara](https://github.com/simpus-nusantara/simpus-nusantara)

<br clear="left">

## Lisensi

Dirilis di bawah [GNU Affero General Public License v3.0 atau yang lebih baru](LICENSE).

## Acuan

- [Permenkes Nomor 31 Tahun 2019 tentang Sistem Informasi Puskesmas](https://peraturan.go.id)
- Dokumentasi SatuSehat Platform (Kementerian Kesehatan)
