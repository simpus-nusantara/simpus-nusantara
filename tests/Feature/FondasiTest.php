<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('seeder membuat akun demo dan aman dijalankan dua kali', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(8);
});

test('seeder demo tidak jalan di produksi', function () {
    $this->app['env'] = 'production';
    (new DatabaseSeeder)->run();

    expect(User::count())->toBe(0);
});
