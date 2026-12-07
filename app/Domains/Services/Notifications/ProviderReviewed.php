<?php

declare(strict_types=1);

namespace App\Domains\Services\Notifications;

use App\Domains\Moderation\Notifications\ContentReviewed;
use App\Domains\Services\Models\Provider;

/**
 * Tells a craftsman a moderator approved, rejected or took down their profile, with the reason
 * (`provider_approve`, `provider_reject`, `provider_take_down`).
 */
final class ProviderReviewed extends ContentReviewed
{
    #[\Override]
    public function route(): string
    {
        return "/providers/{$this->contentId}";
    }

    protected function kind(): string
    {
        return 'provider';
    }

    protected function translations(): string
    {
        return 'services.notifications';
    }

    protected function contentTitle(): string
    {
        $name = Provider::query()->whereKey($this->contentId)->value('display_name');

        return is_string($name) ? $name : '';
    }
}
