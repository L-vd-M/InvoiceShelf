<?php

use function Pest\Laravel\getJson;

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
