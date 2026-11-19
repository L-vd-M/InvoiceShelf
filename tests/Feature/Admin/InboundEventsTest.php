<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Estimate;
use App\Models\InboundEvent;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Document\EstimateService;
use App\Services\Document\InvoiceService;
use App\Services\Events\WebhookSigner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const TEST_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->company = $this->user->companies()->first();
    $this->currency = Currency::find(CompanySetting::getSetting('currency', $this->company->id))->code;

    config([
        'invoiceshelf.inbound_events.secrets' => [TEST_SECRET],
        'invoiceshelf.inbound_events.tenants' => ['tarcza-sandbox' => $this->company->id],
    ]);

    $token = $this->user->createToken('integration:test', ['documents:read', 'documents:write', 'documents:issue', 'company:'.$this->company->id])->plainTextToken;
    app('auth')->forgetGuards();
    $this->api = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    $this->money = fn (int $minor) => ['amount_minor' => $minor, 'currency' => $this->currency];

    $this->issuedInvoice = function (int $total = 100000) {
        ($this->api)();
        $draft = $this->postJson('api/v1/invoices', [
            'customer_ref' => 'signage:C-1',
            'customer' => ['name' => 'Signage Customer', 'email' => 'c1@example.test'],
            'total' => ($this->money)($total),
        ])->assertCreated();
        $this->postJson('api/v1/invoices/'.$draft->json('id').'/issue', [], ['If-Match' => $draft->headers->get('ETag')])->assertOk();

        return Invoice::find($draft->json('id'));
    };

    $this->event = fn (string $documentNumber, int $amount, string $bankTx = 'bank-tx-0001', array $override = []) => array_replace_recursive([
        'type' => 'payment.received',
        'version' => 1,
        'tenant' => 'tarcza-sandbox',
        'occurred_at' => '2026-11-19T08:15:00Z',
        'source' => 'payments',
        'subject' => ['kind' => 'payment', 'id' => $bankTx],
        'data' => [
            'amount' => ['amount_minor' => $amount, 'currency' => $this->currency],
            'bank_transaction_id' => $bankTx,
            'value_date' => '2026-11-19',
            'document_number' => $documentNumber,
            'method' => 'eft',
        ],
    ], $override);

    $this->deliver = function (array $event, ?string $id = null, ?int $timestamp = null, ?string $secret = null, ?string $signature = null) {
        $body = json_encode($event);
        $id ??= 'msg_'.strtolower((string) Str::ulid());
        $timestamp ??= time();
        $signature ??= WebhookSigner::sign($secret ?? TEST_SECRET, $id, $timestamp, $body);

        return $this->call('POST', '/events', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $id,
            'HTTP_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    };
});

test('a signed payment.received records the payment against the invoice by document number', function () {
    $invoice = ($this->issuedInvoice)();

    $response = ($this->deliver)(($this->event)($invoice->invoice_number, 100000))->assertOk()->assertJsonPath('state', 'processed');

    $payment = Payment::where('bank_transaction_id', 'bank-tx-0001')->sole();
    expect($payment->invoice_id)->toBe($invoice->id)
        ->and((int) $payment->amount)->toBe(100000)
        ->and($payment->company_id)->toBe($this->company->id)
        ->and($response->json('payment_id'))->toBe($payment->id)
        ->and($invoice->fresh()->paid_status)->toBe(Invoice::STATUS_PAID)
        ->and((int) $invoice->fresh()->due_amount)->toBe(0);
});

test('invalid, missing and stale signatures are refused with 401 and record nothing', function () {
    $invoice = ($this->issuedInvoice)();
    $event = ($this->event)($invoice->invoice_number, 100000);

    ($this->deliver)($event, signature: 'v1,AAAA')->assertStatus(401);
    ($this->deliver)($event, secret: 'whsec_'.base64_encode(str_repeat('x', 24)))->assertStatus(401);
    ($this->deliver)($event, timestamp: time() - 301)->assertStatus(401);
    ($this->deliver)($event, timestamp: time() + 301)->assertStatus(401);
    $this->call('POST', '/events', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($event))->assertStatus(401);

    expect(Payment::count())->toBe(0)->and(InboundEvent::count())->toBe(0);
});

