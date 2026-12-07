<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Models\Report;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * What a resident reported and where each report stands, the latest first. A report says whether
 * a moderator looked and whether they agreed, never what was done to someone else.
 */
final readonly class ListOwnReports
{
    public const int PAGE_SIZE = 20;

    /**
     * @return CursorPaginator<int, Report>
     */
    public function handle(User $reporter): CursorPaginator
    {
        return $reporter->reports()->orderByDesc('id')->cursorPaginate(self::PAGE_SIZE);
    }
}
