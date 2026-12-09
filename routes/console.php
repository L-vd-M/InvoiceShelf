<?php

use App\Models\CompanySetting;
use App\Models\RecurringInvoice;
use App\Services\Document\RecurringInvoiceService;
use App\Support\Setup\InstallUtils;
use Illuminate\Support\Facades\Schedule;

// proves to the container healthcheck that the scheduler ran something in the last minute
Schedule::call(fn () => touch(storage_path('framework/scheduler-heartbeat')))
    ->name('scheduler-heartbeat')
    ->everyMinute();

// Only run in demo environment
if (config('app.env') === 'demo') {
    Schedule::command('reset:app --force')
        ->daily()
        ->runInBackground()
        ->withoutOverlapping();
}

if (InstallUtils::isDbCreated()) {
    Schedule::command('webhooks:deliver')
        ->everyMinute()
        ->withoutOverlapping();

    Schedule::command('events:replay-parked')
        ->everyMinute()
        ->withoutOverlapping();

    Schedule::command('idempotency:prune')
        ->daily();

    Schedule::command('check:invoices:status')
        ->daily();

    Schedule::command('check:estimates:status')
        ->daily();

    // after the expiry run, so quotes that just expired get their outcome
    Schedule::command('deals:rebuild')
        ->dailyAt('03:00');

    $recurringInvoices = RecurringInvoice::where('status', 'ACTIVE')->get();
    foreach ($recurringInvoices as $recurringInvoice) {
        $timeZone = CompanySetting::getSetting('time_zone', $recurringInvoice->company_id);

        Schedule::call(function () use ($recurringInvoice) {
            app(RecurringInvoiceService::class)->generateInvoice($recurringInvoice);
        })->cron($recurringInvoice->frequency)->timezone($timeZone);
    }
}
