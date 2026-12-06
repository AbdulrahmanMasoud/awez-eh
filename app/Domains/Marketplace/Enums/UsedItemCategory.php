<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Enums;

enum UsedItemCategory: string
{
    case Furniture = 'furniture';
    case Appliances = 'appliances';
    case Electronics = 'electronics';
    case Mobiles = 'mobiles';
    case Vehicles = 'vehicles';
    case Clothes = 'clothes';
    case Kids = 'kids';
    case Books = 'books';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return (string) __("marketplace.categories.{$this->value}", [], $locale);
    }

    /** The Lucide icon the app draws for it. */
    public function icon(): string
    {
        return match ($this) {
            self::Furniture => 'sofa',
            self::Appliances => 'washing-machine',
            self::Electronics => 'tv',
            self::Mobiles => 'smartphone',
            self::Vehicles => 'car',
            self::Clothes => 'shirt',
            self::Kids => 'baby',
            self::Books => 'book-open',
            self::Other => 'package',
        };
    }
}
