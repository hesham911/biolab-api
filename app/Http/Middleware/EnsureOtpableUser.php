<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOtpableUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user(); // sanctum
        if (!$user) abort(401);

        $allowed = array_values(config('otp.user_types', []));
        foreach ($allowed as $class) {
            if ($user instanceof $class) {
                return $next($request);
            }
        }
        abort(403, 'Forbidden');
    }
}