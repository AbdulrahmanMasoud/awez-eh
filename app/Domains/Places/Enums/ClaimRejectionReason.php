<?php

declare(strict_types=1);

namespace App\Domains\Places\Enums;

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Enums\Concerns\ListsReasons;

/**
 * The reasons moderators give most for refusing a claim, in the form beside free text. The
 * resident reads the reason in their own language.
 */
enum ClaimRejectionReason: string implements ListedReason
{
    use ListsReasons;

    case UnclearProof = 'unclear_proof';
    case ProofOfAnotherPlace = 'proof_of_another_place';
    case NotTheOwner = 'not_the_owner';
    case Other = 'other';

    /** What the other claimants read when a place is given to one of them. */
    public static function claimedByAnother(string $locale): string
    {
        return (string) __('places.claim_rejection_reasons.claimed_by_another', [], $locale);
    }

    public function label(?string $locale = null): string
    {
        return (string) __("places.claim_rejection_reasons.{$this->value}", [], $locale);
    }
}
