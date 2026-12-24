<?php

namespace App\Http\Middleware;

use App\Models\Puskesmas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/** Anjungan dipakai tanpa login: puskesmas aktif ditentukan oleh token di tautan. */
class TautanAnjungan
{
    public function handle(Request $request, Closure $next): Response
    {
        $puskesmas = Puskesmas::where('anjungan_token', (string) $request->route('token'))->firstOrFail();
        Context::add('puskesmas_id', $puskesmas->getKey());
        $request->attributes->set('puskesmas', $puskesmas);

        return $next($request);
    }
}
