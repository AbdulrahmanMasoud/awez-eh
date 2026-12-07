<?php

declare(strict_types=1);

namespace App\Domains\Requests\Enums;

/**
 * The part of the app a resident's request is about, which decides who sees it.
 */
enum RequestArea: string
{
    case RealEstate = 'real_estate';
    case Services = 'services';
    case Places = 'places';
    case Marketplace = 'marketplace';
    case Other = 'other';

    /**
     * Marketplace and other requests are told to nobody: every signed-in resident reads them in
     * the public feed. The other areas are shown only to the accounts they are matched to.
     */
    public function isPublic(): bool
    {
        return in_array($this, self::publicAreas(), true);
    }

    /**
     * @return list<self>
     */
    public static function publicAreas(): array
    {
        return [self::Marketplace, self::Other];
    }

    public function label(): string
    {
        return (string) __("requests.areas.{$this->value}");
    }
}
