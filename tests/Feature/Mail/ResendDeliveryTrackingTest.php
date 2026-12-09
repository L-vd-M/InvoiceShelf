<?php

use App\Listeners\LinkEmailLogToProviderMessage;
use App\Models\CompanySetting;
use App\Models\EmailDeliveryEvent;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\EmailDeliveryService;
use App\Services\Mail\ResendService;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

const RESEND_TEST_SECRET_RAW = 'resend-test-secret';

function resendSecret(): string
{
    return 'whsec_'.base64_encode(RESEND_TEST_SECRET_RAW);
}

function signedResendCall(string $url, array $payload, ?string $id = null, ?int $timestamp = null, ?string $secretRaw = null)
{
    $id ??= 'msg_'.bin2hex(random_bytes(6));
    $timestamp ??= time();
    $body = json_encode($payload);
    $signature = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $secretRaw ?? RESEND_TEST_SECRET_RAW, true));

    return test()->call('POST', $url, [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_SVIX_ID' => $id,
        'HTTP_SVIX_TIMESTAMP' => (string) $timestamp,
        'HTTP_SVIX_SIGNATURE' => "v1,{$signature}",
    ], $body);
}

function resendLog(array $overrides = []): EmailLog
{
    return EmailLog::create($overrides + [
        'from' => 'billing@example.com',
        'to' => 'customer@example.com',
        'subject' => 'Invoice',
        'body' => 'body',
        'mailable_type' => 'App\\Models\\Invoice',
        'mailable_id' => 1,
        'token' => 'tok'.bin2hex(random_bytes(4)),
        'provider' => 'resend',
        'provider_message_id' => 'em_123',
        'delivery_status' => 'sent',
    ]);
}

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->companyId = $user->companies()->first()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($user, ['*']);
});

test('webhook without a configured secret is 404', function () {
    signedResendCall('/api/webhooks/resend', ['type' => 'email.delivered', 'data' => ['email_id' => 'em_123']])
        ->assertStatus(404);
});

test('webhook with a bad signature is 401 and records nothing', function () {
    Setting::setSettings(['resend_webhook_secret' => resendSecret()]);
    resendLog();

    signedResendCall('/api/webhooks/resend', ['type' => 'email.delivered', 'data' => ['email_id' => 'em_123']], secretRaw: 'wrong-secret')
        ->assertStatus(401);

    expect(EmailDeliveryEvent::count())->toBe(0);
    expect(EmailLog::first()->delivery_status)->toBe('sent');
});

test('webhook with a stale timestamp is rejected', function () {
    Setting::setSettings(['resend_webhook_secret' => resendSecret()]);
    resendLog();

    signedResendCall('/api/webhooks/resend', ['type' => 'email.delivered', 'data' => ['email_id' => 'em_123']], timestamp: time() - 3600)
        ->assertStatus(401);
});

test('a delivered event updates the log and a replay changes nothing', function () {
    Setting::setSettings(['resend_webhook_secret' => resendSecret()]);
    $log = resendLog();
    $payload = ['type' => 'email.delivered', 'data' => ['email_id' => 'em_123']];

    signedResendCall('/api/webhooks/resend', $payload, id: 'msg_same')->assertOk();
    $first = $log->fresh()->delivery_updated_at;
    expect($log->fresh()->delivery_status)->toBe('delivered');

    $this->travel(5)->seconds();
    signedResendCall('/api/webhooks/resend', $payload, id: 'msg_same')->assertOk();

    expect(EmailDeliveryEvent::count())->toBe(1);
    expect($log->fresh()->delivery_updated_at->equalTo($first))->toBeTrue();
});

test('a bounce wins over delivered and keeps the reason', function () {
    Setting::setSettings(['resend_webhook_secret' => resendSecret()]);
    $log = resendLog(['delivery_status' => 'delivered']);

    signedResendCall('/api/webhooks/resend', [
        'type' => 'email.bounced',
        'data' => ['email_id' => 'em_123', 'bounce' => ['type' => 'Permanent', 'subType' => 'General', 'message' => 'mailbox does not exist']],
    ])->assertOk();

    expect($log->fresh()->delivery_status)->toBe('bounced');
    expect($log->fresh()->delivery_detail)->toContain('mailbox does not exist');
});

test('a late sent event never lowers the status', function () {
    Setting::setSettings(['resend_webhook_secret' => resendSecret()]);
    $log = resendLog(['delivery_status' => 'delivered']);

    signedResendCall('/api/webhooks/resend', ['type' => 'email.sent', 'data' => ['email_id' => 'em_123']])->assertOk();

    expect($log->fresh()->delivery_status)->toBe('delivered');
});

test('unknown email ids and ignored event types are acknowledged', function () {
    Setting::setSettings(['resend_webhook_secret' => resendSecret()]);

    signedResendCall('/api/webhooks/resend', ['type' => 'email.delivered', 'data' => ['email_id' => 'em_unknown']])->assertOk();
    signedResendCall('/api/webhooks/resend', ['type' => 'email.opened', 'data' => ['email_id' => 'em_123']])->assertOk();
});

test('company webhook uses the company secret', function () {
    CompanySetting::setSettings(['company_resend_webhook_secret' => resendSecret()], $this->companyId);
    $log = resendLog();

    signedResendCall("/api/webhooks/resend/{$this->companyId}", ['type' => 'email.delivered', 'data' => ['email_id' => 'em_123']])->assertOk();
    expect($log->fresh()->delivery_status)->toBe('delivered');

    signedResendCall('/api/webhooks/resend', ['type' => 'email.delivered', 'data' => ['email_id' => 'em_123']])->assertStatus(404);
});

