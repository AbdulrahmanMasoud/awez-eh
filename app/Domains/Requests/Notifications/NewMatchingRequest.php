<?php

declare(strict_types=1);

namespace App\Domains\Requests\Notifications;

use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells an account a resident wrote a request it can answer (`request_matched`), in the
 * account's own language (User::preferredLocale). Database only; push comes in step 3.4. It
 * carries the beginning of the request's text, which the filter keeps free of numbers and links.
 */
final class NewMatchingRequest extends Notification
{
    public const int EXCERPT_LENGTH = 120;

    public function __construct(public readonly string $requestId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(object $notifiable): array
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
