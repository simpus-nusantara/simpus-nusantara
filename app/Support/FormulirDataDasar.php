<?php

namespace App\Support;

/**
 * Struktur Formulir 1 "Laporan Tahunan Data Dasar Puskesmas" (Lampiran Permenkes 31/2019, hal. 21-34).
 * Baris: ['k' => kunci, 'l' => uraian, 'j' => angka|teks|tgl|pilih|banyak, 'o' => opsi, 's' => satuan] atau ['h' => subjudul].
 * Bagian lanjutan formulir (SDM, alat kesehatan, sasaran) belum dimasukkan.
 */
class FormulirDataDasar
{
    private const ADA = ['1' => 'Ada', '2' => 'Tidak ada'];

    private const KONDISI = ['1' => 'Baik', '2' => 'Rusak ringan', '3' => 'Rusak sedang', '4' => 'Rusak berat'];

    private const MUTU = ['1' => 'Baik', '2' => 'Cukup', '3' => 'Kurang'];

    private const SYARAT = ['1' => 'Ada, memenuhi syarat', '2' => 'Ada, tidak memenuhi syarat', '3' => 'Tidak ada'];

    private const FUNGSI = ['1' => 'Ada dan baik', '2' => 'Ada, tetapi tidak bisa dipakai/rusak', '3' => 'Tidak ada'];

