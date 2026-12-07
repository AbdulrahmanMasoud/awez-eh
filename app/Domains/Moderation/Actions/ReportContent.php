<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ReportReason;
use App\Domains\Moderation\Enums\ReportStatus;
use App\Domains\Moderation\Exceptions\AlreadyReported;
use App\Domains\Moderation\Exceptions\NothingToReport;
use App\Domains\Moderation\Exceptions\TooManyReports;
use App\Domains\Moderation\Models\Report;
use App\Domains\Moderation\Settings\ModerationSettings;
use App\Domains\Moderation\Support\ReportableKinds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A resident with a confirmed number reports something they can see, and not their own: one
 * open report per item, and so many a day (settings). Content nobody reviewed before it showed
 * (a request, a reply) is hidden at once when its open reports, from different accounts with
 * confirmed numbers, reach the settings' number; it then waits for a moderator. Reviewed content
 * is never hidden by reports. The count and the hiding happen in the report's own transaction,
 * with the reporter's row locked, so the daily limit holds for calls sent at once.
 */
final readonly class ReportContent
{
    private const int HOURS_IN_DAY = 24;

    public function __construct(private ReportableKinds $kinds, private ModerationSettings $settings) {}

    public function handle(User $reporter, string $type, string $id, ReportReason $reason, ?string $note = null): Report
    {
        if ($reporter->needsPhone()) {
            throw new PhoneRequired;
        }

        if (! $this->kinds->has($type)) {
            throw new NothingToReport;
        }

        $kind = $this->kinds->of($type);
        $item = $kind->find($id);

        if (! $item instanceof Model || ! $kind->mayBeReportedBy($item, $reporter)) {
            throw new NothingToReport;
        }

        try {
            return DB::transaction(function () use ($reporter, $kind, $item, $reason, $note): Report {
                User::query()->whereKey($reporter->id)->lockForUpdate()->first();

                $limit = $this->settings->reports_per_day;

                if ($reporter->reports()->where('created_at', '>', Date::now()->subHours(self::HOURS_IN_DAY))->count() >= $limit) {
                    throw new TooManyReports($limit);
                }

                if ($reporter->reports()->where('status', ReportStatus::Open)->whereMorphedTo('reportable', $item)->exists()) {
                    throw new AlreadyReported;
                }

                $report = new Report(['reason' => $reason, 'note' => $note === null || trim($note) === '' ? null : trim($note)]);
                $report->forceFill([
                    'user_id' => $reporter->id,
                    'reportable_type' => $item->getMorphClass(),
                    'reportable_id' => $item->getKey(),
                    'status' => ReportStatus::Open,
                ])->save();

                if ($kind->hidesAfterReports() && ! $kind->isHidden($item) && $this->openReportsOf($report) >= $this->settings->hide_after_reports) {
                    $kind->hide($item);
                }

                return $report;
            });
        } catch (UniqueConstraintViolationException) {
            // Two calls at once: the partial unique index kept one.
            throw new AlreadyReported;
        }
    }

    /** Open reports of the same item from accounts whose number is confirmed, each account once. */
    private function openReportsOf(Report $report): int
    {
        return Report::query()
            ->where('reportable_type', $report->reportable_type)
            ->where('reportable_id', $report->reportable_id)
            ->where('status', ReportStatus::Open)
            ->whereRelation('user', fn ($users) => $users->whereNotNull('phone_verified_at'))
            ->distinct()
            ->count('user_id');
    }
}
