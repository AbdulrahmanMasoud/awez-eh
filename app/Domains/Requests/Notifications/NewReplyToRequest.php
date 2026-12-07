<?php

declare(strict_types=1);

namespace App\Domains\Requests\Notifications;

use App\Domains\Requests\Models\RequestReply;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells a request's owner that someone answered it (`request_replied`), in the owner's own
 * language. Database only; push comes in step 3.4. Sent once per reply, not when it is edited.
 */
final class NewReplyToRequest extends Notification
{
    public function __construct(public readonly string $requestId, public readonly string $replyId) {}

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
        $body = RequestReply::query()->whereKey($this->replyId)->value('body');

        return [
            'type' => 'request_replied',
            'request_id' => $this->requestId,
            'reply_id' => $this->replyId,
            'title' => (string) __('requests.notifications.replied.title'),
            'body' => Str::limit(is_string($body) ? $body : '', NewMatchingRequest::EXCERPT_LENGTH),
        ];
    }
}
