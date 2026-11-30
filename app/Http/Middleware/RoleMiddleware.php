<?php

namespace App\Http\Middleware;

use App\Support\RoleCheck;
use App\Support\RouteRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleMiddleware
{
    /**
     * API callers get JSON. Browser requests get a proper page, not raw JSON.
     */
    public function handle(Request $request, Closure $next, ...$roles)
    {
        $wantsJson = $request->is('api/*') || $request->expectsJson();

        if (! Auth::check()) {
            return $wantsJson
                ? response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401)
                : redirect()->guest(route('login'));
        }

        if (RoleCheck::has(Auth::user(), $roles)) {
            return $next($request);
        }

        if ($wantsJson) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized - Insufficient permissions',
            ], 403);
        }

        abort(403, 'Your role does not have access to this page.');
    }
}