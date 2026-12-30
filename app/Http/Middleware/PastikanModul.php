<?php

namespace App\Http\Middleware;

use App\Enums\Modul;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Dipakai di rute: ->middleware('modul:log'). Beberapa modul berarti cukup boleh salah satunya. */
class PastikanModul
{
    public function handle(Request $request, Closure $next, string ...$modul): Response
    {
        $peran = $request->user()?->peran;
        abort_unless(array_filter($modul, fn (string $m) => $peran?->boleh(Modul::from($m)) === true) !== [], 403);

        return $next($request);
    }
}
