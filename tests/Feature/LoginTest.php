<?php

use App\Models\User;
use App\Support\Captcha;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create(['username' => 'rina.k', 'email' => 'rina.k@simpus.test']);
});

function masuk(string $password, string $email = 'rina.k@simpus.test', ?string $captcha = null)
{
    test()->withSession(['captcha_jawaban' => ['a' => 10, 'b' => 5, 'hasil' => 15]]);

    return test()->post('/login', ['email' => $email, 'password' => $password, 'captcha' => $captcha ?? '15']);
}

test('captcha salah atau kosong menolak login walau password benar', function () {
    masuk('password', captcha: '14')->assertSessionHasErrors('captcha');
    masuk('password', captcha: '')->assertSessionHasErrors('captcha');
    $this->assertGuest();
});

test('captcha salah tidak menambah hitungan gagal akun', function () {
    foreach (range(1, 6) as $_) {
        masuk('salah', captcha: '1');
    }
    expect($this->user->fresh()->gagal_login)->toBe(0);
});

test('soal captcha hanya berlaku sekali', function () {
    session(['captcha_jawaban' => ['a' => 10, 'b' => 5, 'hasil' => 15]]);

    expect(Captcha::cocok('15'))->toBeTrue()
        ->and(Captcha::cocok('15'))->toBeFalse();
});

test('jawaban captcha yang bukan angka wajar ditolak', function () {
    foreach (['', 'abc', '15; DROP', '15.0', '-15', '1500'] as $jawaban) {
        session(['captcha_jawaban' => ['a' => 10, 'b' => 5, 'hasil' => 15]]);
        expect(Captcha::cocok($jawaban))->toBeFalse();
    }
});

test('gambar captcha berupa png dan tidak disimpan cache', function () {
    $r = $this->get('/login/captcha')->assertOk();
    expect($r->headers->get('Content-Type'))->toBe('image/png')
        ->and($r->headers->get('Cache-Control'))->toContain('no-store');
});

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
