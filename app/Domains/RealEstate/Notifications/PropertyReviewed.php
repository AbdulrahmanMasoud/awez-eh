<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Notifications;

use App\Domains\Moderation\Notifications\ContentReviewed;
use App\Domains\RealEstate\Models\Property;

/**
 * Tells the owner a moderator approved, rejected or took down their property, with the reason
 * (`property_approve`, `property_reject`, `property_take_down`).
 */
final class PropertyReviewed extends ContentReviewed
{
    #[\Override]
    public function route(): string
    {
        return "/properties/{$this->contentId}";
    }

    protected function kind(): string
    {
        return 'property';
    }

    protected function translations(): string
    {
        return 'real_estate.notifications';
    }

    protected function contentTitle(): string
    {
        $title = Property::query()->whereKey($this->contentId)->value('title');

        return is_string($title) ? $title : '';
    }
}
