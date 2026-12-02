<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorEnrolled
{
    /**
     * Users without 2FA may still use the portal while being reminded via the
     * persistent banner and recurring prompt until they enable Email OTP.
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}