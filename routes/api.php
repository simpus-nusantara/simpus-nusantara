<?php

use App\Http\Controllers\Api\MobileJknController;
use Illuminate\Support\Facades\Route;

// Layanan Antrean FKTP yang dipanggil BPJS (Mobile JKN). Alamatnya didaftarkan ke BPJS: {url}/api/wsftkp
Route::prefix('wsftkp')->controller(MobileJknController::class)->group(function () {
    Route::get('auth', 'auth')->middleware('throttle:30,1');

    Route::middleware(['mjkn', 'throttle:600,1'])->group(function () {
        Route::post('v1/ambilantrean', 'ambilV1');
        Route::post('v2/ambilantrean', 'ambilV2');
        // Alamat menurut katalog Antrean FKTP BPJS.
        Route::post('antrean', 'ambilV2');
        Route::get('antrean/status/{kodepoli}/{tanggal}', 'status');
        Route::put('antrean/batal', 'batal');
        Route::get('v1/antrean/status/{kodepoli}/{tanggal}', 'status');
        Route::get('v2/antrean/status/{kodepoli}/{tanggal}', 'status');
        Route::get('antrean/sisapeserta/{nomorkartu}/{kodepoli}/{tanggal}', 'sisaPeserta');
        Route::put('v1/antrean/batal', 'batal');
        Route::put('v2/antrean/batal', 'batal');
        Route::post('peserta', 'peserta');
    });
});
