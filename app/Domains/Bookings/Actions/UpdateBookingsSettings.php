<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;

/**
 * An admin changes the hours bookings are taken for, how far ahead, the residents' limits or
 * when an unanswered booking is declined (إعدادات الحجوزات). Only the values that changed are
 * saved and logged, before and after.
 */
final readonly class UpdateBookingsSettings
{
    public function __construct(
        private BookingsSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Property names of BookingsSettings and their new values.
     */
    public function handle(User $admin, array $values): BookingsSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
