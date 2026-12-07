<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models\Concerns;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For content with an owner (`user_id`) that residents list: `notBlockedBy($viewer)` leaves out
 * what the accounts the viewer blocked wrote. A guest sees everything.
 *
 * @phpstan-require-extends Model
 */
trait HidesBlockedAccounts
{
    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function notBlockedBy(Builder $query, ?User $viewer): void
    {
        Blocks::hideBlockedBy($query, $viewer);
    }
}
