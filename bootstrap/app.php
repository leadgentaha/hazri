<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RedirectToHttps;
use App\Http\Middleware\SetSecurityHeaders;
use App\Support\Toast;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // StackCP serves the site through StackCDN, so trust its forwarded
        // client IP and scheme. Without this every visitor shares the CDN's IP
        // (one login rate limit for everyone) and HTTPS is not detected.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->prependToGroup('web', RedirectToHttps::class);
        $middleware->appendToGroup('web', SetSecurityHeaders::class);
        $middleware->alias([
            'active-user' => EnsureActiveUser::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'iclock/*',
            'biometric/devices/*/auto-ingest',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A payroll action posted against a period whose status has moved on
        // (another user reviewed it, a second tab, a double click) returns to
        // the page with an explanation instead of a bare 409 page.
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if ($exception->getStatusCode() !== 409 || $request->isMethodSafe() || $request->expectsJson()
                || ! str_starts_with((string) $request->route()?->getName(), 'payroll.')) {
                return null;
            }

            return redirect()->back()->with('toast', Toast::error(
                'Not applied: this payroll has changed',
                'Its status moved on since the page was opened, so this action no longer fits. The page now shows its current state.',
            ));
        });
    })->create();
