<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create(['username' => 'rina.k', 'email' => 'rina.k@simpus.test']);
});

function masuk(string $password, string $email = 'rina.k@simpus.test')
{
    return test()->post('/login', compact('email', 'password'));
}

test('tamu diarahkan ke halaman masuk', function () {
    $this->get('/')->assertRedirect('/login');
    $this->get('/login')->assertOk();
});

test('login berhasil dan tercatat', function () {
    masuk('password', ' RINA.K@SIMPUS.TEST ')->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
    $this->get('/')->assertOk()->assertSee($this->user->nama);
    $this->assertDatabaseHas('audit_log', ['aksi' => 'login', 'user_id' => $this->user->id]);
});

test('password disimpan dengan argon2id', function () {
    expect($this->user->password)->toStartWith('$argon2id$');
});

test('email salah dan password salah memberi pesan yang sama', function () {
    $pesan = ['email' => 'Email atau password salah.'];

    masuk('salah')->assertSessionHasErrors($pesan);
    masuk('salah', 'tidak.ada@simpus.test')->assertSessionHasErrors($pesan);
    $this->assertGuest();
});

test('akun terkunci setelah lima kali gagal, lalu terbuka lagi', function () {
    foreach (range(1, 5) as $i) {
        masuk('salah');
    }

    masuk('password');
    $this->assertGuest();
    $this->assertDatabaseHas('audit_log', ['aksi' => 'akun_terkunci']);

    $this->travel(16)->minutes();
    masuk('password');
    $this->assertAuthenticated();
});

test('akun nonaktif tidak bisa masuk, dan sesi yang berjalan diakhiri', function () {
    masuk('password');
    $this->user->update(['aktif' => false]);
    // Di tes, pengguna tersimpan di guard; request sungguhan memuatnya ulang.
    auth()->forgetGuards();

    $this->get('/')->assertRedirect('/login');
    $this->assertGuest();
    masuk('password');
    $this->assertGuest();
});

test('sesi berakhir setelah 12 jam', function () {
    masuk('password');
    $this->travel(13)->hours();

    $this->get('/')->assertRedirect('/login');
    $this->assertGuest();
});

test('logout tercatat', function () {
    masuk('password');
    $this->post('/logout')->assertRedirect('/login');

    $this->assertGuest();
    $this->assertDatabaseHas('audit_log', ['aksi' => 'logout', 'user_id' => $this->user->id]);
});

test('lupa password tidak membocorkan email', function () {
    $ada = $this->post('/lupa-password', ['email' => 'rina.k@simpus.test'])->assertRedirect('/login')->getSession()->get('status');
    $tidak = $this->post('/lupa-password', ['email' => 'tidak.ada@simpus.test'])->getSession()->get('status');

    expect($ada)->toBe($tidak);
    expect(DB::table('audit_log')->where('aksi', 'minta_reset_password')->count())->toBe(2);
});
