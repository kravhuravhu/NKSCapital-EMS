<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Login already refuses deactivated accounts, but a session or API token issued earlier
 * stayed valid. This checks on every request, so deactivation takes effect straight away.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user() ?: auth('sanctum')->user();

        if (! $user || $user->is_active) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['status' => 'error', 'message' => 'Account is deactivated'], 401);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', 'Your account has been deactivated.');
    }
}
