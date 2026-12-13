<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/** Menetapkan puskesmas aktif. Context ikut terbawa ke job di queue. */
class TetapkanPuskesmas
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $user ? Context::add('puskesmas_id', $user->puskesmas_id) : Context::forget('puskesmas_id');

        return $next($request);
    }
}
