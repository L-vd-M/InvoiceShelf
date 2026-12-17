<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// S2: every route refuses an anonymous caller unless it is on this list, and every entry says why.
// Adding a public route means adding a line here on purpose; removing one that no longer exists fails the test.
const PUBLIC_ROUTES = [
    'api/cron' => 'cron-job middleware checks a shared secret',
    'api/ping' => 'liveness probe, no data',
    'api/v1/app/version' => 'version string for the SPA',
    'api/v1/auth/login' => 'login',
    'api/v1/auth/password/email' => 'password reset request, throttled, same answer for unknown email',
    'api/v1/auth/register-with-invitation' => 'invitation token required',
    'api/v1/auth/reset/password' => 'reset token required',
    'api/v1/auth/signup' => 'self signup, closed unless SIGNUP_ENABLED',
    'api/v1/auth/signup/config' => 'form config',
    'api/v1/auth/signup/resend' => 'always 202',
    'api/v1/countries' => 'static list',
    'api/v1/health' => 'health, throttled',
    'api/v1/installation/*' => 'installer, redirect-if-installed',
    'api/v1/invitations/{token}/details' => 'invitation token required',
    'api/v1/openapi.json' => 'public contract document, holds no secrets',
    'api/v1/public/gift-vouchers/{code}' => 'voucher code is the secret, throttled',
    'api/v1/version' => 'version, throttled',
    'api/v1/{company:slug}/customer/auth/password/email' => 'customer portal reset request',
    'api/v1/{company:slug}/customer/auth/reset/password' => 'customer portal reset token',
    'api/webhooks/resend/{company?}' => 'Svix signature verified',
    'auth/logout' => 'ends own session',
    'broadcasting/auth' => 'channel auth does its own check',
    'customer/estimates/view/{email_log:token}' => 'unguessable email-log token',
    'customer/estimates/{email_log:token}' => 'unguessable email-log token',
    'customer/invoices/view/{email_log:token}' => 'unguessable email-log token',
    'customer/invoices/{email_log:token}' => 'unguessable email-log token',
    'customer/payments/view/{email_log:token}' => 'unguessable email-log token',
    'customer/payments/{email_log:token}' => 'unguessable email-log token',
    'estimates/pdf/{estimate:unique_hash}' => 'unguessable document hash',
    'invoices/pdf/{invoice:unique_hash}' => 'unguessable document hash',
    'payments/pdf/{payment:unique_hash}' => 'unguessable document hash',
    'events' => 'HMAC signed inbound events',
    'installation' => 'installer shell',
    'installation/{vue?}' => 'installer shell',
    'invitations/{token}/decline' => 'invitation token required',
    'modules/scripts/{script}' => 'module asset',
    'modules/styles/{style}' => 'module asset',
    'register' => 'SPA shell',
    'sanctum/csrf-cookie' => 'CSRF cookie',
    'signup/verify/{user}' => 'signed link',
    'up' => 'liveness',
    'voucher/{code}' => 'voucher code is the secret, throttled',
    '{company:slug}/customer/login' => 'customer portal login',
    '{company:slug}/customer/logout' => 'customer portal logout',
    '{company:slug}/customer/{vue?}' => 'SPA shell',
    // Development-only routes of dev dependencies; the production image does not ship them (checked in S12/S20 on the live host).
    '_ignition/*' => 'dev dependency, absent from the production image',
    'docs/api' => 'dev dependency (Scramble), absent from the production image',
    'docs/api.json' => 'dev dependency (Scramble), absent from the production image',
];

function routeIsListed(string $uri): bool
{
    foreach (array_keys(PUBLIC_ROUTES) as $pattern) {
        $pattern = preg_replace('/:\w+/', '', $pattern);
        if ($pattern === $uri || (str_ends_with($pattern, '/*') && str_starts_with($uri, substr($pattern, 0, -1)))) {
            return true;
        }
    }

    return false;
}

test('the route list is large enough to mean something', function () {
    expect(count(Route::getRoutes()->getRoutes()))->toBeGreaterThan(300);
});

test('every public allow-list entry still matches a route', function () {
    $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

    $missing = [];
    foreach (array_keys(PUBLIC_ROUTES) as $pattern) {
        $pattern = preg_replace('/:\w+/', '', $pattern);
        $found = collect($uris)->contains(fn ($u) => $u === $pattern
            || (str_ends_with($pattern, '/*') && str_starts_with($u, substr($pattern, 0, -1))));
        // Dev-only routes may be missing when dev dependencies are absent.
        if (! $found && ! str_starts_with($pattern, '_ignition') && ! str_starts_with($pattern, 'docs/')) {
            $missing[] = $pattern;
        }
    }

    expect($missing)->toBe([]);
});

test('every route that is not on the allow-list refuses an anonymous caller', function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $checked = 0;
    $leaks = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        if (routeIsListed($uri)) {
            continue;
        }

        $method = collect($route->methods())->first(fn ($m) => ! in_array($m, ['HEAD', 'OPTIONS']));
        $path = preg_replace('/\{[^}]+\}/', '1', $uri);

        $response = $this->call($method, '/'.$path, [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $status = $response->getStatusCode();
        $checked++;

        if ($status < 300 || $status >= 500) {
            $leaks[] = "{$method} /{$uri} -> {$status}";
        }
    }

    expect($checked)->toBeGreaterThan(250);
    expect($leaks)->toBe([]);
});

test('every route points at a controller method that exists', function () {
    $dead = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $action = $route->getActionName();
        if ($action === 'Closure' || ! str_contains($action, '@')) {
            continue;
        }
        [$class, $method] = explode('@', $action);
        if (class_exists($class) && ! method_exists($class, $method)) {
            $dead[] = implode('|', $route->methods())." /{$route->uri()} -> {$action}";
        }
    }

    // A dead route answers 500 to everyone instead of 404/405.
    expect($dead)->toBe([]);
});
