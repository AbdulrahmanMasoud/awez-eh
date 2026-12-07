<?php

declare(strict_types=1);

namespace App\Domains\Web\Enums;

/**
 * The public index pages, one per section and one per section and district. The value is the
 * page's address: Latin, so a pasted link stays readable (an Arabic address is copied as a long
 * run of percent signs).
 */
enum IndexSection: string
{
    case PropertiesForRent = 'properties-for-rent';
    case PropertiesForSale = 'properties-for-sale';
    case Craftsmen = 'craftsmen';
    case Places = 'places';
    case UsedItems = 'used-items';

    public function kind(): ShareKind
    {
        return match ($this) {
            self::PropertiesForRent, self::PropertiesForSale => ShareKind::Property,
            self::Craftsmen => ShareKind::Provider,
            self::Places => ShareKind::Place,
            self::UsedItems => ShareKind::UsedItem,
        };
    }

    /** "عقارات للإيجار", in the page's language. */
    public function label(): string
    {
        return (string) __("web.sections.{$this->value}");
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_column(self::cases(), 'value');
    }
}
