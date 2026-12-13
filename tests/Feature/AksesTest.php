<?php

use App\Enums\Modul;
use App\Enums\Peran;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutVite());

function sebagai(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user)->withSession(['masuk_pada' => now()->timestamp]);

    return $user;
}

test('setiap peran hanya bisa membuka modulnya', function (Peran $peran) {
    sebagai($peran);

    foreach (Modul::cases() as $modul) {
        $url = $modul === Modul::Log ? '/log' : "/modul/{$modul->value}";
        $this->get($url)->assertStatus($peran->boleh($modul) ? 200 : 403);
    }
})->with(Peran::cases());

test('log hanya menampilkan data puskesmas sendiri', function () {
    $lain = User::factory()->create();
    AuditLog::catat('buat', 'RahasiaLain', user: $lain);
    $admin = sebagai(Peran::Admin);
    AuditLog::catat('buat', 'MilikSendiri', user: $admin);

    $this->get('/log')->assertOk()->assertSee('MilikSendiri')->assertDontSee('RahasiaLain');
    $this->get('/log?q=Rahasia')->assertDontSee('RahasiaLain</td>', false);
});

test('tanpa puskesmas aktif tidak ada baris yang keluar', function () {
    AuditLog::catat('buat', 'Apa', user: User::factory()->create());
    Context::forget('puskesmas_id');

    expect(AuditLog::count())->toBe(0);
});

test('puskesmas aktif menang atas puskesmas_id kiriman', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    Context::add('puskesmas_id', $a->puskesmas_id);
    AuditLog::create(['puskesmas_id' => $b->puskesmas_id, 'aksi' => 'buat', 'entitas' => 'X']);

    expect(DB::table('audit_log')->value('puskesmas_id'))->toBe($a->puskesmas_id);
});

test('audit log tidak bisa diubah atau dihapus', function () {
    AuditLog::catat('buat', 'X', user: User::factory()->create());

    expect(fn () => DB::table('audit_log')->update(['aksi' => 'ubah']))->toThrow(QueryException::class, 'tambah-saja')
        ->and(fn () => DB::table('audit_log')->delete())->toThrow(QueryException::class, 'tambah-saja');
});
