<?php

namespace App\Providers;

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
        if (DIRECTORY_SEPARATOR === '\\' && (string) ini_get('curl.cainfo') === '' && (string) ini_get('openssl.cafile') === '') {
            $candidates = array_filter([
                (string) env('CURL_CA_BUNDLE', ''),
                'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
                'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
            ]);
            foreach ($candidates as $bundle) {
                if (is_file($bundle)) {
                    Http::globalOptions(['verify' => $bundle]);
                    break;
                }
            }
        }
    }
}
