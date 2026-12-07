<?php

declare(strict_types=1);

namespace App\Domains\Requests\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * Tells a request's owner that an admin closed it, and why (`request_closed_by_admin`), in the
 * owner's own language. Kept in the database and pushed (step 3.4).
 */
final class RequestClosedByAdmin extends AppNotification
{
    public function __construct(public readonly string $requestId, public readonly string $reason) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Requests;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->requestId;
    }

    #[\Override]
    public function route(): string
    {
        return "/requests/{$this->requestId}";
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        return [
            'type' => 'request_closed_by_admin',
            'request_id' => $this->requestId,
            'title' => (string) __('requests.notifications.closed_by_admin.title'),
            'body' => (string) __('requests.notifications.closed_by_admin.body'),
            'reason' => $this->reason,
        ];
    }
}
