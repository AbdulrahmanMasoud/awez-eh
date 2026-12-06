<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Enums;

use App\Domains\Marketplace\Settings\MarketplaceSettings;
use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Support\ReasonList;

/**
 * The reasons a moderator gives for refusing a used item, beside the ones every kind shares. The
 * seller reads the reason in their own language; "prohibited" names what may not be sold here,
 * from the list an admin keeps (MarketplaceSettings).
 */
enum UsedItemRejectionReason: string implements ListedReason
{
    case ProhibitedItem = 'prohibited_item';
    case NotSecondHand = 'not_second_hand';
    case ServiceNotItem = 'service_not_item';

    /** The reject form of a used item: the common reasons, then these. */
    public static function list(): ReasonList
    {
        return ReasonList::common()->with(...self::cases());
    }

    public function label(?string $locale = null): string
    {
        $replace = $this === self::ProhibitedItem
            ? ['items' => resolve(MarketplaceSettings::class)->prohibitedNames($locale ?? app()->getLocale())]
            : [];

        return (string) __("marketplace.rejection_reasons.{$this->value}", $replace, $locale);
    }
}