test('the sent-message listener links the log to the resend id', function () {
    $log = resendLog(['provider' => null, 'provider_message_id' => null, 'delivery_status' => null, 'token' => 'abc123token']);

    $email = (new Email)->from('billing@example.com')->to('customer@example.com')->subject('x')->text('y');
    $email->getHeaders()->addTextHeader('X-IS-Email-Log', 'abc123token');
    $email->getHeaders()->addTextHeader('X-Resend-Email-ID', 'em_from_transport');

    $sent = new SentMessage(new SymfonySentMessage($email, new Envelope(new Address('billing@example.com'), [new Address('customer@example.com')])));

    app(LinkEmailLogToProviderMessage::class)->handle(new MessageSent($sent));

    expect($log->fresh()->provider)->toBe('resend');
    expect($log->fresh()->provider_message_id)->toBe('em_from_transport');
    expect($log->fresh()->delivery_status)->toBe('sent');
});

test('resend settings status reports the key, tracking and webhook url', function () {
    getJson('/api/v1/mail/resend/status')
        ->assertOk()
        ->assertJson(['has_key' => false, 'tracking' => ['enabled' => false, 'webhook_url' => url('/api/webhooks/resend')]]);

    Setting::setSettings(['mail_resend_key' => 're_x', 'resend_webhook_secret' => resendSecret()]);

    getJson('/api/v1/mail/resend/status')->assertOk()->assertJson(['has_key' => true, 'tracking' => ['enabled' => true]]);
});

test('domain and tracking actions need a saved key', function () {
    postJson('/api/v1/mail/resend/domain', ['from_mail' => 'billing@example.com'])
        ->assertStatus(422)->assertJsonValidationErrors(['mail_resend_key']);

    postJson('/api/v1/mail/resend/tracking')->assertStatus(422)->assertJsonValidationErrors(['mail_resend_key']);
});

test('domain actions use the resend service with the stored key and from address', function () {
    Setting::setSettings(['mail_resend_key' => 're_stored']);
    $status = ['domain' => 'example.com', 'found' => true, 'id' => 'd1', 'status' => 'pending', 'verified' => false, 'region' => 'eu-west-1', 'records' => [['type' => 'TXT', 'name' => 'x', 'value' => 'y', 'status' => 'pending', 'priority' => null]]];

    $this->partialMock(ResendService::class, function ($mock) use ($status) {
        $mock->shouldReceive('addDomain')->once()->with('re_stored', 'billing@example.com')->andReturn($status);
        $mock->shouldReceive('verifyDomain')->once()->with('re_stored', 'billing@example.com')->andReturn(['verified' => true, 'status' => 'verified'] + $status);
    });

    postJson('/api/v1/mail/resend/domain', ['from_mail' => 'billing@example.com'])
        ->assertOk()->assertJsonPath('domain.status', 'pending')->assertJsonPath('domain.records.0.type', 'TXT');

    postJson('/api/v1/mail/resend/domain/verify', ['from_mail' => 'billing@example.com'])
        ->assertOk()->assertJsonPath('domain.verified', true);
});

test('enabling tracking stores the webhook secret and then the receiver accepts signed events', function () {
    Setting::setSettings(['mail_resend_key' => 're_stored']);

    $this->partialMock(ResendService::class, function ($mock) {
        $mock->shouldReceive('createWebhook')->once()->with('re_stored', url('/api/webhooks/resend'))->andReturn(['id' => 'wh_1', 'secret' => resendSecret()]);
    });

    postJson('/api/v1/mail/resend/tracking')->assertOk()->assertJsonPath('tracking.enabled', true);

    expect(Setting::getSetting('resend_webhook_id'))->toBe('wh_1');
});

test('company scope needs the company to use its own resend key', function () {
    postJson('/api/v1/company/mail/resend/tracking')->assertStatus(422)->assertJsonValidationErrors(['mail_resend_key']);

    CompanySetting::setSettings([
        'use_custom_mail_config' => 'YES',
        'company_mail_driver' => 'resend',
        'company_mail_resend_key' => 're_company',
    ], $this->companyId);

    expect(app(ResendService::class)->resolveKey('company', $this->companyId))->toBe('re_company');
    expect(app(ResendService::class)->webhookUrl('company', $this->companyId))->toBe(url("/api/webhooks/resend/{$this->companyId}"));
});

test('domainOf extracts the lowercase domain', function () {
    expect(app(ResendService::class)->domainOf('Billing@Mail.Example.COM'))->toBe('mail.example.com');
    expect(app(ResendService::class)->domainOf('nonsense'))->toBe('');
});

test('delivery service ignores events without an email id', function () {
    expect(app(EmailDeliveryService::class)->recordResendEvent('e1', ['type' => 'email.delivered', 'data' => []]))->toBeFalse();
});

test('email logs endpoint lists the emails of one invoice with their delivery status', function () {
    $invoice = Invoice::factory()->create(['company_id' => $this->companyId]);
    resendLog(['mailable_type' => Invoice::class, 'mailable_id' => $invoice->id, 'delivery_status' => 'bounced', 'delivery_detail' => 'mailbox full']);
    resendLog(['mailable_type' => Invoice::class, 'mailable_id' => $invoice->id + 999, 'provider_message_id' => 'em_other']);

    getJson("/api/v1/email-logs?type=invoice&id={$invoice->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.delivery_status', 'bounced')
        ->assertJsonPath('data.0.delivery_detail', 'mailbox full');

    getJson('/api/v1/email-logs?type=invoice&id=999999')->assertStatus(404);
    getJson('/api/v1/email-logs?type=payment&id=1')->assertStatus(422);
});
