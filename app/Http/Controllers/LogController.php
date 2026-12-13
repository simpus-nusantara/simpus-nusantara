<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $aksi = $request->string('aksi')->toString();
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';

        $daftar = AuditLog::query()
            ->with('user')
            ->when($aksi !== '', fn ($query) => $query->where('aksi', $aksi))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('entitas', 'like', $pola)
                ->orWhere('entitas_id', 'like', $pola)
                ->orWhereHas('user', fn ($u) => $u->where('nama', 'like', $pola))))
            ->orderByDesc('waktu')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('log.index', [
            'daftar' => $daftar,
            'aksi' => $aksi,
            'q' => $q,
            'zona' => $request->user()?->puskesmas->zona_waktu ?? 'Asia/Jakarta',
        ]);
    }
}
