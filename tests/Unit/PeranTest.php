<?php

use App\Enums\Modul;
use App\Enums\Peran;

test('admin bisa membuka semua modul', function () {
    expect(Peran::Admin->modul())->toBe(Modul::cases());
});

test('hanya admin yang membaca log', function (Peran $peran) {
    expect($peran->boleh(Modul::Log))->toBe($peran === Peran::Admin);
})->with(Peran::cases());

test('loket dan kasir tidak bisa membuka pemeriksaan', function () {
    expect(Peran::Loket->boleh(Modul::Pemeriksaan))->toBeFalse()
        ->and(Peran::Kasir->boleh(Modul::Pemeriksaan))->toBeFalse();
});
