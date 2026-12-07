<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Notifications;

use App\Domains\Notifications\Channels\PushChannel;
use App\Domains\Notifications\Enums\NotificationGroup;
use Illuminate\Notifications\Notification;

/**
 * Every notification an account gets: kept in the database, where the app lists it, and pushed
 * to the account's devices unless its group is muted. Both are written in the account's own
 * language (User::preferredLocale).
 *
 * The stored data always carries `type`, `title`, `body`, `group`, `subject_id` and `route`,
 * beside what the notification adds (the ids the app already reads, a reason).
 */
abstract class AppNotification extends Notification
{
    /** The key, in a stored notification, that says its push ignores mutes. */
    public const string IGNORES_MUTES = 'ignores_mutes';

    /**
     * @return list<string>
     */
    final public function via(object $notifiable): array
    {
        return ['database', PushChannel::class];
    }

    /**
     * @return array<string, string|null>
     */
    final public function toArray(object $notifiable): array
    {
        return [
            ...$this->content(),
            'group' => $this->group()->value,
            'subject_id' => $this->subjectId(),
            'route' => $this->route(),
            ...($this->ignoresMutes() ? [self::IGNORES_MUTES => '1'] : []),
        ];
    }

    /**
     * Whether the push goes out even to an account that muted the group. False for nearly all:
     * true only where the account itself asked to be reached now (an available craftsman).
     */
    public function ignoresMutes(): bool
    {
        return false;
    }

    abstract public function group(): NotificationGroup;

    /** The id of what this is about: the booking, the request, the listing. */
    abstract public function subjectId(): string;

    /** The screen the app opens when the notification is tapped: `/bookings/{id}`. */
    abstract public function route(): string;

    /**
     * `type`, `title` and `body`, and whatever else the app reads for this kind.
     *
     * @return array<string, string|null>
     */
    abstract protected function content(): array;
}
