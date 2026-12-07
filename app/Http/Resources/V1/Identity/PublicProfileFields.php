<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Identity;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;

/**
 * What residents see of the account behind published content: a name, a picture, since when, and
 * whether its number is confirmed, and its id, which blocking and reporting the account need
 * (DECISIONS 157). Never its email or number. A brokered property shows the platform instead.
 */
final class PublicProfileFields
{
    /**
     * @return array{id: string, name: string, avatar_url: string|null, member_since: string|null, has_confirmed_phone: bool}
     */
    public static function of(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => self::avatarUrl($user),
            'member_since' => $user->created_at?->toDateString(),
            'has_confirmed_phone' => $user->phone_verified_at !== null,
        ];
    }

    /**
     * The platform as the other side: of a property it brokers, and of the viewings it runs.
     * Nothing of the owner (invariant 2).
     *
     * @return array{is_platform: true, name: string, avatar_url: null, member_since: null, has_confirmed_phone: true}
     */
    public static function platform(): array
    {
        return [
            'is_platform' => true,
            'name' => (string) __('real_estate.platform_name'),
            'avatar_url' => null,
            'member_since' => null,
            'has_confirmed_phone' => true,
        ];
    }

    /** The uploaded picture's small size, else the Google or Apple picture. */
    public static function avatarUrl(User $user): ?string
    {
        $avatar = $user->getFirstMedia(User::AVATAR);

        return ($avatar instanceof Media ? $avatar->conversionUrl(MediaConversions::THUMB) : null) ?? $user->avatar_url;
    }
}
