<?php

declare(strict_types=1);

namespace App\Domains\Services\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A craftsman stopped taking urgent jobs: by hand, because the hours passed, or because the
 * profile is no longer published.
 */
final readonly class ProviderBecameUnavailable implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $providerId) {}
}
