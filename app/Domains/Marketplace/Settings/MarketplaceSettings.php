<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * What an admin tunes for used items (إعدادات المستعمل): the limits on a resident's items, and
 * the short list of what may not be sold here, which residents read in the app and moderators
 * give as a reject reason. Defaults are in database/settings.
 */
final class MarketplaceSettings extends Settings
{
    /** Items one account may hold that are not sold or archived (drafts and rejected ones count). */
    public int $active_items_per_account;

    /** Items one account may create in 24 hours. */
    public int $new_items_per_day;

    /**
     * What may not be sold, in both languages (`name_ar`, `name_en`), in the admin's order. The
     * type is for static analysis only: the settings package reads a plain `var` tag to pick a
     * cast, and has none for a list of arrays.
     *
     * @phpstan-var array<int, array<string, string>>
     */
    public array $prohibited_items;

    public static function group(): string
    {
        return 'marketplace';
    }

    /**
     * @return array{active_items_per_account: int, new_items_per_day: int, prohibited_items: array<int, array<string, string>>}
     */
    public function values(): array
    {
        return [
            'active_items_per_account' => $this->active_items_per_account,
            'new_items_per_day' => $this->new_items_per_day,
            'prohibited_items' => $this->prohibited_items,
        ];
    }

    /** The list as one phrase in a language: "أسلحة، أدوية، حيوانات". */
    public function prohibitedNames(string $locale): string
    {
        $arabic = $locale === 'ar';

        return implode($arabic ? '، ' : ', ', array_map(
            fn (array $item): string => $item[$arabic ? 'name_ar' : 'name_en'] ?? '',
            $this->prohibited_items,
        ));
    }
}
