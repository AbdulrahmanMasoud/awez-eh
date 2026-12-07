<?php

declare(strict_types=1);

namespace App\Domains\Requests\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Str;

/**
 * Tells an account a resident wrote a request it can answer (`request_matched`), in the
 * account's own language (User::preferredLocale). Kept in the database and pushed (step 3.4). It
 * carries the beginning of the request's text, which the filter keeps free of numbers and links.
 */
final class NewMatchingRequest extends AppNotification
{
    public const int EXCERPT_LENGTH = 120;

    public function __construct(public readonly string $requestId) {}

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
        $request = ServiceRequest::query()->find($this->requestId);

        return [
            'type' => 'request_matched',
            'request_id' => $this->requestId,
            'area' => $request?->area->value,
            'title' => (string) __('requests.notifications.matched.title'),
            'body' => Str::limit($request instanceof ServiceRequest ? $request->body : '', self::EXCERPT_LENGTH),
        ];
    }
}
