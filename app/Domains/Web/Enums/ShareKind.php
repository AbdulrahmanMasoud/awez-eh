<?php

declare(strict_types=1);

namespace App\Domains\Web\Enums;

/**
 * What has a public share page (step 4.0). The value is the page's one-letter prefix: `/p/{id}`
 * for a property, `/c/{id}` a craftsman, `/s/{id}` a place (a shop), `/u/{id}` a used item.
 * Short, because the link is pasted into WhatsApp and Facebook groups.
 */
enum ShareKind: string
{
    case Property = 'p';
    case Provider = 'c';
    case Place = 's';
    case UsedItem = 'u';

    /**
     * Its name in the API's and the app's addresses: `/properties/{id}`.
     */
    public function resource(): string
    {
        return match ($this) {
            self::Property => 'properties',
            self::Provider => 'providers',
            self::Place => 'places',
            self::UsedItem => 'used-items',
        };
    }

    /**
     * @return list<string>
     */
    public static function prefixes(): array
    {
        return array_column(self::cases(), 'value');
    }
}
