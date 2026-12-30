<?php

namespace App\Providers;

use App\Support\TlsTrust;
use Illuminate\Support\Facades\Http;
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
        $caBundle = TlsTrust::caBundlePath();

        if ($caBundle !== null) {
            Http::globalOptions(['verify' => $caBundle]);
        }
    }
}
