<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * The team enters a place in the panel: it has no owner until someone claims it, and it waits
 * for review like any new place (invariant 9), so data entry never publishes by itself.
 */
final readonly class AddPlace
{
    /**
     * @param  array<string, mixed>  $attributes  The place's own columns, as the panel's form gives them.
     */
    public function handle(User $admin, array $attributes): Place
    {
        return DB::transaction(function () use ($admin, $attributes): Place {
            $place = new Place($attributes);
            $place->forceFill([
                'user_id' => null,
                'city_id' => District::query()->whereKey($place->district_id)->value('city_id'),
                'status' => ContentStatus::PendingReview,
            ])->save();

            PlaceLog::byAdmin(PlaceLog::ADDED, $place, $admin, after: ['status' => ContentStatus::PendingReview->value]);

            return $place->refresh();
        });
    }
}
