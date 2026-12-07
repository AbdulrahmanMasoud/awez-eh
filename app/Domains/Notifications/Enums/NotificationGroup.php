<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums;

/**
 * What a notification is about, as the resident sees it in the app's settings: push is muted
 * per group. The database row is written whatever the group says.
 */
enum NotificationGroup: string
{
    /** Reviews of my listings, my craftsman's profile and my places: approved, rejected, taken down, verified, claimed. */
    case Listings = 'listings';
    case Requests = 'requests';
    case Bookings = 'bookings';
    case Reviews = 'reviews';
    /** What we tell the account itself: the outcome of a report it sent. */
    case Account = 'account';

    public function label(): string
    {
        return (string) __("notifications.groups.{$this->value}");
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
