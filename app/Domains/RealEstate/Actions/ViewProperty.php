<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\CountContentView;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Support\PropertyRelations;

/**
 * Someone opens a property: a view is counted by the rule every kind shares (CountContentView),
 * then the property is read again with what the API shows.
 */
final readonly class ViewProperty
{
    public function __construct(private CountContentView $countContentView) {}

    public function handle(Property $property, ?User $viewer, string $ip): Property
    {
        $this->countContentView->handle($property, $viewer, $ip);

        return $property->refresh()->load(PropertyRelations::SHOWN);
    }
}
