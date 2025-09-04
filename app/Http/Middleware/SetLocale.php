<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\App;

class SetLocale
{
    public function handle($request, Closure $next)
    {
        $locale = $request->query('lang')
            ?? $request->header('Accept-Language')
            ?? config('app.locale', 'en');

        if (! in_array($locale, ['ar', 'en'], true)) {
            $locale = config('app.fallback_locale', 'en');
        }

        App::setLocale($locale);

        return $next($request);
    }
}
