<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Support;

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Enums\RejectionReason;

/**
 * The reasons a refusal form offers beside free text, and the sentence the owner reads. Every
 * kind starts from the common reasons (RejectionReason); a kind adds its own with `with()` (a
 * used item that is prohibited, not second-hand, or a service). The reason `other` stands for
 * "none of these" and stays last: then only the moderator's words are sent. Pure.
 */
final readonly class ReasonList
{
    public const string OTHER = 'other';

    /**
     * @param  list<ListedReason>  $reasons
     */
    public function __construct(private array $reasons) {}

    /** The reasons every moderated kind shares. */
    public static function common(): self
    {
        return new self(RejectionReason::cases());
    }

    /** The same list with a kind's own reasons after the listed ones, before `other`. */
    public function with(ListedReason ...$reasons): self
    {
        $isOther = fn (ListedReason $reason): bool => $reason->value === self::OTHER;

        return new self([
            ...array_values(array_filter($this->reasons, fn (ListedReason $reason): bool => ! $isOther($reason))),
            ...array_values($reasons),
            ...array_values(array_filter($this->reasons, $isOther)),
        ]);
    }

    /**
     * The form's options, in the reader's language.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $options = [];

        foreach ($this->reasons as $reason) {
            $options[(string) $reason->value] = $reason->label();
        }

        return $options;
    }

    /**
     * What the owner reads: the listed reason in their language, then the moderator's words.
     */
    public function compose(?string $reason, ?string $details, string $locale): string
    {
        $listed = '';

        foreach ($this->reasons as $candidate) {
            if ($candidate->value === $reason && $reason !== self::OTHER) {
                $listed = $candidate->label($locale);
            }
        }

        return implode(' ', array_filter([$listed, trim((string) $details)], fn (string $part): bool => $part !== ''));
    }
}
