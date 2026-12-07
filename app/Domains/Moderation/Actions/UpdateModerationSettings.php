<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Settings\ModerationSettings;

/**
 * An admin changes the reports' limits (إعدادات البلاغات). Only the values that changed are
 * saved and logged, before and after. A new number of reports that hides content applies to
 * reports sent afterwards.
 */
final readonly class UpdateModerationSettings
{
    public function __construct(
        private ModerationSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Property names of ModerationSettings and their new values.
     */
    public function handle(User $admin, array $values): ModerationSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
