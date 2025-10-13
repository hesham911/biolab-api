<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Engineer;
use App\Models\Exhibition;
use App\Models\Seller;
use App\Models\Stocker;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        $this->configureOtpRateLimiting();
    }

    /**
     * Configure the OTP rate limiter.
     */
    protected function configureOtpRateLimiting(): void
    {
        \Illuminate\Support\Facades\RateLimiter::for('otp', function (\Illuminate\Http\Request $request) {
            $destination = strtolower(trim((string)($request->input('email') ?? $request->input('phone') ?? '')));
            $key = $request->ip() . '|' . $request->input('channel') . '|' . $destination;
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by($key);
        });
    }
}
