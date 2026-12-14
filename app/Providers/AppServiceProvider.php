<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PendingWork;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Shared per request so the dashboard, approvals page and the
        // navigation badge read the same list once.
        $this->app->scoped(PendingWork::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $key = Str::transliterate(
                Str::lower((string) $request->input('email')).'|'.$request->ip()
            );

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $key = Str::transliterate(
                Str::lower((string) $request->input('email')).'|'.$request->ip()
            );

            return Limit::perMinute(3)->by($key);
        });

        // Exports, PDFs, imports and whole-run calculations are the slowest
        // requests; cap them per user so one account cannot tie up the server.
        RateLimiter::for('heavy', fn (Request $request): Limit => Limit::perMinute(30)->by('heavy|'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('password-change', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->user()?->id));

        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        Gate::before(
            fn (User $user, string $ability): ?bool => $user->hasRole('super-admin') ? true : null
        );
    }
}
