<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;

final readonly class UpdateUrgentSettings
{
    public function __construct(
        private UrgentSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Property names of UrgentSettings and their new values.
     */
    public function handle(User $admin, array $values): UrgentSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
