<?php

declare(strict_types=1);

namespace App\Domains\Services\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * To a craftsman whose availability for urgent jobs ended by itself.
 */
final class AvailabilityEnded extends AppNotification
{
    public function __construct(public readonly string $providerId, public readonly int $hours) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Bookings;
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
            'type' => 'provider_availability_ended',
            'provider_id' => $this->providerId,
            'title' => (string) __('services.availability_notifications.ended.title'),
            'body' => trans_choice('services.availability_notifications.ended.body', $this->hours, ['hours' => $this->hours]),
        ];
    }
}
