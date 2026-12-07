<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells a resident that a moderator looked at their report (`report_reviewed`), in their own
 * language. It says that we looked, never what was done to someone else. Database only; push
 * comes in step 3.4.
 */
final class ReportReviewed extends Notification
{
    public function __construct(public readonly string $reportId) {}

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
        return [
            'type' => 'report_reviewed',
            'report_id' => $this->reportId,
            'title' => (string) __('moderation.notifications.report_reviewed.title'),
            'body' => (string) __('moderation.notifications.report_reviewed.body'),
        ];
    }
}
