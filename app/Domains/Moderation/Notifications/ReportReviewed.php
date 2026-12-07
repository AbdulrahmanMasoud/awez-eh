<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * Tells a resident that a moderator looked at their report (`report_reviewed`), in their own
 * language. It says that we looked, never what was done to someone else. Kept in the
 * database and pushed (step 3.4).
 */
final class ReportReviewed extends AppNotification
{
    public function __construct(public readonly string $reportId) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Account;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->reportId;
    }

    #[\Override]
    public function route(): string
    {
        return "/reports/{$this->reportId}";
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        return [
            'type' => 'report_reviewed',
            'report_id' => $this->reportId,
            'title' => (string) __('moderation.notifications.report_reviewed.title'),
            'body' => (string) __('moderation.notifications.report_reviewed.body'),
        ];
    }
}
