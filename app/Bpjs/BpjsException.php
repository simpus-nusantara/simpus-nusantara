<?php

namespace App\Bpjs;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Kegagalan bridging yang pesannya aman ditampilkan ke pengguna. */
class BpjsException extends RuntimeException
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 422)
            : back()->with('galat', $this->getMessage());
    }
}
