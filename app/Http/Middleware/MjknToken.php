<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\MobileJknController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/** Token layanan antrean Mobile JKN (header x-token) menentukan puskesmas yang dilayani. */
class MjknToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) ($request->header('x-token') ?: $request->bearerToken());
        $puskesmasId = $token === '' ? null : Cache::get(MobileJknController::kunciToken($token));

        if (! is_string($puskesmasId)) {
            return response()->json(['metadata' => ['message' => 'Token tidak valid atau sudah kedaluwarsa', 'code' => 401]], 401);
        }

        Context::add('puskesmas_id', $puskesmasId);

        return $next($request);
    }
}
