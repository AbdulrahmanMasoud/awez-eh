<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\AccessLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Clears the static code once its end date passed (step 4.5), so it cannot be used again even if
 * someone moves the date back: the owner must set a new code. Running it again changes nothing.
 * The driver already refuses after the end date; this makes the switch visibly off.
 */
final readonly class EndStaticCode
{
    public function __construct(private SignInSettings $settings) {}

    /** Whether it ended the code now. */
    public function handle(): bool
    {
        $until = $this->settings->staticCodeUntil();

        if ($this->settings->static_code_hash === null || ! $until instanceof CarbonImmutable || $until->greaterThan(Date::now())) {
            return false;
        }

        DB::transaction(function () use ($until): void {
            $this->settings->fill(['static_code_hash' => null, 'static_code_length' => null, 'static_code_until' => null])->save();
            AccessLog::staticCodeEnded($until->toIso8601ZuluString());
        });

        return true;
    }
}
