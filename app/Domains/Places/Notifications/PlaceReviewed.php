<?php

declare(strict_types=1);

namespace App\Domains\Places\Notifications;

use App\Domains\Moderation\Notifications\ContentReviewed;
use App\Domains\Places\Models\Place;

/**
 * Tells a place's owner a moderator approved, rejected or took down their place, with the reason
 * (`place_approve`, `place_reject`, `place_take_down`).
 */
final class PlaceReviewed extends ContentReviewed
{
    #[\Override]
    public function route(): string
    {
        return "/places/{$this->contentId}";
    }

    protected function kind(): string
    {
        return 'place';
    }

    protected function translations(): string
    {
        return 'places.notifications';
    }

    protected function contentTitle(): string
    {
        $name = Place::query()->whereKey($this->contentId)->value('name');

        return is_string($name) ? $name : '';
    }
}
