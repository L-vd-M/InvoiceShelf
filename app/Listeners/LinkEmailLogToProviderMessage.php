<?php

namespace App\Listeners;

use App\Models\EmailLog;
use App\Services\Mail\EmailDeliveryService;
use Illuminate\Mail\Events\MessageSent;

class LinkEmailLogToProviderMessage
{
    public function __construct(private readonly EmailDeliveryService $deliveryService) {}

    public function handle(MessageSent $event): void
    {
        $headers = $event->message->getHeaders();

        $token = $headers->get('X-IS-Email-Log')?->getBodyAsString();
        $resendId = $headers->get('X-Resend-Email-ID')?->getBodyAsString();

        if (! $token || ! $resendId) {
            return;
        }

        $logId = EmailLog::query()->where('token', $token)->value('id');

        if ($logId) {
            $this->deliveryService->linkProviderMessage($logId, EmailDeliveryService::PROVIDER_RESEND, $resendId);
        }
    }
}
