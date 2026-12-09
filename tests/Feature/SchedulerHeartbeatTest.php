<?php

use Illuminate\Console\Scheduling\Schedule;

test('scheduler touches a heartbeat file every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => $e->description === 'scheduler-heartbeat');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *');

    @unlink(storage_path('framework/scheduler-heartbeat'));
    $event->run(app());

    expect(file_exists(storage_path('framework/scheduler-heartbeat')))->toBeTrue();
});
