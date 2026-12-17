<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/admin/dashboard';

    /**
     * The path to the "customer home" route for your application.
     *
     * This is used by Laravel authentication to redirect customers after login.
     *
     * @var string
     */
    public const CUSTOMER_HOME = '/customer/dashboard';

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60);
        });

        // AI endpoints — per user per company, fairly generous for chat use
        // but low enough to contain runaway clients / loops.
        RateLimiter::for('ai', function (Request $request) {
            $user = $request->user();
            $companyId = $request->header('company') ?? 'noop';
            $key = $user ? "{$user->id}:{$companyId}" : $request->ip();

            return Limit::perMinute(30)->by($key);
        });

        // Credential guessing: per account+address and per address. Named limiters, because stacked numeric
        // `throttle:N,M` middlewares share one counter and count every request twice.
        RateLimiter::for('login', function (Request $request) {
            $who = strtolower(trim((string) (is_string($request->input('username')) ? $request->input('username') : $request->input('email'))));

            return [
                Limit::perMinute(5)->by('login:'.sha1($who.'|'.$request->ip())),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('signup', fn (Request $request) => Limit::perMinutes(10, 5)->by('signup:'.$request->ip()));

        RateLimiter::for('signup-resend', function (Request $request) {
            $email = strtolower(trim((string) (is_string($request->input('email')) ? $request->input('email') : '')));

            return [
                Limit::perMinutes(10, 3)->by('signup-resend:'.$request->ip()),
                Limit::perMinutes(10, 3)->by('signup-resend-email:'.sha1($email)),
            ];
        });

        // Address suggestions — per user, keeps typing-driven lookups polite to the public Photon instance.
        RateLimiter::for('address-suggest', function (Request $request) {
            return Limit::perMinute(40)->by($request->user()?->id ?? $request->ip());
        });
    }
}
