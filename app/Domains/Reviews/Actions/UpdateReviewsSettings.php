<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Reviews\Settings\ReviewsSettings;

/**
 * An admin changes how long a review may be written and edited, or what earns a badge
 * (إعدادات التقييمات). Only the values that changed are saved and logged, before and after. The
 * badges follow at the next daily refresh.
 */
final readonly class UpdateReviewsSettings
{
    public function __construct(
        private ReviewsSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Property names of ReviewsSettings and their new values.
     */
    public function handle(User $admin, array $values): ReviewsSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
