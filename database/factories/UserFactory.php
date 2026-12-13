<?php

namespace Database\Factories;

use App\Enums\Peran;
use App\Models\Puskesmas;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'puskesmas_id' => Puskesmas::factory(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'nama' => fake()->name(),
            'password' => 'password',
            'peran' => Peran::Loket,
        ];
    }
}
