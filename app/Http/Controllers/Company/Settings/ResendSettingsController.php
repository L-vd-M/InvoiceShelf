<?php

namespace App\Http\Controllers\Company\Settings;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Setting;
use App\Services\Mail\ResendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ResendSettingsController extends Controller
{
    public function __construct(private readonly ResendService $resend) {}

    public function status(Request $request): JsonResponse
    {
        [$scope, $companyId, $key] = $this->context($request);

        $fromMail = (string) $request->query('from_mail', '');

        return response()->json($this->payload($scope, $companyId, $key, $fromMail, withDomain: $key !== null && $fromMail !== ''));
    }

    public function addDomain(Request $request): JsonResponse
    {
        [$scope, $companyId, $key] = $this->context($request);
        $fromMail = $this->fromMail($request);

        $domain = $this->resend->addDomain($this->requireKey($key), $fromMail);

        return response()->json($this->payload($scope, $companyId, $key, $fromMail, domain: $domain));
    }

    public function verifyDomain(Request $request): JsonResponse
    {
        [$scope, $companyId, $key] = $this->context($request);
        $fromMail = $this->fromMail($request);

        $domain = $this->resend->verifyDomain($this->requireKey($key), $fromMail);

        return response()->json($this->payload($scope, $companyId, $key, $fromMail, domain: $domain));
    }

    public function enableTracking(Request $request): JsonResponse
    {
        [$scope, $companyId, $key] = $this->context($request);

        $webhook = $this->resend->createWebhook($this->requireKey($key), $this->resend->webhookUrl($scope, $companyId));

        if ($scope === ResendService::COMPANY_SCOPE) {
            CompanySetting::setSettings([
                'company_resend_webhook_id' => $webhook['id'],
                'company_resend_webhook_secret' => $webhook['secret'],
            ], $companyId);
        } else {
            Setting::setSettings([
                'resend_webhook_id' => $webhook['id'],
                'resend_webhook_secret' => $webhook['secret'],
            ]);
        }

        return response()->json($this->payload($scope, $companyId, $key, (string) $request->input('from_mail', '')));
    }

    /**
     * @return array{0: string, 1: int|string|null, 2: ?string}
     */
    private function context(Request $request): array
    {
        $scope = $request->route('scope') === ResendService::COMPANY_SCOPE
            ? ResendService::COMPANY_SCOPE
            : ResendService::GLOBAL_SCOPE;

        if ($scope === ResendService::COMPANY_SCOPE) {
            $this->authorize('owner only');
            $companyId = $request->header('company');
        } else {
            $this->authorize('manage email config');
            $companyId = null;
        }

        return [$scope, $companyId, $this->resend->resolveKey($scope, $companyId)];
    }

    private function requireKey(?string $key): string
    {
        if (! $key) {
            throw ValidationException::withMessages(['mail_resend_key' => ['Save the Resend API key first.']]);
        }

        return $key;
    }

    private function fromMail(Request $request): string
    {
        return (string) $request->validate(['from_mail' => ['required', 'string', 'email']])['from_mail'];
    }

    private function payload(string $scope, int|string|null $companyId, ?string $key, string $fromMail, ?array $domain = null, bool $withDomain = false): array
    {
        if ($withDomain && $domain === null) {
            try {
                $domain = $this->resend->domainStatus((string) $key, $fromMail);
            } catch (ValidationException $e) {
                $domain = null;
                $domainError = collect($e->errors())->flatten()->first();
            }
        }

        return [
            'has_key' => $key !== null,
            'domain' => $domain,
            'domain_error' => $domainError ?? null,
            'tracking' => [
                'enabled' => $this->resend->webhookSecret($scope, $companyId) !== null,
                'webhook_url' => $this->resend->webhookUrl($scope, $companyId),
            ],
        ];
    }
}
