<?php

namespace App\Providers;

use App\Enums\Peran;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('profil-dokter', fn (User $user) => $user->peran === Peran::Dokter);

        //
    }
}
