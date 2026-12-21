<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Di belakang proksi HTTPS (cth. `tailscale serve`) yang mungkin tidak menghantar X-Forwarded-Proto:
        // jika APP_URL ialah https dan permintaan datang ke hos yang sama, anggap sambungan sebagai HTTPS
        // supaya URL, kuki "secure" dan PWA berfungsi dengan betul.
        if ($this->app->runningInConsole()) {
            return;
        }
        $appUrl = (string) config('app.url');
        $request = request();
        if (str_starts_with($appUrl, 'https://') && !$request->isSecure()
            && parse_url($appUrl, PHP_URL_HOST) === $request->getHost()) {
            $request->server->set('HTTPS', 'on');
            URL::forceScheme('https');
        }
    }
}
