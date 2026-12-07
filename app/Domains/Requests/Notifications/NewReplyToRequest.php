<?php

declare(strict_types=1);

namespace App\Domains\Requests\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\Requests\Models\RequestReply;
use Illuminate\Support\Str;

/**
 * Tells a request's owner that someone answered it (`request_replied`), in the owner's own
 * language. Kept in the database and pushed (step 3.4). Sent once per reply, not when it is edited.
 */
final class NewReplyToRequest extends AppNotification
{
    public function __construct(public readonly string $requestId, public readonly string $replyId) {}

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
