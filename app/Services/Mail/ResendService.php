<?php

namespace App\Services\Mail;

use App\Models\CompanySetting;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;
use Resend\Client;
use Throwable;

/**
 * Resend account calls made with the API key stored in the mail settings: sender domain
 * verification and the delivery webhook. Sending itself goes through Laravel's own transport.
 */
class ResendService
{
    public const GLOBAL_SCOPE = 'global';

    public const COMPANY_SCOPE = 'company';

    public const REGION = 'eu-west-1';

    public const WEBHOOK_EVENTS = [
        'email.sent',
        'email.delivered',
        'email.delivery_delayed',
        'email.bounced',
        'email.complained',
        'email.failed',
        'email.suppressed',
    ];

    public function resolveKey(string $scope, int|string|null $companyId = null): ?string
    {
        if ($scope === self::COMPANY_SCOPE) {
            return $this->companyUsesResend($companyId)
                ? (CompanySetting::getSetting('company_mail_resend_key', $companyId) ?: null)
                : null;
        }

        return Setting::getSetting('mail_resend_key') ?: (config('services.resend.key') ?: null);
    }

    public function companyUsesResend(int|string|null $companyId): bool
    {
        return CompanySetting::getSetting('use_custom_mail_config', $companyId) === 'YES'
            && CompanySetting::getSetting('company_mail_driver', $companyId) === 'resend';
    }

    public function webhookSecret(string $scope, int|string|null $companyId = null): ?string
    {
        return $scope === self::COMPANY_SCOPE
            ? (CompanySetting::getSetting('company_resend_webhook_secret', $companyId) ?: null)
            : (Setting::getSetting('resend_webhook_secret') ?: null);
    }

    public function webhookUrl(string $scope, int|string|null $companyId = null): string
    {
        return $scope === self::COMPANY_SCOPE
            ? url("/api/webhooks/resend/{$companyId}")
            : url('/api/webhooks/resend');
    }

    public function domainOf(string $address): string
    {
        return strtolower(trim(substr(strrchr($address, '@') ?: '', 1)));
    }

    /**
     * Domain verification state for the domain of a from-address.
     *
     * @return array{domain: string, found: bool, id: ?string, status: ?string, verified: bool, region: ?string, records: array}
     */
    public function domainStatus(string $key, string $fromMail): array
    {
        $domain = $this->domainOf($fromMail);
        $empty = ['domain' => $domain, 'found' => false, 'id' => null, 'status' => null, 'verified' => false, 'region' => null, 'records' => []];

        if ($domain === '') {
            return $empty;
        }

        $match = $this->findDomain($key, $domain);

        return $match ? $this->describe($this->call($key, fn (Client $c) => $c->domains->get($match['id'])), $domain) : $empty;
    }

    public function addDomain(string $key, string $fromMail): array
    {
        $domain = $this->domainOf($fromMail);

        if ($domain === '') {
            throw ValidationException::withMessages(['from_mail' => [__('validation.email', ['attribute' => 'from_mail'])]]);
        }

        if (! $this->findDomain($key, $domain)) {
            $this->call($key, fn (Client $c) => $c->domains->create(['name' => $domain, 'region' => self::REGION]));
        }

        return $this->domainStatus($key, $fromMail);
    }

    public function verifyDomain(string $key, string $fromMail): array
    {
        $match = $this->findDomain($key, $this->domainOf($fromMail));

        if ($match) {
            $this->call($key, fn (Client $c) => $c->domains->verify($match['id']));
        }

        return $this->domainStatus($key, $fromMail);
    }

    /**
     * Create the delivery webhook at Resend; returns the signing secret, which is shown once by Resend.
     *
     * @return array{id: string, secret: string}
     */
    public function createWebhook(string $key, string $endpoint): array
    {
        $webhook = $this->call($key, fn (Client $c) => $c->webhooks->create([
            'endpoint' => $endpoint,
            'events' => self::WEBHOOK_EVENTS,
        ]));

        return ['id' => (string) $webhook->id, 'secret' => (string) $webhook->signing_secret];
    }

    private function findDomain(string $key, string $domain): ?array
    {
        $list = $this->call($key, fn (Client $c) => $c->domains->list());

        foreach ($list->data ?? [] as $item) {
            $name = strtolower((string) ($item->name ?? ''));

            if ($name === $domain || str_ends_with($domain, '.'.$name)) {
                return ['id' => (string) $item->id, 'name' => $name];
            }
        }

        return null;
    }

    private function describe(object $domain, string $requested): array
    {
        $status = (string) ($domain->status ?? '');
        $records = [];

        foreach ($domain->records ?? [] as $record) {
            $record = (array) $record;
            $records[] = [
                'type' => $record['type'] ?? '',
                'name' => $record['name'] ?? '',
                'value' => $record['value'] ?? '',
                'status' => $record['status'] ?? '',
                'priority' => $record['priority'] ?? null,
            ];
        }

        return [
            'domain' => (string) ($domain->name ?? $requested),
            'found' => true,
            'id' => (string) $domain->id,
            'status' => $status,
            'verified' => $status === 'verified',
            'region' => $domain->region ?? null,
            'records' => $records,
        ];
    }

    private function call(string $key, callable $fn): mixed
    {
        try {
            return $fn(\Resend::client($key));
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['mail_resend_key' => [$e->getMessage()]]);
        }
    }
}
