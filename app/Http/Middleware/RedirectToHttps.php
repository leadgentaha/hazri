<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends plain-HTTP visitors to HTTPS for this application only, so the
 * package-wide StackCP "Force HTTPS" switch can stay off for the other sites.
 * Enable with FORCE_HTTPS=true once the CDN is confirmed to send
 * X-Forwarded-Proto (otherwise every request would redirect).
 */
class RedirectToHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.force_https') && ! $request->secure() && ! $request->is('up', 'iclock/*')) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
