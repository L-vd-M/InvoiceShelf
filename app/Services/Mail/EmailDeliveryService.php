<?php

namespace App\Services\Mail;

use App\Models\EmailDeliveryEvent;
use App\Models\EmailLog;
use Illuminate\Database\UniqueConstraintViolationException;

class EmailDeliveryService
{
    public const PROVIDER_RESEND = 'resend';

    /**
     * Resend event type to delivery status. Unlisted types (opened, clicked, received) are ignored.
     */
    private const STATUS_BY_EVENT = [
        'email.sent' => 'sent',
        'email.delivery_delayed' => 'delayed',
        'email.delivered' => 'delivered',
        'email.failed' => 'failed',
        'email.suppressed' => 'suppressed',
        'email.bounced' => 'bounced',
        'email.complained' => 'complained',
    ];

    /**
     * A status never moves to a lower rank, so a late "sent" cannot overwrite "delivered".
     */
    private const RANK = [
        'queued' => 0,
        'sent' => 1,
        'delayed' => 2,
        'delivered' => 3,
        'failed' => 4,
        'suppressed' => 4,
        'bounced' => 5,
        'complained' => 5,
    ];

    public function linkProviderMessage(int|string $emailLogId, string $provider, string $providerMessageId): void
    {
        EmailLog::query()->whereKey($emailLogId)->update([
            'provider' => $provider,
            'provider_message_id' => $providerMessageId,
            'delivery_status' => 'sent',
            'delivery_updated_at' => now(),
        ]);
    }

    /**
     * Record one provider event. Returns false for a replay (same event id) or an event that needs no action.
     */
    public function recordResendEvent(string $eventId, array $payload): bool
    {
        $type = (string) ($payload['type'] ?? '');
        $status = self::STATUS_BY_EVENT[$type] ?? null;
        $emailId = $payload['data']['email_id'] ?? null;

        if (! $status || ! $emailId) {
            return false;
        }

        $log = EmailLog::query()
            ->where('provider', self::PROVIDER_RESEND)
            ->where('provider_message_id', $emailId)
            ->first();

        try {
            EmailDeliveryEvent::create([
                'email_log_id' => $log?->id,
                'event_id' => $eventId,
                'type' => $type,
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        if (! $log) {
            return true;
        }

        $current = $log->delivery_status ?? 'queued';

        if ((self::RANK[$status] ?? 0) < (self::RANK[$current] ?? 0)) {
            return true;
        }

        $log->update([
            'delivery_status' => $status,
            'delivery_detail' => $this->detail($payload),
            'delivery_updated_at' => now(),
        ]);

        return true;
    }

    private function detail(array $payload): ?string
    {
        $bounce = $payload['data']['bounce'] ?? null;

        if (is_array($bounce)) {
            return trim(($bounce['type'] ?? '').' '.($bounce['subType'] ?? '').': '.($bounce['message'] ?? ''), ' :');
        }

        return $payload['data']['reason'] ?? null;
    }
}
