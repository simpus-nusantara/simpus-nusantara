<?php

use App\Http\Middleware\MjknToken;
use App\Http\Middleware\PastikanModul;
use App\Http\Middleware\PastikanSesiSah;
use App\Http\Middleware\TetapkanPuskesmas;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Di server, HTTPS diakhiri nginx di mesin yang sama; tanpa ini tautan dibuat sebagai http://.
        $middleware->trustProxies(at: ['127.0.0.1']);

        $middleware->alias(['modul' => PastikanModul::class, 'mjkn' => MjknToken::class]);
        $middleware->appendToGroup('web', [PastikanSesiSah::class, TetapkanPuskesmas::class]);
        // Harus jalan sebelum route model binding, supaya binding ikut tersaring per puskesmas.
        $middleware->prependToPriorityList(SubstituteBindings::class, TetapkanPuskesmas::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Rahasia bridging tidak boleh ikut tersimpan di sesi saat validasi gagal.
        $exceptions->dontFlash(['rahasia', 'icare_password']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && $request->is('anjungan/*')) {
                return redirect()->route('anjungan', $request->segment(2));
            }
            if ($e->getStatusCode() === 419 && ! $request->expectsJson()) {
                return redirect()->route('login')->with('peringatan', 'Sesi berakhir. Silakan masuk kembali.');
            }
        });
    })->create();
