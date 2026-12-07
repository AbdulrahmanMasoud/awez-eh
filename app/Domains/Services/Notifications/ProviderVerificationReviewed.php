<?php

declare(strict_types=1);

namespace App\Domains\Services\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\Services\Enums\ProviderVerification;

/**
 * Tells a craftsman their verification was approved (the badge is on) or refused, with the reason,
 * in their own language. Kept in the database and pushed (step 3.4).
 */
final class ProviderVerificationReviewed extends AppNotification
{
    public function __construct(
        public readonly string $providerId,
        public readonly ProviderVerification $verification,
        public readonly ?string $reason,
    ) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Listings;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->providerId;
    }

    #[\Override]
    public function route(): string
    {
        return '/me/provider';
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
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
