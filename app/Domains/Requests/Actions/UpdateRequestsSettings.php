<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Requests\Settings\RequestsSettings;

/**
 * An admin changes the requests' limits, how long a request stays open, or the matching radius
 * (إعدادات الطلبات). Only the values that changed are saved and logged, before and after. A new
 * duration applies to requests written afterwards.
 */
final readonly class UpdateRequestsSettings
{
    public function __construct(
        private RequestsSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Property names of RequestsSettings and their new values.
     */
    public function handle(User $admin, array $values): RequestsSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
