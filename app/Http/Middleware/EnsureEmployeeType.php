<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;

class EnsureEmployeeType
{
    public function handle(Request $request, Closure $next, string $type)
    {
        /** @var Employee $user */
        $user = $request->user();
        
        if (!$user || !($user instanceof Employee) || $user->type !== $type) {
            abort(403, 'Unauthorized. Employee type mismatch.');
        }

        return $next($request);
    }
}
