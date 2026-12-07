<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Support;

use App\Domains\Moderation\Enums\ReportStatus;
use App\Domains\Moderation\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What waits for a moderator: the reported items, each once however many residents reported it.
 * Reads only.
 */
final class ReportQueue
{
    /**
     * One row per reported item: how many open reports it has and when the last one came. Any of
     * the group's ids names the row, and is a real open report of the item.
     *
     * @return Builder<Report>
     */
    public static function items(): Builder
    {
        $items = Report::query()
            ->where('status', ReportStatus::Open)
            ->select(['reportable_type', 'reportable_id'])
            ->selectRaw('min(id::text) as id')
            ->selectRaw('count(*) as reports_count')
            ->selectRaw('max(created_at) as last_reported_at')
            ->groupBy('reportable_type', 'reportable_id');

        return Report::query()->fromSub($items, 'reports');
    }

    /** How many items have an open report. */
    public static function count(): int
    {
        return self::items()->toBase()->count();
    }

    /**
     * The open reports of the item a report is about, the oldest first, with who wrote each.
     *
     * @return Collection<int, Report>
     */
    public static function reportsOf(Report $report): Collection
    {
        return Report::query()
            ->where('reportable_type', $report->reportable_type)
            ->where('reportable_id', $report->reportable_id)
            ->where('status', ReportStatus::Open)
            ->with('user')
            ->orderBy('id')
            ->get();
    }
}