test('a rotated secret is accepted next to the new one, and a multi-signature header works', function () {
    $invoice = ($this->issuedInvoice)();
    $new = 'whsec_'.base64_encode(str_repeat('n', 24));
    config(['invoiceshelf.inbound_events.secrets' => [$new, TEST_SECRET]]);

    $event = ($this->event)($invoice->invoice_number, 1000);
    $body = json_encode($event);
    $good = WebhookSigner::sign(TEST_SECRET, 'msg_rot1', time(), $body);
    $this->call('POST', '/events', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_WEBHOOK_ID' => 'msg_rot1', 'HTTP_WEBHOOK_TIMESTAMP' => (string) time(),
        'HTTP_WEBHOOK_SIGNATURE' => 'v1,AAAA '.$good,
    ], $body)->assertOk();
});

test('the same event id twice records one payment', function () {
    $invoice = ($this->issuedInvoice)();
    $event = ($this->event)($invoice->invoice_number, 40000);

    ($this->deliver)($event, 'msg_same')->assertOk()->assertJsonPath('state', 'processed');
    ($this->deliver)($event, 'msg_same')->assertOk()->assertJsonPath('duplicate', true);

    expect(Payment::count())->toBe(1)->and(InboundEvent::where('event_id', 'msg_same')->count())->toBe(1);
});

test('the same bank transaction under a new event id books nothing twice', function () {
    $invoice = ($this->issuedInvoice)();
    $event = ($this->event)($invoice->invoice_number, 40000);

    ($this->deliver)($event)->assertOk();
    ($this->deliver)($event)->assertOk()->assertJsonPath('state', 'duplicate_bank_transaction');

    expect(Payment::where('bank_transaction_id', 'bank-tx-0001')->count())->toBe(1)
        ->and((int) $invoice->fresh()->due_amount)->toBe(60000);
});

test('the same bank transaction for another invoice or amount is parked, not booked', function () {
    $invoice = ($this->issuedInvoice)();
    ($this->deliver)(($this->event)($invoice->invoice_number, 40000))->assertOk();

    ($this->deliver)(($this->event)($invoice->invoice_number, 10000))->assertStatus(202)->assertJsonPath('reason', 'bank_transaction_conflict');

    expect(Payment::count())->toBe(1)->and(InboundEvent::where('state', 'parked')->count())->toBe(1);
});

test('an unknown document is parked with 202 and the payload is kept', function () {
    ($this->issuedInvoice)();

    ($this->deliver)(($this->event)('TDS-INV-2026-999999', 100000), 'msg_unknown')->assertStatus(202)->assertJsonPath('state', 'parked')->assertJsonPath('reason', 'unknown_document');

    $row = InboundEvent::where('event_id', 'msg_unknown')->sole();
    expect($row->state)->toBe('parked')->and(json_decode($row->payload, true)['data']['bank_transaction_id'])->toBe('bank-tx-0001')
        ->and(Payment::count())->toBe(0);
});

test('a partial payment leaves the balance, a second one completes it', function () {
    $invoice = ($this->issuedInvoice)();

    ($this->deliver)(($this->event)($invoice->invoice_number, 30000, 'tx-a'))->assertOk();
    expect($invoice->fresh()->paid_status)->toBe(Invoice::STATUS_PARTIALLY_PAID)->and((int) $invoice->fresh()->due_amount)->toBe(70000);

    ($this->deliver)(($this->event)($invoice->invoice_number, 70000, 'tx-b'))->assertOk();
    expect($invoice->fresh()->paid_status)->toBe(Invoice::STATUS_PAID)->and(Payment::count())->toBe(2);
});

test('an over-payment is parked, nothing is booked', function () {
    $invoice = ($this->issuedInvoice)();

    ($this->deliver)(($this->event)($invoice->invoice_number, 100001))->assertStatus(202)->assertJsonPath('reason', 'exceeds_due');

    expect(Payment::count())->toBe(0)->and((int) $invoice->fresh()->due_amount)->toBe(100000);
});

test('a wrong currency is parked', function () {
    $invoice = ($this->issuedInvoice)();

    ($this->deliver)(($this->event)($invoice->invoice_number, 1000, 'tx-usd', ['data' => ['amount' => ['currency' => 'XXX']]]))
        ->assertStatus(202)->assertJsonPath('reason', 'currency_mismatch');

    expect(Payment::count())->toBe(0);
});

test('a voided (fully credited) invoice is parked', function () {
    $invoice = ($this->issuedInvoice)();
    ($this->api)();
    $this->postJson("api/v1/invoices/{$invoice->id}/credit-notes", [])->assertCreated();
    expect((int) $invoice->fresh()->credited_total)->toBe(100000);

    ($this->deliver)(($this->event)($invoice->invoice_number, 100000))->assertStatus(202)->assertJsonPath('reason', 'invoice_voided');

    expect(Payment::count())->toBe(0);
});

