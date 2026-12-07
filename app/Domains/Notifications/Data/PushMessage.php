<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Data;

use Spatie\LaravelData\Data;

/**
 * What a device receives: the words it shows, and what the app needs to open the right screen.
 */
final class PushMessage extends Data
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        /** The notification's `type`: `booking_confirmed`, `request_matched`, ... */
        public readonly string $kind,
        /** The id of what it is about (a booking, a request, ...). */
        public readonly string $subjectId,
        /** The app's screen: `/bookings/{id}`. */
        public readonly string $route,
        /** The database notification it came from, so the app can mark it read. */
        public readonly string $notificationId,
    ) {}

    /**
     * FCM's data payload: strings only.
     *
     * @return array<string, string>
     */
    public function payload(): array
    {
        return [
            'kind' => $this->kind,
            'id' => $this->subjectId,
            'route' => $this->route,
            'notification_id' => $this->notificationId,
        ];
    }
}
