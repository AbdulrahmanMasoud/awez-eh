<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ModeratedContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * Someone opens published content that counts its views (a property, a used item): it counts at
 * most once a day (UTC) per account, or per IP address for guests, and never when its owner looks
 * at it (DECISIONS 113). The IP is hashed before it names a cache key. The caller reads the row
 * again afterwards.
 */
final readonly class CountContentView
{
    private const int DAY_IN_SECONDS = 86_400;

    /**
     * @param  Model&ModeratedContent  $content  A model with a `views_count` column.
     */
    public function handle(Model&ModeratedContent $content, ?User $viewer, string $ip): void
    {
        if ($content->isOwnedBy($viewer) || ! $content->contentState()->status->isPublic()) {
            return;
        }

        $id = $content->getKey();
        $who = $viewer instanceof User ? "user:{$viewer->id}" : 'ip:'.hash('sha256', $ip);
        $key = $content->getMorphClass().'-view:'.(is_string($id) ? $id : '').":{$who}:".Date::now()->toDateString();

        // add() writes only if the key is missing, atomically: one count per key and day.
        if (Cache::add($key, true, self::DAY_IN_SECONDS)) {
            // Not an edit: the row's updated_at stays as it is.
            $content->newQuery()->whereKey($id)->toBase()->increment('views_count');
        }
    }
}
