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

## Coba demo

Demo bisa diakses di **https://demo.simpusnusantara.id/login**. Login memakai **email**:

| Peran | Email | Password | Modul |
| --- | --- | --- | --- |
| Admin | `admin@simpus.test` | `admin123` | Semua modul |
| Loket | `loket1@simpus.test` | `simpus123` | Pendaftaran, layar antrean |
| Perawat | `sari.b@simpus.test` | `simpus123` | Antrean, pemeriksaan |
| Dokter | `rina.k@simpus.test` | `simpus123` | Antrean, pemeriksaan |
| Laboratorium | `lab1@simpus.test` | `simpus123` | Laboratorium |
| Apotek | `dian.a@simpus.test` | `simpus123` | Farmasi dan stok |
| Kasir | `kasir1@simpus.test` | `simpus123` | Kasir |
| Kepala Puskesmas | `kepala1@simpus.test` | `simpus123` | Laporan |

Demo berisi 700 pasien dan 100 kunjungan contoh dengan berbagai status. Semua data fiktif, dan demo dapat di-reset sewaktu-waktu. **Jangan memasukkan data pasien asli.**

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

Kunjungan dikirim ke SatuSehat (FHIR R4) sesuai urutan ketergantungan resource. Pengiriman sudah mencakup **11 resource**:

| Kelompok | Resource |
| --- | --- |
| Kunjungan dan klinis | Encounter, Observation (tanda vital), Condition (diagnosa), Procedure (tindakan), ClinicalImpression |
| Laboratorium | ServiceRequest, Specimen, Observation (hasil per parameter), DiagnosticReport |
| Farmasi | Medication, MedicationRequest, MedicationDispense |

- IHS pasien dan tenaga kesehatan dicari otomatis lewat NIK. Lokasi (Location) poli dan gudang bisa disinkronkan.
- Halaman monitoring menyiapkan **19 jenis resource**. Delapan di antaranya belum dikirim: Composition, AllergyIntolerance, ImagingStudy, Immunization, QuestionnaireResponse, MedicationStatement, CarePlan, dan EpisodeOfCare.
- Setiap resource punya status terkirim, gagal, atau dilewati. Pengiriman yang gagal bisa diulang per kunjungan, dan kirim ulang tidak membuat data ganda.
- Kode terminologi (LOINC, KFA, ICD-9/ICD-10) harus valid di lingkungan tujuan. Pemetaan LOINC lab dan KFA obat diisi lewat master data.

## Bridging BPJS (PCare dan Antrean FKTP)

Kredensial BPJS (Cons ID, secret key, user key PCare dan Antrol, kode PPK) diatur per puskesmas di Konfigurasi, lengkap dengan uji koneksi.

**Sudah ada**
- **Cek peserta:** saat mendaftarkan pasien, data peserta diambil dari PCare lewat NIK atau No. Kartu. Nama, jenis kelamin, tanggal lahir, golongan darah, dan status aktif terisi otomatis.
- **Referensi PCare:** poli, dokter, tindakan, dan obat (DPHO) dapat ditarik lalu diterapkan ke master data, sehingga poli dan nakes punya kode BPJS.
- **Jadwal dokter (HFIS):** jadwal praktik 7 hari dari Antrean FKTP bisa ditarik dan diterapkan ke jadwal nakes.

**Pengiriman ke PCare** (untuk kunjungan berjaminan BPJS di poli ber-kode BPJS)
Berjalan otomatis di antrean kerja (`php artisan queue:work`), berurutan dan idempoten:

