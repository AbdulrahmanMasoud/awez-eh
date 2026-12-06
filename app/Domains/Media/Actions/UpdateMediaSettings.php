<?php

declare(strict_types=1);

namespace App\Domains\Media\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Settings\MediaSettings;

/**
 * A super admin changes the media limits (إعدادات الصور). The values that changed are written in
 * the activity log, before and after; saving the same values writes nothing.
 */
final readonly class UpdateMediaSettings
{
    public function __construct(
        private MediaSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, int>  $values  Property names of MediaSettings and their new values.
     */
    public function handle(User $admin, array $values): MediaSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
