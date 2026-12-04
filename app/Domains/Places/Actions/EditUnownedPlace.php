<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * The team corrects a place nobody owns yet, in the panel. Its status stays as it is: the team's
 * edit is logged with who made it, not sent to review again. Once a place has an owner, its text
 * is the owner's: admins no longer edit it (DECISIONS 117), they reject or take down with a reason.
 */
final readonly class EditUnownedPlace
{
    /** The log names what changed, never a number in full (invariant 8) nor a point. */
    private const array NAMED_ONLY = ['phone', 'whatsapp', 'location', 'search_text'];

    public function __construct(private ContentStatusMachine $machine) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Place $place, User $admin, array $attributes): Place
    {
        DB::transaction(function () use ($place, $admin, $attributes): void {
            $locked = Place::query()->whereKey($place->id)->lockForUpdate()->sole();

            if ($locked->hasOwner()) {
                throw new PlaceAlreadyOwned;
            }

            if (! $this->machine->isEditable($locked->status)) {
                throw new NotEditable;
            }

            $locked->fill($attributes);

            if ($locked->isDirty('district_id')) {
                $locked->forceFill(['city_id' => District::query()->whereKey($locked->district_id)->value('city_id')]);
            }

            $before = [];
            $after = [];

            foreach (array_keys($locked->getDirty()) as $name) {
                $named = in_array($name, self::NAMED_ONLY, true);
                $before[$name] = $named ? null : $locked->getRawOriginal($name);
                $after[$name] = $named ? 'changed' : $locked->getAttributes()[$name] ?? null;
            }

            unset($before['search_text'], $after['search_text']);

            if ($after === []) {
                return;
            }

            $locked->save();
            PlaceLog::byAdmin(PlaceLog::EDITED, $locked, $admin, $before, $after);
        });

        return $place->refresh();
    }
}
