<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

// Zona waktu puskesmas bawaan adalah Asia/Jakarta. Tes memakai today()/now(), jadi zona aplikasinya disamakan;
// tanpa ini tes gagal pada pukul 00.00-07.00 WIB, ketika tanggal UTC masih kemarin.
pest()->beforeEach(function () {
    config(['app.timezone' => 'Asia/Jakarta']);
    date_default_timezone_set('Asia/Jakarta');
})->in('Feature');
