<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domains\Identity\Settings\SignInSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;

/**
 * The launch switches (step 4.5) as a test wants them: the settings decide the confirmation
 * method instead of the development `log` driver phpunit.xml sets.
 */
final class SignInSwitches
{
    /** The code the owner set, in the tests. Never a real one. */
    public const string STATIC_CODE = '482913';

    /** On the allow-list of the tests. */
    public const string TEAM_NUMBER = '+201011111111';

    /**
     * A fake replaces the one before it, so other switches come along in `$methods`.
     *
     * @param  list<string>  $numbers  E.164.
     * @param  array<string, bool>  $methods  google, apple or phone.
     */
    public static function staticCode(array $numbers = [self::TEAM_NUMBER], bool $anyNumber = false, ?CarbonImmutable $until = null, string $code = self::STATIC_CODE, array $methods = []): SignInSettings
    {
        config(['awez.phone_verification.driver' => 'settings']);

        return SignInSettings::fake([
            ...$methods,
            'confirmation' => 'static_code',
            'static_code_hash' => Hash::make($code),
            'static_code_length' => strlen($code),
            'static_code_numbers' => $numbers,
            'static_code_any_number' => $anyNumber,
            'static_code_until' => ($until ?? CarbonImmutable::now()->addDays(7))->toIso8601ZuluString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function methods(array $values): SignInSettings
    {
        return SignInSettings::fake($values);
    }
}
