# Panduan kode SIMPUS Nusantara

Laravel 13, MySQL 8.4, Blade + Alpine.js, CSS desain + Tailwind (tanpa preflight).

1. Ikuti konvensi Laravel. Tanpa repository pattern dan tanpa lapisan tambahan.
2. Controller tipis. Validasi di Form Request, hak akses di middleware atau Policy.
3. Istilah domain memakai Bahasa Indonesia (`Pasien`, `Kunjungan`, `Poli`).
4. JavaScript lebih dari beberapa baris dipindah ke `resources/js/` sebagai `Alpine.data()`. Tanpa jQuery.
5. Class CSS desain untuk komponen, utilitas Tailwind untuk tata letak. Tanpa `style` inline.
6. Validasi dan perhitungan resmi selalu di server.
7. Data klinis tidak pernah dihapus permanen.
8. Setiap fitur punya tes, termasuk isolasi data antar puskesmas.

Sebelum mengirim perubahan: `composer lint` dan `composer test`.
