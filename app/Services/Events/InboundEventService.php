<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Services\Events;

use App\Http\Requests\PaymentRequest;
use App\Models\Company;
use App\Models\Estimate;
use App\Models\InboundEvent;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Document\PaymentService;
use App\Services\Document\SerialNumberService;
use App\Support\Problem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Receiver for signed events from the other TARCZA applications (spec 00 sections 3.2 and 3.5). Only
 * payment.received is acted on: it is recorded against the invoice named by data.document_number, once per
 * bank transaction. Everything that cannot be booked yet is parked with its payload and retried; nothing is dropped.
 */
class InboundEventService
{
    public function __construct(private readonly PaymentService $payments) {}

    public function receive(Request $request): JsonResponse
    {
        $body = $request->getContent();
        $id = (string) $request->header('webhook-id');

        if (! $this->signatureValid($request, $id, $body)) {
            return Problem::response(401, 'unauthorized', 'Invalid signature');
        }

        $event = json_decode($body, true);
        if (! is_array($event) || ! is_string($event['type'] ?? null)) {
            return Problem::response(400, 'validation_failed', 'Body is not a JSON event');
        }

        if ($event['type'] !== 'payment.received') {
            return response()->json(['state' => 'ignored']);
        }

        $v = Validator::make($event, [
            'tenant' => ['required', 'string'],
            'data.amount.amount_minor' => ['required', 'integer', 'min:1'],
            'data.amount.currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'data.bank_transaction_id' => ['required', 'string', 'min:1', 'max:191'],
            'data.document_number' => ['required', 'string', 'min:1', 'max:191'],
            'data.value_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($v->fails()) {
            return Problem::response(422, 'validation_failed', 'Event violates schema', $v->errors()->first(), ['errors' => $v->errors()->toArray()]);
        }

        $companyId = config('invoiceshelf.inbound_events.tenants')[$event['tenant']] ?? null;
        if (! $companyId || ! Company::whereKey($companyId)->exists()) {
            return Problem::response(422, 'unknown_tenant', 'No company is mapped to this tenant');
        }

        if ($existing = InboundEvent::where('event_id', $id)->first()) {
            return $this->answer($existing, true);
        }

        try {
            $row = DB::transaction(function () use ($event, $id, $companyId, $body) {
                $row = new InboundEvent([
                    'event_id' => $id,
                    'company_id' => $companyId,
                    'type' => $event['type'],
                    'tenant' => $event['tenant'],
                    'subject_id' => $event['subject']['id'] ?? $event['data']['bank_transaction_id'],
                    'payload' => $body,
                    'state' => InboundEvent::PARKED,
                ]);
                $this->apply($row);
                $row->save();

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->answer(InboundEvent::where('event_id', $id)->firstOrFail(), true);
        }

        return $this->answer($row, false);
    }

    /** Retry every parked event; returns [processed, still parked]. */
    public function replayParked(): array
    {
        $done = 0;
        $left = 0;

        InboundEvent::where('state', InboundEvent::PARKED)->orderBy('id')->each(function (InboundEvent $row) use (&$done, &$left) {
            DB::transaction(function () use ($row) {
                $row->attempts++;
                $this->apply($row);
                $row->save();
            });
            $row->state === InboundEvent::PROCESSED ? $done++ : $left++;
        });

        return [$done, $left];
    }

    private function answer(InboundEvent $row, bool $duplicate): JsonResponse
    {
        $body = array_filter([
            'state' => $row->state === InboundEvent::PROCESSED && $row->reason ? $row->reason : $row->state,
            'reason' => $row->state === InboundEvent::PARKED ? $row->reason : null,
            'payment_id' => $row->payment_id,
            'duplicate' => $duplicate ?: null,
        ], fn ($v) => $v !== null);

        return response()->json($body, $row->state === InboundEvent::PARKED ? 202 : 200);
    }

    /** Sets state, reason and payment_id on the row (not saved). */
    private function apply(InboundEvent $row): void
    {
        $data = json_decode($row->payload, true)['data'];
        $companyId = (int) $row->company_id;
        $bankTx = $data['bank_transaction_id'];
        $amount = (int) $data['amount']['amount_minor'];

        $park = function (string $reason) use ($row, $bankTx) {
            $row->state = InboundEvent::PARKED;
            $row->reason = $reason;
            Log::warning('inbound payment.received parked', ['event_id' => $row->event_id, 'reason' => $reason, 'bank_transaction_id' => $bankTx, 'document_number' => $row->getAttribute('subject_id')]);
        };

        $invoice = $this->resolveInvoice($companyId, $data['document_number'], $missing);
        if (! $invoice) {
            $park($missing);

            return;
        }

        $existing = Payment::where('company_id', $companyId)->where('bank_transaction_id', $bankTx)->first();
        if ($existing) {
            if ((int) $existing->invoice_id !== $invoice->id || (int) $existing->amount !== $amount) {
                $park('bank_transaction_conflict');

                return;
            }
            $row->fill(['state' => InboundEvent::PROCESSED, 'reason' => 'duplicate_bank_transaction', 'payment_id' => $existing->id, 'processed_at' => now()]);

            return;
        }

        $invoice->loadMissing('currency');
        if ((int) $invoice->credited_total >= (int) $invoice->total) {
            $park('invoice_voided');

            return;
        }
        if ($invoice->currency?->code !== $data['amount']['currency']) {
            $park('currency_mismatch');

            return;
        }
        if ($amount > (int) $invoice->due_amount) {
            $park('exceeds_due');

            return;
        }

        try {
            $payment = $this->book($invoice, $amount, $bankTx, $data['value_date'] ?? null, $data['method'] ?? 'eft');
        } catch (ValidationException $e) {
            $park('validation_failed');

            return;
        } catch (UniqueConstraintViolationException) {
            $payment = Payment::where('company_id', $companyId)->where('bank_transaction_id', $bankTx)->firstOrFail();
        }

        $row->fill(['state' => InboundEvent::PROCESSED, 'reason' => null, 'payment_id' => $payment->id, 'processed_at' => now()]);
    }

    /** The invoice for a document number: the invoice itself, or the invoice a converted quote became. */
    private function resolveInvoice(int $companyId, string $number, ?string &$missing): ?Invoice
    {
        $number = strtoupper(trim($number));

        $invoice = Invoice::where('company_id', $companyId)->where('invoice_number', $number)->first();
        if ($invoice) {
            if ($invoice->isIssued()) {
                return $invoice;
            }
            $missing = 'invoice_not_issued';

            return null;
        }

        $estimate = Estimate::where('company_id', $companyId)->where('estimate_number', $number)->first();
        if (! $estimate) {
            $missing = 'unknown_document';

            return null;
        }

        $converted = Invoice::where('company_id', $companyId)->where('estimate_id', $estimate->id)->first();
        if ($converted?->isIssued()) {
            return $converted;
        }

        $missing = 'quote_not_invoiced';

        return null;
    }

    private function book(Invoice $invoice, int $amount, string $bankTx, ?string $valueDate, string $method): Payment
    {
        $company = Company::findOrFail($invoice->company_id);
        $number = (new SerialNumberService)->setModel(new Payment)->setCompany($company->id)->setCustomer($invoice->customer_id)->getNextNumber();
        $methodId = PaymentMethod::where('company_id', $company->id)
            ->where(fn ($q) => $q->where('name', 'like', '%EFT%')->orWhere('name', 'like', '%Bank%'))
            ->value('id');

        $form = PaymentRequest::create('/api/v1/payments', 'POST', [
            'payment_date' => $valueDate ?? now()->format('Y-m-d'),
            'customer_id' => $invoice->customer_id,
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'exchange_rate' => 1,
            'payment_number' => $number,
            'payment_method_id' => $methodId,
            'bank_transaction_id' => $bankTx,
            'notes' => "Recorded from payment.received ({$method}), bank transaction {$bankTx}",
        ]);
        $form->headers->set('company', (string) $company->id);
        $form->setUserResolver(fn () => $company->owner);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        return $this->payments->create($form);
    }

    private function signatureValid(Request $request, string $id, string $body): bool
    {
        $timestamp = (string) $request->header('webhook-timestamp');
        $header = (string) $request->header('webhook-signature');
        $secrets = config('invoiceshelf.inbound_events.secrets');

        if ($id === '' || $header === '' || ! ctype_digit($timestamp) || ! $secrets) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > config('invoiceshelf.inbound_events.tolerance_seconds')) {
            return false;
        }

        $given = array_filter(array_map('trim', explode(' ', $header)));
        foreach ($secrets as $secret) {
            $expected = WebhookSigner::sign($secret, $id, (int) $timestamp, $body);
            foreach ($given as $candidate) {
                if (hash_equals($expected, $candidate)) {
                    return true;
                }
            }
        }

        return false;
    }
}
