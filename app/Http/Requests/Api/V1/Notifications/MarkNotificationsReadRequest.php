<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Notifications;

use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;

final class MarkNotificationsReadRequest extends FormRequest
{
    use SignedInRequest;

    public const int MAX_IDS = 100;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'all' => ['sometimes', 'accepted'],
            'ids' => ['required_without:all', 'array', 'min:1', 'max:'.self::MAX_IDS],
            'ids.*' => ['uuid'],
        ];
    }

    /**
     * @return list<string>|null null for all
     */
    public function ids(): ?array
    {
        if ($this->boolean('all')) {
            return null;
        }

        return array_values(array_filter((array) $this->input('ids', []), is_string(...)));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['ids' => (string) __('notifications.attributes.ids'), 'all' => (string) __('notifications.attributes.all')];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'ids' => ['description' => 'The notifications to mark as read, at most 100. Needed unless `all` is sent.', 'example' => ['9d5f1c3e-8a52-4a8e-9b6e-5d2a7c1e4f10']],
            'all' => ['description' => '`true` to mark every notification as read.', 'example' => false],
        ];
    }
}
