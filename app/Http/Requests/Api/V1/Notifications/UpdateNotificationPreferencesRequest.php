<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateNotificationPreferencesRequest extends FormRequest
{
    use SignedInRequest;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = ['push' => ['required', 'array:'.implode(',', NotificationGroup::values())]];

        foreach (NotificationGroup::values() as $group) {
            $rules["push.{$group}"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, bool>
     */
    public function push(): array
    {
        $push = [];

        foreach (NotificationGroup::values() as $group) {
            if ($this->has("push.{$group}")) {
                $push[$group] = $this->boolean("push.{$group}");
            }
        }

        return $push;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['push' => (string) __('notifications.attributes.push')];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'push' => ['description' => 'By group (`listings`, `requests`, `bookings`, `reviews`, `account`): `true` for push on, `false` for muted. A group left out keeps what it had.', 'example' => ['bookings' => true, 'reviews' => false]],
            'push.listings' => ['description' => 'Reviews of my listings, my profile and my places.', 'example' => true],
            'push.requests' => ['description' => 'Requests matched to me and replies to mine.', 'example' => true],
            'push.bookings' => ['description' => 'Every step of a booking.', 'example' => true],
            'push.reviews' => ['description' => 'Reviews of my work and answers to mine.', 'example' => false],
            'push.account' => ['description' => 'What we tell the account itself.', 'example' => true],
        ];
    }
}
