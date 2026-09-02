<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Customer;
use App\Observers\BranchObserver;
use App\Observers\CustomerObserver;
use App\Services\V1\Contracts\PhoneServiceInterface;
use App\Services\V1\Phone\PhoneNormalizer;
use App\Services\V1\Phone\PhoneService;
use App\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\ServiceProvider;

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
        Customer::observe(CustomerObserver::class);
        Branch::observe(BranchObserver::class);
        $this->configureOtpRateLimiting();
        $this->registerBusinessDateMacros();
    }

    /**
     * Register query macros that filter UTC timestamp columns by Yemen
     * calendar days.
     *
     * whereDate() compares the stored (UTC) date part, so a Yemen day filter
     * built with it is wrong for the three hours either side of midnight.
     * These macros translate the requested Yemen day into the absolute UTC
     * instants that bound it.
     */
    protected function registerBusinessDateMacros(): void
    {
        $from = function (string $column, mixed $date) {
            /** @var EloquentBuilder|QueryBuilder $this */
            return $this->where($column, '>=', BusinessTime::startOfDay($date));
        };

        $to = function (string $column, mixed $date) {
            /** @var EloquentBuilder|QueryBuilder $this */
            return $this->where($column, '<=', BusinessTime::endOfDay($date));
        };

        EloquentBuilder::macro('whereBusinessDateFrom', $from);
        EloquentBuilder::macro('whereBusinessDateTo', $to);
        QueryBuilder::macro('whereBusinessDateFrom', $from);
        QueryBuilder::macro('whereBusinessDateTo', $to);
    }

    /**
     * Configure the OTP rate limiter.
     */
    protected function configureOtpRateLimiting(): void
    {
        \Illuminate\Support\Facades\RateLimiter::for('otp', function (\Illuminate\Http\Request $request) {
            $destination = strtolower(trim((string) ($request->input('email') ?? $request->input('phone') ?? '')));
            $key = $request->ip().'|'.$request->input('channel').'|'.$destination;

            return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by($key);
        });
    }
}
