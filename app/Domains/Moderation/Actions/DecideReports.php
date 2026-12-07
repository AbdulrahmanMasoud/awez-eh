<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Actions\SuspendUser;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Contracts\ReportableKind;
use App\Domains\Moderation\Enums\ReportDecision;
use App\Domains\Moderation\Enums\ReportStatus;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Models\Report;
use App\Domains\Moderation\Notifications\ReportReviewed;
use App\Domains\Moderation\Support\ReportableKinds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A moderator decides the open reports of one item, all at once (البلاغات in the panel).
 *
 * - Dismiss: nothing was wrong. The reports are dismissed, and an item its reports hid shows again.
 * - Act: the item's own domain acts on it (a listing is taken down, a request closed, a reply
 *   hidden, an account suspended), with a reason, and the reports are resolved. The moderator may
 *   also suspend the account behind the item.
 *
 * Either way every open report of the item is decided in one transaction, the decision is in the
 * admin log with who and why, and each reporter is told that we looked: never what was done.
 */
final readonly class DecideReports
{
    public function __construct(private ReportableKinds $kinds, private SuspendUser $suspendUser) {}

    /**
     * @param  Report  $report  Any open report of the item.
     * @return int How many reports were decided.
     */
    public function handle(Report $report, User $moderator, ReportDecision $decision, ?string $reason = null, bool $suspendOwner = false): int
    {
        $reason = trim((string) $reason);

        if ($decision === ReportDecision::Act && $reason === '') {
            throw new ReasonRequired;
        }

        $kind = $this->kinds->of($report->reportable_type);
        $item = $kind->find($report->reportable_id);

        $decided = DB::transaction(function () use ($report, $moderator, $decision, $reason, $suspendOwner, $kind, $item): array {
            $open = Report::query()
                ->where('reportable_type', $report->reportable_type)
                ->where('reportable_id', $report->reportable_id)
                ->where('status', ReportStatus::Open)
                ->with('user')
                ->lockForUpdate()
                ->get();

            if ($open->isEmpty()) {
                // Someone else decided them meanwhile.
                throw new ActionNotAllowed([]);
            }

            if ($item instanceof Model) {
                $this->apply($decision, $kind, $item, $moderator, $reason, $suspendOwner);
            }

            Report::query()->whereKey($open->modelKeys())->toBase()->update([
                'status' => $decision->status()->value,
                'resolved_by' => $moderator->id,
                'resolved_at' => $now = Date::now(),
                'updated_at' => $now,
            ]);

            AdminLog::record(
                $decision === ReportDecision::Act ? 'reports_resolved' : 'reports_dismissed',
                $item ?? $report,
                $moderator,
                $reason === '' ? null : $reason,
                after: ['reports' => $open->count()],
            );

            return $open->all();
        });

        foreach ($decided as $one) {
            $one->user?->notify(new ReportReviewed($one->id));
        }

        return count($decided);
    }

    private function apply(ReportDecision $decision, ReportableKind $kind, Model $item, User $moderator, string $reason, bool $suspendOwner): void
    {
        if ($decision === ReportDecision::Dismiss) {
            $kind->restore($item, $moderator);

            return;
        }

        if ($kind->canBeActedOn($item)) {
            $kind->actOn($item, $moderator, $reason);
        }

        $owner = $kind->owner($item);

        if ($suspendOwner && $owner instanceof User && $owner->isActive() && ! $owner->isAdmin()) {
            $this->suspendUser->handle($owner, $moderator, $reason);
        }
    }
}
