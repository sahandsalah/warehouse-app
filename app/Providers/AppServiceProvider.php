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
        // HTTPS only on the live server (spec section 10): every generated link and form uses https://.
        // Plain-http requests are redirected by the web server (see DEPLOY.md).
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
