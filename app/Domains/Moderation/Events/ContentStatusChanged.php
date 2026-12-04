<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Events;

use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Moderated content moved from one status to another (ChangeContentStatus). Each domain extends
 * it with one final class per action, so listeners subscribe to what they care about. Ids, never
 * models: listeners read fresh rows.
 *
 * @phpstan-consistent-constructor
 */
abstract class ContentStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $contentId,
        public readonly ContentAction $action,
        public readonly ContentStatus $from,
        public readonly ContentStatus $to,
        public readonly ?string $reason = null,
    ) {}
}
