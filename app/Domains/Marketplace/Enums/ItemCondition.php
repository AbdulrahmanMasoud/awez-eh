<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Enums;

enum ItemCondition: string
{
    case New = 'new';
    case LikeNew = 'like_new';
    case Good = 'good';
    case Fair = 'fair';

    public function label(?string $locale = null): string
    {
        return (string) __("marketplace.conditions.{$this->value}", [], $locale);
    }

    /** The Lucide icon the app draws for it. */
    public function icon(): string
    {
        return match ($this) {
            self::New => 'sparkles',
            self::LikeNew => 'badge-check',
            self::Good => 'thumbs-up',
            self::Fair => 'wrench',
        };
    }
}
