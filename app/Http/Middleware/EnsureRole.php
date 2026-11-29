<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Authentication required.'], 401);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Your account is currently suspended or inactive.'], 403);
        }

        $user->loadMissing('roles');
        if (! $user->hasRole(...$roles)) {
            return response()->json(['message' => 'Forbidden: insufficient role privileges.'], 403);
        }

        return $next($request);
    }
}
