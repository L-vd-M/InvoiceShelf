<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Mail\EmailDeliveryService;
use App\Services\Mail\ResendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Resend\Exceptions\WebhookSignatureVerificationException;
use Resend\WebhookSignature;

/**
 * Signed delivery events from Resend (Svix headers); the signature is the only authentication.
 */
class ResendWebhookController extends Controller
{
    public function __construct(
        private readonly ResendService $resend,
        private readonly EmailDeliveryService $delivery,
    ) {}

    public function __invoke(Request $request, ?int $company = null): JsonResponse
    {
        $scope = $company === null ? ResendService::GLOBAL_SCOPE : ResendService::COMPANY_SCOPE;
        $secret = $this->resend->webhookSecret($scope, $company);

        if (! $secret) {
            return response()->json(['error' => 'webhook_not_configured'], 404);
        }

        $headers = array_map(fn ($v) => is_array($v) ? ($v[0] ?? '') : $v, $request->headers->all());
        $body = $request->getContent();

        try {
            WebhookSignature::verify($body, $headers, $secret);
        } catch (WebhookSignatureVerificationException) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        $this->delivery->recordResendEvent((string) $headers['svix-id'], $payload);

        return response()->json(['received' => true]);
    }
}
