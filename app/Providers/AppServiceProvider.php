<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\V1\Phone\PhoneService;
use App\Services\V1\Contracts\PhoneServiceInterface;
use App\Services\V1\Phone\PhoneNormalizer;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (is_dir(base_path('lang'))) {
            $this->app->useLangPath(base_path('lang'));
        }

        $this->app->bind(PhoneServiceInterface::class, function ($app) {
            return new PhoneService($app->make(PhoneNormalizer::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

    }
}
