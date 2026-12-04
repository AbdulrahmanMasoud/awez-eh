<?php

declare(strict_types=1);

namespace App\Domains\Services\Notifications;

use App\Domains\Services\Enums\ProviderVerification;
use Illuminate\Notifications\Notification;

/**
 * Tells a craftsman their verification was approved (the badge is on) or refused, with the reason,
 * in their own language. Database only; push comes in step 3.4.
 */
final class ProviderVerificationReviewed extends Notification
{
    public function __construct(
        public readonly string $providerId,
        public readonly ProviderVerification $verification,
        public readonly ?string $reason,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => "provider_verification_{$this->verification->value}",
            'provider_id' => $this->providerId,
            'title' => (string) __("services.verification_notifications.{$this->verification->value}.title"),
            'body' => (string) __("services.verification_notifications.{$this->verification->value}.body"),
            'reason' => $this->reason,
        ];
    }
}
