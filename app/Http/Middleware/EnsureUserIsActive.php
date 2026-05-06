<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user instanceof User && ! $user->is_active) {
            return $this->inactiveResponse();
        }

        if ($user instanceof Employee) {
            if (! $user->is_active || ($user->employable && ! $user->employable->is_active)) {
                return $this->inactiveResponse();
            }
        }

        return $next($request);
    }

    private function inactiveResponse(): JsonResponse
    {
        return response()->json([
            'statusMessage' => 'error',
            'message' => 'الحساب معطّل، تواصل مع الإدارة',
            'errors' => ['الحساب معطّل، تواصل مع الإدارة'],
        ], 401);
    }
}
