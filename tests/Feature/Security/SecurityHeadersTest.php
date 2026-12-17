<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

test('api and error responses carry the baseline security headers', function () {
    foreach (['api/v1/health', 'api/v1/does-not-exist'] as $path) {
        getJson($path)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Permissions-Policy');
    }
});

test('the content security policy closes object, base, form and frame', function () {
    $csp = getJson('api/v1/health')->headers->get('Content-Security-Policy');

    foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'self'"] as $directive) {
        expect($csp)->toContain($directive);
    }
});

test('hsts is only sent over https', function () {
    expect(getJson('api/v1/health')->headers->has('Strict-Transport-Security'))->toBeFalse();
    expect($this->getJson('https://localhost/api/v1/health')->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});

test('login is rate limited per account and address', function () {
    $codes = [];
    for ($i = 0; $i < 8; $i++) {
        $codes[] = postJson('api/v1/auth/login', ['username' => 'admin@invoiceshelf.com', 'password' => "wrong-{$i}", 'device_name' => 't'])->getStatusCode();
    }

    expect($codes)->toContain(429);
    expect(array_slice($codes, 0, 5))->each->toBe(422);
});

test('login with non-string fields is a validation error, not a crash', function () {
    postJson('api/v1/auth/login', ['username' => ['a'], 'password' => 'x', 'device_name' => 't'])->assertStatus(422);
    postJson('api/v1/auth/login', ['username' => 'a@b.co', 'password' => ['x'], 'device_name' => 't'])->assertStatus(422);
});

test('stacked throttles do not make signup count twice', function () {
    $codes = [];
    for ($i = 0; $i < 5; $i++) {
        $codes[] = postJson('api/v1/auth/signup', [])->getStatusCode();
    }

    expect($codes)->each->toBe(422);
    expect(postJson('api/v1/auth/signup', [])->getStatusCode())->toBe(429);
});

test('bad pagination and date parameters answer 422, not 500', function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    $user = User::find(1);
    Sanctum::actingAs($user, ['*']);
    $h = ['company' => $user->companies()->first()->id];

    foreach (['invoices?limit=abc', 'invoices?page=x', 'customers?limit=-1', 'estimates?limit[]=1'] as $q) {
        $this->withHeaders($h)->getJson("api/v1/{$q}")->assertStatus(422);
    }
    foreach (['invoices?updated_since=zzz', 'customers?updated_since=zzz', 'estimates?updated_since=zzz'] as $q) {
        $this->withHeaders($h)->getJson("api/v1/{$q}")->assertStatus(422);
    }
    $this->withHeaders($h)->getJson('api/v1/invoices?limit=5&page=1')->assertOk();
    $this->withHeaders($h)->getJson('api/v1/customers?limit=all')->assertOk();
});
