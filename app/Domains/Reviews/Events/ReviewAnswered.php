<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The craftsman answered a review. Notifications listen (step 3.4).
 */
final readonly class ReviewAnswered implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $reviewId) {}
}
