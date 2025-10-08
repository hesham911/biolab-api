<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Employee;

class EnsureCustomer
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user(); // عبر Sanctum
        if (!$user || !($user instanceof Employee) || $user->type !== 'customer') {
            abort(403, 'Forbidden');
        }
        return $next($request);
    }
}
