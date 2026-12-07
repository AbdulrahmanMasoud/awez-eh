<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Support\UrgentRelations;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The urgent requests a craftsman is in now: the ones waiting for their answer and the ones they
 * offered on that the resident has not decided, the latest first. A request that was taken,
 * cancelled or closed is no longer here.
 */
final readonly class ListUrgentJobs
{
    public const int LIMIT = 20;

    /**
     * @return Collection<int, UrgentDispatch>
     */
    public function handle(Provider $provider): Collection
    {
        return UrgentDispatch::query()
            ->where('provider_id', $provider->id)
            ->where(fn (Builder $open) => $open->whereNull('answer')->orWhere('answer', UrgentAnswer::Offer))
            ->whereHas('booking', fn (Builder $booking) => $booking->seekingCraftsman())
            ->with(UrgentRelations::JOB)
            ->orderByDesc('notified_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
