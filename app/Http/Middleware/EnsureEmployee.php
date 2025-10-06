<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmployee
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Employee $user */
        $user = $request->user();
        
        if (!$user || !($user instanceof Employee)) {
            abort(403, 'Unauthorized. Must be an employee.');
        }

        return $next($request);
    }
}
