<?php

use App\Providers\AppServiceProvider;

test('with host pinning on, a spoofed Host cannot change generated links', function () {
    config(['app.url' => 'https://invoice.example.test', 'app.pin_host_to_url' => true]);
    app()->register(AppServiceProvider::class, true);

    expect(url('/x'))->toBe('https://invoice.example.test/x');
    $this->withHeaders(['Host' => 'evil.example'])->get('/up');
    expect(url('/x'))->toStartWith('https://invoice.example.test');
});

test('host pinning is off by default', function () {
    expect(config('app.pin_host_to_url'))->toBeFalse();
});
