<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Enums;

/**
 * What an urgent request needs done now.
 */
enum UrgentStep: string
{
    /** Craftsmen of the latest round may still answer. */
    case Wait = 'wait';
    /** An offer is in: the resident chooses, and nobody else is asked. */
    case Hold = 'hold';
    /** Ask the next nearest craftsmen. */
    case AskNext = 'ask_next';
    /** Nobody offered and no round is left, or the resident chose nobody in time. */
    case GiveUp = 'give_up';
}
