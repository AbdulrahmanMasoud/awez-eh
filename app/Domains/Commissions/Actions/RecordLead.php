<?php

declare(strict_types=1);

namespace App\Domains\Commissions\Actions;

use App\Domains\Commissions\Enums\LeadChannel;
use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use Illuminate\Database\Eloquent\Model;

/**
 * A resident reached a brokered property: the row the platform's commission rests on
 * (invariant 2). The caller runs it inside the transaction that creates the conversation or the
 * booking, so neither exists without its lead. Leads are never changed afterwards.
 */
final readonly class RecordLead
{
    public function handle(Property $property, User $resident, LeadChannel $channel, Model $source): Lead
    {
        $lead = new Lead(['channel' => $channel]);
        $lead->forceFill([
            'property_id' => $property->id,
            'resident_id' => $resident->id,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
        ])->save();

        return $lead;
    }
}