    /** @return list<array{judul: string, baris: list<array<string, mixed>>}> */
    public static function bagian(): array
    {
        $ada = fn (string $k, string $l): array => ['k' => $k, 'l' => $l, 'j' => 'pilih', 'o' => self::ADA];
        $unit = fn (string $k, string $l, string $s = 'buah'): array => ['k' => $k, 'l' => $l, 'j' => 'angka', 's' => $s];
        $kondisi = fn (string $k, string $l): array => ['k' => $k, 'l' => $l, 'j' => 'pilih', 'o' => self::SYARAT];
        $kendaraan = function (string $k, string $judul, bool $berat3 = true): array {
            return [
                ['h' => $judul],
                ['k' => "{$k}.baik", 'l' => 'Baik', 'j' => 'angka', 's' => 'buah'],
                ['k' => "{$k}.ringan", 'l' => 'Rusak ringan', 'j' => 'angka', 's' => 'buah'],
                ['k' => "{$k}.berat", 'l' => 'Rusak berat', 'j' => 'angka', 's' => 'buah'],
            ];
        };

        return [
            ['judul' => 'I. Identitas Puskesmas', 'baris' => [
                ['k' => 'id.nama', 'l' => 'Nama puskesmas', 'j' => 'teks'],
                ['k' => 'id.kode', 'l' => 'Kode registrasi puskesmas', 'j' => 'teks'],
                ['k' => 'id.akreditasi', 'l' => 'Status akreditasi', 'j' => 'pilih', 'o' => ['1a' => 'Telah akreditasi: dasar', '1b' => 'Telah akreditasi: madya', '1c' => 'Telah akreditasi: utama', '1d' => 'Telah akreditasi: paripurna', '2' => 'Sedang dalam proses akreditasi', '3' => 'Belum proses akreditasi']],
                ['k' => 'id.akreditasi_tahun', 'l' => 'Tahun terakhir akreditasi', 'j' => 'angka'],
                ['h' => 'Alamat'],
                ['k' => 'id.jalan', 'l' => 'Jalan / komplek', 'j' => 'teks'],
                ['k' => 'id.desa', 'l' => 'Desa/kelurahan', 'j' => 'teks'],
                ['k' => 'id.kecamatan', 'l' => 'Kecamatan', 'j' => 'teks'],
                ['k' => 'id.kabupaten', 'l' => 'Kabupaten/kota', 'j' => 'teks'],
                ['k' => 'id.provinsi', 'l' => 'Provinsi', 'j' => 'teks'],
                ['k' => 'id.kodepos', 'l' => 'Kode pos', 'j' => 'teks'],
                ['k' => 'id.telepon', 'l' => 'Telepon', 'j' => 'teks'],
                ['k' => 'id.fax', 'l' => 'Fax', 'j' => 'teks'],
                ['k' => 'id.email', 'l' => 'Email', 'j' => 'teks'],
                ['k' => 'id.koordinat', 'l' => 'Titik koordinat (LU/LS/BT)', 'j' => 'teks'],
                ['k' => 'id.kategori_wilayah', 'l' => 'Kategori puskesmas berdasarkan karakteristik wilayah', 'j' => 'pilih', 'o' => ['1' => 'Perkotaan', '2' => 'Perdesaan', '3' => 'Terpencil', '4' => 'Sangat terpencil']],
                ['k' => 'id.kategori_layanan', 'l' => 'Kategori puskesmas berdasarkan kemampuan penyelenggaraan', 'j' => 'pilih', 'o' => ['1' => 'Rawat inap', '2' => 'Non rawat inap']],
            ]],
            ['judul' => 'II. Wilayah Kerja Puskesmas', 'baris' => [
                ['k' => 'wk.luas', 'l' => 'Luas wilayah kerja', 'j' => 'angka', 's' => 'km²'],
                ['k' => 'wk.penduduk', 'l' => 'Jumlah penduduk', 'j' => 'angka', 's' => 'jiwa'],
                ['k' => 'wk.keluarga', 'l' => 'Jumlah keluarga', 'j' => 'angka', 's' => 'keluarga'],
                ['k' => 'wk.keluarga_miskin', 'l' => 'Jumlah keluarga miskin', 'j' => 'angka', 's' => 'keluarga'],
                ['k' => 'wk.desa', 'l' => 'Jumlah desa (seluruhnya)', 'j' => 'angka', 's' => 'desa/kelurahan'],
                ['h' => 'Karakteristik wilayah yang terdapat di wilayah puskesmas'],
                $ada('wk.perumnas', 'Perumnas'), $ada('wk.transmigrasi', 'Kawasan transmigrasi'), $ada('wk.perkebunan', 'Kawasan perkebunan inti rakyat'),
                $ada('wk.nelayan', 'Kawasan nelayan'), $ada('wk.industri', 'Kawasan industri'), $ada('wk.pariwisata', 'Pariwisata'),
                $ada('wk.kepulauan', 'Kawasan kepulauan'), $ada('wk.perbatasan', 'Kawasan perbatasan negara'),
                ['h' => 'Jumlah desa/kelurahan siaga aktif'],
                $unit('wk.siaga_pratama', 'Pratama'), $unit('wk.siaga_madya', 'Madya'), $unit('wk.siaga_purnama', 'Purnama'), $unit('wk.siaga_mandiri', 'Mandiri'),
            ]],
            ['judul' => 'III.A Sumber Daya: Manajemen Puskesmas', 'baris' => [
                ['h' => 'Dokumen perencanaan puskesmas'],
                $ada('mj.rpl', 'Rencana lima tahunan'), $ada('mj.ruk', 'Rencana Usulan Kegiatan (RUK)'), $ada('mj.rpk_tahunan', 'Rencana Pelaksanaan Kegiatan (RPK) tahunan'),
                ['h' => 'Dokumen penggerakan pelaksanaan'],
                $ada('mj.rpk_bulanan', 'RPK bulanan'), $ada('mj.lokmin_bulanan', 'Lokakarya mini bulanan'), $ada('mj.lokmin_triwulan', 'Lokakarya mini triwulan'),
                ['h' => 'Dokumen Penilaian Kinerja Puskesmas (PKP)'],
                $ada('mj.pkp', 'Dokumen PKP'),
                ['k' => 'mj.pkp_layanan', 'l' => 'Hasil pelayanan kesehatan', 'j' => 'pilih', 'o' => self::MUTU],
                ['k' => 'mj.pkp_manajemen', 'l' => 'Hasil manajemen', 'j' => 'pilih', 'o' => self::MUTU],
                $ada('mj.umpan_balik', 'Umpan balik dari Dinas Kesehatan kabupaten/kota yang diterima puskesmas'),
                $ada('mj.pkp_dinas', 'Dokumen PKP yang ditetapkan oleh Dinas Kesehatan kabupaten/kota'),
                ['k' => 'mj.pkp_dinas_layanan', 'l' => 'Hasil pelayanan kesehatan (penetapan dinas)', 'j' => 'pilih', 'o' => self::MUTU],
                ['k' => 'mj.pkp_dinas_manajemen', 'l' => 'Hasil manajemen (penetapan dinas)', 'j' => 'pilih', 'o' => self::MUTU],
            ]],
            ['judul' => 'III.B Sumber Daya: Pelaksanaan Upaya Kesehatan', 'baris' => [
                ['h' => 'UKM esensial'],
                $ada('uk.promkes', 'Pelayanan promosi kesehatan'), $ada('uk.kesling', 'Pelayanan kesehatan lingkungan'),
                $ada('uk.kia_kb', 'Pelayanan kesehatan ibu, anak dan keluarga berencana, termasuk usia sekolah dan remaja'),
                $ada('uk.gizi', 'Pelayanan gizi'), $ada('uk.p2', 'Pelayanan pencegahan dan pengendalian penyakit'),
                ['h' => 'UKM pengembangan'],
                $ada('uk.gigi_masy', 'Pelayanan kesehatan gigi masyarakat'), $ada('uk.tradisional', 'Pelayanan kesehatan tradisional'),
                $ada('uk.olahraga', 'Pelayanan kesehatan olah raga'), $ada('uk.indera', 'Pelayanan kesehatan indera'),
                $ada('uk.kerja', 'Pelayanan kesehatan kerja'), $ada('uk.haji', 'Pelayanan kesehatan haji'),
                ['h' => 'Upaya kesehatan perseorangan'],
                $ada('up.umum', 'Rawat jalan: pemeriksaan umum'), $ada('up.gigi', 'Rawat jalan: kesehatan gigi dan mulut'),
                $ada('up.gawat', 'Pelayanan gawat darurat'), $ada('up.inap', 'Pelayanan rawat inap'),
                $ada('up.odc', 'Pelayanan satu hari (one day care)'), $ada('up.homecare', 'Perawatan di rumah (home care)'),
                ['h' => 'Pelayanan yang harus diselenggarakan untuk melaksanakan upaya kesehatan'],
                $ada('pp.farmasi', 'Pelayanan kefarmasian'), $ada('pp.perkesmas', 'Pelayanan keperawatan kesehatan masyarakat'),
                $ada('pp.lab', 'Pelayanan laboratorium'), ['k' => 'pp.kunjungan_keluarga', 'l' => 'Kunjungan keluarga', 'j' => 'pilih', 'o' => ['1' => 'Dilaksanakan', '2' => 'Tidak dilaksanakan']],
                ['h' => 'Pendekatan keluarga (PIS-PK)'],
                $unit('pk.kk_pis', 'Jumlah keluarga yang telah dilakukan PIS-PK', 'keluarga'), $unit('pk.kk_sehat', 'Keluarga dengan IKS kategori sehat', 'keluarga'),
                $unit('pk.kk_pra', 'Keluarga dengan IKS kategori pra sehat', 'keluarga'), $unit('pk.kk_tidak', 'Keluarga dengan IKS kategori tidak sehat', 'keluarga'),
                $unit('pk.desa_pis', 'Desa/kelurahan yang telah dilakukan PIS-PK', 'desa/kelurahan'), $unit('pk.desa_sehat', 'Desa/kelurahan kategori sehat', 'desa/kelurahan'),
                $unit('pk.desa_pra', 'Desa/kelurahan kategori pra sehat', 'desa/kelurahan'), $unit('pk.desa_tidak', 'Desa/kelurahan kategori tidak sehat', 'desa/kelurahan'),
            ]],
            ['judul' => 'III.C Sumber Daya: Manajemen Sumber Daya', 'baris' => [
                ['k' => 'sd.blud', 'l' => 'Status puskesmas BLUD', 'j' => 'pilih', 'o' => ['1' => 'BLUD', '2' => 'Bukan BLUD']],
                ['h' => 'Kerja sama BPJS'],
                ['k' => 'sd.bpjs', 'l' => 'Puskesmas telah bekerja sama dengan BPJS', 'j' => 'pilih', 'o' => ['1' => 'Ya', '2' => 'Tidak']],
                $unit('sd.kapitasi_per_jiwa', 'Besar kapitasi untuk puskesmas', 'Rp/jiwa'),
                $unit('sd.peserta_jkn', 'Jumlah peserta JKN terdaftar', 'orang'),
                $unit('sd.dana_kapitasi', 'Jumlah dana kapitasi yang diterima selama 1 tahun', 'rupiah'),
                $unit('sd.persen_jasa', 'Persentase alokasi dana kapitasi untuk jasa pelayanan kesehatan', '%'),
                ['k' => 'sd.komponen', 'l' => 'Komponen kegiatan yang dibiayai dana kapitasi untuk dukungan biaya operasional', 'j' => 'banyak', 'o' => ['1' => 'Obat', '2' => 'Alat kesehatan', '3' => 'Bahan medis habis pakai', '4' => 'Dukungan kegiatan operasional pelayanan kesehatan lainnya']],
                ['h' => 'Fasilitas kesehatan tingkat pertama di wilayah kerja yang bekerja sama dengan BPJS'],
                $unit('sd.klinik_pratama', 'Klinik pratama'), $unit('sd.praktik_dokter', 'Tempat praktik mandiri dokter'), $unit('sd.praktik_dokter_gigi', 'Tempat praktik mandiri dokter gigi'),
                ['h' => 'Peserta asuransi kesehatan di wilayah puskesmas'],
                $unit('sd.pbi', 'Peserta JKN: penerima bantuan iuran (PBI)', 'orang'), $unit('sd.non_pbi', 'Peserta JKN: non penerima bantuan iuran', 'orang'), $unit('sd.komersial', 'Peserta asuransi komersial', 'orang'),
            ]],
            ['judul' => 'III.D Bangunan dan Prasarana Puskesmas', 'baris' => [
                ['h' => 'Bangunan puskesmas'],
                ['k' => 'bg.tahun', 'l' => 'Tahun dibangun', 'j' => 'angka'],
                $unit('bg.tanah', 'Luas tanah puskesmas', 'm²'),
                ['k' => 'bg.sertifikat', 'l' => 'Sertifikat tanah', 'j' => 'pilih', 'o' => ['1' => 'SHM', '2' => 'SHGU/SHGB', '3' => 'Girik dan Petok', '4' => 'Acte van Eigendom']],
                ['k' => 'bg.kepemilikan', 'l' => 'Kepemilikan tanah', 'j' => 'pilih', 'o' => ['1' => 'Pemerintah', '2' => 'Adat', '3' => 'Warga', '4' => 'Sewa']],
                $unit('bg.lantai_dasar', 'Luas lantai dasar bangunan', 'm²'), $unit('bg.lantai_total', 'Luas total lantai bangunan', 'm²'),
                $unit('bg.tt_umum', 'Jumlah tempat tidur perawatan umum', 'unit'), $unit('bg.tt_persalinan', 'Jumlah tempat tidur perawatan persalinan', 'unit'),
                ['k' => 'bg.lokasi', 'l' => 'Lokasi gedung puskesmas', 'j' => 'banyak', 'o' => ['1' => 'Ibukota kecamatan', '2' => 'Ibukota kab/kota', '3' => 'Ibukota provinsi', '4' => 'Kota metropolitan', '5' => 'Bukan ibukota kecamatan']],
                ['h' => 'Izin penyelenggaraan puskesmas'],
                ['k' => 'bg.izin_tgl', 'l' => 'Tanggal', 'j' => 'tgl'], ['k' => 'bg.izin_sk', 'l' => 'Nomor SK', 'j' => 'teks'], ['k' => 'bg.izin_oleh', 'l' => 'Oleh', 'j' => 'teks'], ['k' => 'bg.izin_berlaku', 'l' => 'Masa berlaku', 'j' => 'teks'],
                ['h' => 'Registrasi puskesmas'],
                ['k' => 'bg.reg_tgl', 'l' => 'Tanggal', 'j' => 'tgl'], ['k' => 'bg.reg_sk', 'l' => 'Nomor surat penetapan kode', 'j' => 'teks'],
                ['h' => 'Akreditasi puskesmas'],
                ['k' => 'bg.akr_tgl', 'l' => 'Tanggal', 'j' => 'tgl'], ['k' => 'bg.akr_sk', 'l' => 'Nomor SK', 'j' => 'teks'], ['k' => 'bg.akr_oleh', 'l' => 'Oleh', 'j' => 'teks'], ['k' => 'bg.akr_berlaku', 'l' => 'Masa berlaku', 'j' => 'teks'],
                $unit('bg.jarak', 'Jarak pemukiman terjauh ke puskesmas', 'km'), $unit('bg.waktu', 'Waktu tempuh terlama bagi warga menuju puskesmas', 'jam'),
                ['k' => 'bg.akses', 'l' => 'Akses jalan depan gedung puskesmas', 'j' => 'pilih', 'o' => ['1' => 'Aspal/Beton', '2' => 'Tanah', '3' => 'Air', '4' => 'Lainnya']],
                ['k' => 'bg.status_jalan', 'l' => 'Status jalan raya terdekat menuju puskesmas', 'j' => 'pilih', 'o' => ['1' => 'Jalan pusat', '2' => 'Jalan provinsi', '3' => 'Jalan kab/kota', '4' => 'Status lainnya']],
                ['k' => 'bg.kendaraan', 'l' => 'Kendaraan yang dapat melalui jalan depan puskesmas', 'j' => 'banyak', 'o' => ['1' => 'Kendaraan roda 4', '2' => 'Kendaraan bermotor roda 2', '3' => 'Perahu']],
                $unit('bg.rehab_unit', 'Jumlah unit bangunan yang direhabilitasi pada tahun terakhir', 'unit'), ['k' => 'bg.rehab_tahun', 'l' => 'Tahun rehabilitasi', 'j' => 'angka'],
                ['k' => 'bg.rehab_dana', 'l' => 'Sumber dana rehabilitasi puskesmas', 'j' => 'pilih', 'o' => ['1' => 'APBN', '2' => 'APBD propinsi', '3' => 'APBD kab/kota', '4' => 'Hibah', '5' => 'Dll']],
                ['k' => 'bg.keadaan', 'l' => 'Keadaan bangunan puskesmas (Permen PU No. 45 Tahun 2000)', 'j' => 'pilih', 'o' => self::KONDISI],
                ['h' => 'Bangunan puskesmas pembantu (PP)'],
                $unit('bg.pp_baik', 'Baik', 'unit'), $unit('bg.pp_ringan', 'Rusak ringan', 'unit'), $unit('bg.pp_sedang', 'Rusak sedang', 'unit'), $unit('bg.pp_berat', 'Rusak berat', 'unit'),
                ['h' => 'Bangunan rumah dinas tenaga kesehatan'],
                $unit('bg.rd_baik', 'Baik', 'unit'), $unit('bg.rd_ringan', 'Rusak ringan', 'unit'), $unit('bg.rd_sedang', 'Rusak sedang', 'unit'), $unit('bg.rd_berat', 'Rusak berat', 'unit'),
                ['h' => 'Sistem kelistrikan'],
                ['k' => 'pr.listrik', 'l' => 'Sumber listrik', 'j' => 'banyak', 'o' => ['1' => 'PLN', '2' => 'Diesel', '3' => 'Generator', '4' => 'Tenaga surya', '5' => 'Lain']],
                ['k' => 'pr.listrik_waktu', 'l' => 'Waktu ketersediaan listrik', 'j' => 'pilih', 'o' => ['1' => '24 jam/hari', '2' => '<24 jam/hari']],
                $unit('pr.watt', 'Daya listrik terpasang', 'watt'), $unit('pr.genset', 'Jumlah genset yang berfungsi', 'unit'), $unit('pr.genset_watt', 'Kapasitas genset yang berfungsi', 'watt'),
                ['h' => 'Sistem komunikasi'],
                ['k' => 'pr.telp_kabel', 'l' => 'Telepon kabel', 'j' => 'pilih', 'o' => self::FUNGSI], ['k' => 'pr.telp_seluler', 'l' => 'Telepon seluler', 'j' => 'pilih', 'o' => self::FUNGSI],
                ['k' => 'pr.radio', 'l' => 'Radio komunikasi', 'j' => 'pilih', 'o' => self::FUNGSI], ['k' => 'pr.komunikasi_lain', 'l' => 'Alat komunikasi lain', 'j' => 'pilih', 'o' => self::FUNGSI],
                ['k' => 'pr.internet', 'l' => 'Jaringan internet', 'j' => 'pilih', 'o' => self::FUNGSI],
                $unit('pr.komputer', 'Jumlah komputer yang berfungsi baik'),
                ['h' => 'Kendaraan puskesmas keliling'],
                ...$kendaraan('kd.pusling4d', 'Roda 4 double gardan'), ...$kendaraan('kd.pusling4s', 'Roda 4 single gardan'), ...$kendaraan('kd.pusling_air', 'Perairan'),
                ...$kendaraan('kd.motor', 'Sepeda motor'), ...$kendaraan('kd.sepeda', 'Sepeda'), ...$kendaraan('kd.ambulan', 'Ambulan'),
                ['h' => 'Sistem sanitasi'],
                $kondisi('sn.air_bersih', 'Air bersih'),
                ['k' => 'sn.air_24', 'l' => 'Air bersih tersedia 24 jam', 'j' => 'pilih', 'o' => ['1' => 'Ya', '2' => 'Tidak']],
                ['k' => 'sn.sumber_air', 'l' => 'Sumber air bersih', 'j' => 'banyak', 'o' => ['1' => 'PAM', '2' => 'Air tanah', '3' => 'Mata air', '4' => 'Air hujan', '5' => 'Air permukaan', '6' => 'Sumber air lainnya']],
                $kondisi('sn.jamban', 'Jamban'),
                ['h' => 'Sarana pengelolaan limbah'],
                $kondisi('lb.padat', 'Limbah padat (insenerator)'), $kondisi('lb.cair', 'Limbah cair (IPAL)'), $kondisi('lb.septiktank', 'Septiktank'),
                $ada('lb.mou_padat', 'MOU limbah padat/B3 ke pihak lain'), $ada('lb.mou_cair', 'MOU limbah cair ke pihak berizin'),
                ['h' => 'Sistem gas medik'],
                $unit('gm.o2_fungsi', 'Tabung gas O2 dan flowmeter: berfungsi'), $unit('gm.o2_rusak', 'Tabung gas O2 dan flowmeter: tidak berfungsi'),
            ]],
        ];
    }

