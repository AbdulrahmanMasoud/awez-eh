<?php

declare(strict_types=1);

namespace App\Domains\Requests\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells a request's owner that an admin closed it, and why (`request_closed_by_admin`), in the
 * owner's own language. Database only; push comes in step 3.4.
 */
final class RequestClosedByAdmin extends Notification
{
    public function __construct(public readonly string $requestId, public readonly string $reason) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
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
