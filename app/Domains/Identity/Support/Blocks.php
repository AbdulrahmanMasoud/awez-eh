<?php

declare(strict_types=1);

namespace App\Domains\Identity\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The questions the rest of the app asks about blocks, in SQL: whether one of two accounts
 * blocked the other, and which rows an account should not be shown.
 */
final class Blocks
{
    /** Whether either account blocked the other: they do not reach each other, whoever blocked. */
    public static function between(?string $oneId, ?string $otherId): bool
    {
        if ($oneId === null || $otherId === null || $oneId === $otherId) {
            return false;
        }

        return UserBlock::query()
            ->where(fn (Builder $pair) => $pair->where('blocker_id', $oneId)->where('blocked_id', $otherId))
            ->orWhere(fn (Builder $pair) => $pair->where('blocker_id', $otherId)->where('blocked_id', $oneId))
            ->exists();
    }

    /**
     * Leaves out the rows whose account (`$column`) the viewer blocked. Rows with no account
     * (a place nobody owns) stay.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function hideBlockedBy(Builder $query, ?User $viewer, string $column = 'user_id'): Builder
    {
        if (! $viewer instanceof User) {
            return $query;
        }

        return $query->whereNotExists(fn (BuilderContract $blocks) => $blocks
            ->from('user_blocks')
            ->where('user_blocks.blocker_id', $viewer->id)
            ->whereColumn('user_blocks.blocked_id', $query->qualifyColumn($column)));
    }

    /**
     * Leaves out the rows whose account blocked the viewer, or was blocked by them: what the two
     * may no longer do to each other (answer a request, be matched).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function hideEitherWay(Builder $query, User $viewer, string $column = 'user_id'): Builder
    {
        $account = $query->qualifyColumn($column);

        return $query->whereNotExists(fn (BuilderContract $blocks) => $blocks
            ->from('user_blocks')
            ->where(fn (BuilderContract $pair) => $pair
                ->where(fn (BuilderContract $mine) => $mine->where('user_blocks.blocker_id', $viewer->id)->whereColumn('user_blocks.blocked_id', $account))
                ->orWhere(fn (BuilderContract $theirs) => $theirs->where('user_blocks.blocked_id', $viewer->id)->whereColumn('user_blocks.blocker_id', $account))));
    }
}