test('a quote number maps to its invoice once the quote converted, and is parked before that', function () {
    $customer = ($this->issuedInvoice)(1000)->customer;
    $estimate = Estimate::factory()->create(['company_id' => $this->company->id, 'customer_id' => $customer->id, 'currency_id' => $customer->currency_id, 'exchange_rate' => 1, 'status' => Estimate::STATUS_ACCEPTED, 'estimate_number' => 'TDS-EST-2026-000007', 'total' => 100000, 'sub_total' => 100000, 'tax' => 0]);

    ($this->deliver)(($this->event)('TDS-EST-2026-000007', 100000, 'tx-quote'), 'msg_quote')->assertStatus(202)->assertJsonPath('reason', 'quote_not_invoiced');
    expect(Payment::count())->toBe(0);

    $invoice = app(EstimateService::class)->convertToInvoice($estimate);
    $invoice = app(InvoiceService::class)->issue($invoice);
    $invoice->update(['total' => 100000, 'sub_total' => 100000, 'due_amount' => 100000]);

    Artisan::call('events:replay-parked');

    $payment = Payment::where('bank_transaction_id', 'tx-quote')->sole();
    expect($payment->invoice_id)->toBe($invoice->id)->and(InboundEvent::where('event_id', 'msg_quote')->value('state'))->toBe('processed');

    // a replay of the same event id changes nothing
    ($this->deliver)(($this->event)('TDS-EST-2026-000007', 100000, 'tx-quote'), 'msg_quote')->assertOk();
    expect(Payment::count())->toBe(1);
});

test('parked events are retried by the command and booked once the invoice exists', function () {
    ($this->deliver)(($this->event)('TDS-INV-2026-000777', 5000, 'tx-late'), 'msg_late')->assertStatus(202);
    $invoice = ($this->issuedInvoice)(5000);
    $invoice->update(['invoice_number' => 'TDS-INV-2026-000777']);

    Artisan::call('events:replay-parked');
    Artisan::call('events:replay-parked');

    expect(Payment::where('bank_transaction_id', 'tx-late')->count())->toBe(1)->and(InboundEvent::where('event_id', 'msg_late')->value('state'))->toBe('processed');
});

test('other event types and unknown future types are ignored with 2xx', function () {
    ($this->deliver)(['type' => 'document.issued', 'version' => 1, 'tenant' => 'tarcza-sandbox', 'data' => []])->assertOk()->assertJsonPath('state', 'ignored');
    ($this->deliver)(['type' => 'future.thing', 'version' => 1, 'tenant' => 'tarcza-sandbox', 'data' => []])->assertOk();

    expect(Payment::count())->toBe(0);
});

test('a malformed payment.received is 422, an unmapped tenant is 422 and is not stored', function () {
    ($this->deliver)(['type' => 'payment.received', 'tenant' => 'tarcza-sandbox', 'data' => ['document_number' => 'X']])->assertStatus(422)->assertJsonPath('code', 'validation_failed');

    $invoice = ($this->issuedInvoice)();
    ($this->deliver)(($this->event)($invoice->invoice_number, 100, 'tx-t', ['tenant' => 'someone-else']))->assertStatus(422)->assertJsonPath('code', 'unknown_tenant');

    $this->call('POST', '/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_WEBHOOK_ID' => 'msg_x', 'HTTP_WEBHOOK_TIMESTAMP' => (string) time(),
        'HTTP_WEBHOOK_SIGNATURE' => WebhookSigner::sign(TEST_SECRET, 'msg_x', time(), 'not json')], 'not json')->assertStatus(400);

    expect(Payment::count())->toBe(0);
});

test('a receiver without a configured secret refuses everything', function () {
    config(['invoiceshelf.inbound_events.secrets' => []]);
    $invoice = ($this->issuedInvoice)();

    ($this->deliver)(($this->event)($invoice->invoice_number, 100000))->assertStatus(401);
    expect(Payment::count())->toBe(0);
});

test('the payment is attributed to the company mapped from the tenant, even with a stray company header', function () {
    $invoice = ($this->issuedInvoice)();
    $other = Company::factory()->create();

    $this->withHeaders(['company' => (string) $other->id]);
    ($this->deliver)(($this->event)($invoice->invoice_number, 100000))->assertOk();

    expect(DB::table('payments')->sole()->company_id)->toBe($this->company->id);
});
