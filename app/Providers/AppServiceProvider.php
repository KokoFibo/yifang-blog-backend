<?php

namespace App\Providers;

use App\Services\MediaStorage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MediaStorage::class);
    }

    public function boot(): void
    {
        // Aturan password baru: minimal 10 karakter, ada huruf dan angka
        Password::defaults(fn () => Password::min(10)->letters()->numbers());
    }
}
