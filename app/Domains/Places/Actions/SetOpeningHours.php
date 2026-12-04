<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Data\OpeningShift;
use App\Domains\Places\Exceptions\OpeningHoursOverlap;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\OpeningWeek;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * Makes a place's week exactly the given shifts (Cairo wall-clock times, DECISIONS 40). Two
 * shifts may not share a moment, Saturday night into Sunday included. Hours are not reviewed:
 * a published place stays public. A closed place's hours are not changed.
 */
final readonly class SetOpeningHours
{
    public function __construct(private ContentStatusMachine $machine) {}

    /**
     * @param  list<OpeningShift>  $shifts
     */
    public function handle(Place $place, User $by, array $shifts): Place
    {
        $week = array_map(fn (OpeningShift $shift): array => [
            'weekday' => $shift->weekday,
            'opens_at' => $shift->opensAt,
            'closes_at' => $shift->closesAt,
        ], $shifts);

        if (OpeningWeek::hasOverlap($week)) {
            throw new OpeningHoursOverlap;
        }

        DB::transaction(function () use ($place, $by, $week): void {
            $locked = Place::query()->whereKey($place->id)->lockForUpdate()->sole();

            if (! $this->machine->isEditable($locked->status)) {
                throw new NotEditable;
            }

            $locked->openingHours()->delete();

            foreach ($week as $shift) {
                $locked->openingHours()->create($shift);
            }

            PlaceLog::byAdmin(PlaceLog::HOURS_SET, $locked, $by, after: ['shifts' => count($week)]);
        });

        return $place->unsetRelation('openingHours');
    }
}
