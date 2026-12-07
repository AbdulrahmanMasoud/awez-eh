<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Support;

use App\Domains\Bookings\Enums\UrgentStep;
use Carbon\CarbonImmutable;

/**
 * The timing of an urgent request, by the server's clock: how long a craftsman has to answer,
 * when the next round is asked and when the request gives up. Pure: it reads no clock and no
 * table, so every rule is tested at its edges.
 */
final readonly class UrgentRounds
{
    public function __construct(
        private int $windowSeconds,
        private int $maxRounds,
        private int $expireMinutes,
    ) {}

    /** The first moment an answer is too late. */
    public function windowEndsAt(CarbonImmutable $notifiedAt): CarbonImmutable
    {
        return $notifiedAt->addSeconds($this->windowSeconds);
    }

    /** An answer counts while the window is open: at its last moment it is already closed. */
    public function mayAnswer(CarbonImmutable $notifiedAt, CarbonImmutable $now): bool
    {
        return $now->lessThan($this->windowEndsAt($notifiedAt));
    }

    /** A request the resident chose nobody for closes this long after it was made. */
    public function expired(CarbonImmutable $requestedAt, CarbonImmutable $now): bool
    {
        return $now->greaterThanOrEqualTo($requestedAt->addMinutes($this->expireMinutes));
    }

    /**
     * What to do with a request nobody was chosen for yet.
     *
     * @param  int  $round  The latest round asked; 0 before the first.
     * @param  CarbonImmutable  $askedAt  When that round was asked; before the first, when the request was made.
     * @param  int  $unanswered  Craftsmen of that round who have not answered.
     */
    public function step(int $round, CarbonImmutable $askedAt, int $unanswered, bool $hasOffer, CarbonImmutable $requestedAt, CarbonImmutable $now): UrgentStep
    {
        if ($this->expired($requestedAt, $now)) {
            return UrgentStep::GiveUp;
        }

        if ($hasOffer) {
            return UrgentStep::Hold;
        }

        // Everyone asked said no: the next are asked without waiting for the window.
        if ($unanswered > 0 && $this->mayAnswer($askedAt, $now)) {
            return UrgentStep::Wait;
        }

        return $round >= $this->maxRounds ? UrgentStep::GiveUp : UrgentStep::AskNext;
    }
}