| Langkah | Kapan | Endpoint |
| --- | --- | --- |
| Antrean FKTP | saat pendaftaran atau antrean Mobile JKN dibuat | `antrean/add` |
| Cek peserta | sebelum pendaftaran (aktif, faskes tingkat 1, flag Prolanis) | `peserta/{noKartu}` |
| Pendaftaran | asesmen selesai | `POST pendaftaran` |
| Kunjungan | pemeriksaan dokter selesai dan dikunci | `POST kunjungan` (`PUT` bila sudah ada nomornya) |
| Tindakan, obat, MCU | setelah nomor kunjungan ada (MCU hanya Prolanis HT) | `tindakan`, `obat/kunjungan`, `MCU` |
| Panggil, tidak hadir, batal | saat petugas memanggil atau membatalkan antrean | `antrean/panggil`, `antrean/batal` |

- Kegagalan sementara (BPJS tak terjangkau, 5xx) dicoba ulang otomatis dengan jeda; kesalahan data (412) dicatat dengan rincian kolomnya dan tidak diulang otomatis.
- Pendaftaran atau kunjungan yang sudah ada di BPJS (412) dipulihkan nomornya dari PCare, tidak dikirim ganda.
- Semua langkah terlihat di Konfigurasi → **Monitoring PCare**, lengkap dengan kirim ulang per kunjungan.
- Tindakan hanya dikirim bila kode tarif berupa kode PCare (5 karakter), obat bila kodenya minimal 8 karakter. Selain itu dilewati dan tercatat.

**i-Care JKN:** dokter atau perawat membuka riwayat pelayanan peserta dari halaman Pemeriksaan (tombol **Riwayat i-Care**). Riwayat tampil di situs BPJS dan tidak disimpan di SIMPUS; setiap akses tercatat di audit. Memakai Cons ID, secret key, user key, dan akun PCare.

Data pasien baru dari Mobile JKN dilengkapi otomatis dari BPJS (golongan darah, telepon) dan SatuSehat (nomor IHS, telepon, alamat, wilayah) lewat antrean kerja, hanya untuk kolom yang masih kosong.

**Mobile JKN** (BPJS memanggil SIMPUS): daftarkan alamat `https://<domain>/api/wsftkp` (mendukung alamat katalog BPJS `antrean`, `antrean/status`, `antrean/batal` serta versi `v1`/`v2`) beserta username dan password yang diisi di Pengaturan BPJS → Mobile JKN.
- `GET auth` (header `x-username`, `x-password`) menghasilkan token (header `x-token`, berlaku 1 jam).
- `POST v1|v2/ambilantrean`, `GET v1|v2/antrean/status/{poli}/{tanggal}`, `GET antrean/sisapeserta/{kartu}/{poli}/{tanggal}`, `PUT v1|v2/antrean/batal`, `POST peserta`.
- Antrean Mobile JKN masuk sebagai kunjungan berstatus "Belum Check-in", mengikuti jadwal dan kuota HFIS, lalu dikabarkan ke Antrean FKTP.

**Belum ada**
- Layar isian faskes tujuan rujukan vertikal (`pemeriksaan.rujukan_pcare`) dan kode alergi PCare; selama kosong, rujuk vertikal gagal dengan pesan jelas dan alergi dikirim "00".
- Hapus pendaftaran atau kunjungan di PCare (sengaja tidak ada, mengikuti KlikSimpus).
- Kunjungan rawat inap (`kdTkp` 20) baru berupa kolom dan pemetaan status pulang.
- Kode referensi PCare (status pulang selain berobat jalan dan rujuk vertikal) perlu dicocokkan dengan referensi BPJS di Development sebelum Production.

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

### Layar antrean seketika (Laravel Reverb)

Set `BROADCAST_CONNECTION=reverb` dan isi `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` di `.env` (atau jalankan `php artisan reverb:install`), lalu:

```bash
php artisan reverb:start    # port 8080
```

Di server, jalankan perintah itu lewat Supervisor atau systemd, buka portnya (atau lewatkan lewat proxy, lihat `REVERB_BROWSER_*` di `.env.example`), dan jalankan `php artisan reverb:restart` setiap kali deploy. Tanpa Reverb layar tetap berjalan, memeriksa panggilan tiap 3 detik.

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
