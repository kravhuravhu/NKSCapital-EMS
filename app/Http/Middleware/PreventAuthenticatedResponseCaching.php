<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventAuthenticatedResponseCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $authenticated = $request->user() !== null;
        $response = $next($request);

        if ($authenticated) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
