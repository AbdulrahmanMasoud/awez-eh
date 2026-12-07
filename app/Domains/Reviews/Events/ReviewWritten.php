<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A resident reviewed a completed visit. Notifications listen (step 3.4).
 */
final readonly class ReviewWritten implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $reviewId) {}
}
