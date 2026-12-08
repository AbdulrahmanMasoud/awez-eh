<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Models\User;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The account a proven number signs in to (step 4.5): the one whose confirmed number it is, or a
 * new one with the number already confirmed. Whatever else is linked to it (Google, Apple) stays.
 */
final readonly class FindOrCreatePhoneAccount
{
    /**
     * @return array{0: User, 1: bool} The account, and whether it was made now.
     */
    public function handle(PhoneNumber $phone, CarbonImmutable $now): array
    {
        $existing = User::query()->where('phone', $phone->e164())->first();

        if ($existing instanceof User) {
            return [$existing, false];
        }

        try {
            // A savepoint: two sign-ins of one number at once make one account, not an error.
            $user = DB::transaction(function () use ($phone, $now): User {
                $user = new User;
                $user->forceFill(['name' => __('identity.default_name'), 'phone' => $phone, 'phone_verified_at' => $now])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            return [User::query()->where('phone', $phone->e164())->sole(), false];
        }

        return [$user, true];
    }
}