    /** Daftar ruangan (ketersediaan, tahun pendirian, tahun renovasi, kondisi). @return array<string, array<string, string>> */
    public static function ruang(): array
    {
        return [
            'Ruang pelayanan' => [
                'r.pendaftaran' => 'Ruangan pendaftaran dan rekam medik', 'r.tunggu' => 'Ruangan tunggu', 'r.umum' => 'Ruangan pemeriksaan umum',
                'r.tindakan' => 'Ruangan tindakan', 'r.gadar' => 'Ruangan gawat darurat', 'r.kia_kb_imun' => 'Ruangan KIA, KB dan imunisasi',
                'r.anak_imun' => 'Ruangan kesehatan anak & imunisasi', 'r.ibu_kb' => 'Ruangan kesehatan ibu dan KB', 'r.gigi' => 'Ruangan kesehatan gigi & mulut',
                'r.asi' => 'Ruangan ASI', 'r.promkes' => 'Ruangan promosi kesehatan', 'r.farmasi' => 'Ruangan farmasi', 'r.persalinan' => 'Ruangan persalinan',
                'r.pasca' => 'Ruangan rawat pasca persalinan', 'r.inap_anak' => 'Ruangan rawat inap anak', 'r.inap_pria' => 'Ruangan rawat inap pria',
                'r.inap_wanita' => 'Ruangan rawat inap wanita', 'r.gudang' => 'Ruangan gudang umum', 'r.wc_pasien' => 'KM/WC pasien (laki dan wanita terpisah)',
                'r.lab' => 'Laboratorium', 'r.linen' => 'Ruangan cuci linen', 'r.sterilisasi' => 'Ruangan sterilisasi', 'r.makanan' => 'Ruangan penyelenggaraan makanan',
                'r.wc_inap' => 'KM/WC untuk rawat inap', 'r.wc_petugas' => 'KM/WC petugas', 'r.jaga' => 'Ruangan jaga petugas',
            ],
            'Ruang kantor' => ['r.kepala' => 'Ruang Kepala Puskesmas', 'r.rapat' => 'Ruang rapat/diskusi', 'r.tu' => 'Ruangan administrasi kantor/tata usaha'],
            'Pendukung' => ['r.parkir4' => 'Parkir kendaraan roda 4', 'r.parkir2' => 'Parkir kendaraan roda 2', 'r.parkir_ambulan' => 'Parkir ambulan', 'r.parkir_pusling' => 'Parkir puskesmas keliling'],
        ];
    }

    /** @return array<string, string> */
    public static function kondisiRuang(): array
    {
        return self::KONDISI;
    }

    /** @return array<string, string> */
    public static function ketersediaan(): array
    {
        return self::ADA;
    }

    /** Daftar kunci isian yang sah beserta jenisnya, dipakai saat validasi. @return array<string, array<string, mixed>> */
    public static function kunci(): array
    {
        $hasil = [];
        foreach (self::bagian() as $b) {
            foreach ($b['baris'] as $r) {
                if (isset($r['k'])) {
                    $hasil[$r['k']] = $r;
                }
            }
        }

        return $hasil;
    }
}
