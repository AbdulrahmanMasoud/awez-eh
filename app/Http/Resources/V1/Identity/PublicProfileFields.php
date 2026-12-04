<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Identity;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;

/**
 * What residents see of the account behind published content: a name, a picture, since when, and
 * whether its number is confirmed. Never its id, email or number.
 */
final class PublicProfileFields
{
    /**
     * @return array{name: string, avatar_url: string|null, member_since: string|null, has_confirmed_phone: bool}
     */
    public static function of(User $user): array
    {
        return [
            'name' => $user->name,
            'avatar_url' => self::avatarUrl($user),
            'member_since' => $user->created_at?->toDateString(),
            'has_confirmed_phone' => $user->phone_verified_at !== null,
        ];
    }

    /** The uploaded picture's small size, else the Google or Apple picture. */
    public static function avatarUrl(User $user): ?string
    {
        $avatar = $user->getFirstMedia(User::AVATAR);

        return ($avatar instanceof Media ? $avatar->conversionUrl(MediaConversions::THUMB) : null) ?? $user->avatar_url;
    }
}
