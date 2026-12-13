<?php

namespace App\Http\Middleware;

use App\Enums\Modul;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Dipakai di rute: ->middleware('modul:log') */
class PastikanModul
{
    public function handle(Request $request, Closure $next, string $modul): Response
    {
        abort_unless($request->user()?->peran->boleh(Modul::from($modul)) === true, 403);

        return $next($request);
    }
}
