<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ReportableKind;
use App\Domains\Reviews\Actions\HideReview;
use App\Domains\Reviews\Models\Review;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/**
 * Reports about a review. A review comes from a real, completed booking, so reports alone never
 * hide it (a craftsman's friends could bury every bad one): a moderator hides it, and may
 * restore it.
 */
final readonly class ReviewReportKind implements ReportableKind
{
    private const int TITLE_LENGTH = 80;

    public function __construct(private HideReview $hideReview) {}

    public function type(): string
    {
        return new Review()->getMorphClass();
    }

    public function find(string $id): ?Model
    {
        return Review::query()->with('reviewable')->find($id);
    }

    public function mayBeReportedBy(Model $item, User $reporter): bool
    {
        $review = $this->review($item);

        return $review->reviewer_id !== $reporter->id && ! $review->is_hidden;
    }

    public function owner(Model $item): ?User
    {
        return $this->review($item)->reviewer;
    }

    public function title(Model $item): string
    {
        $review = $this->review($item);

        return trim($review->rating.'/5 '.Str::limit((string) $review->comment, self::TITLE_LENGTH));
    }

    public function hidesAfterReports(): bool
    {
        return false;
    }

    public function isHidden(Model $item): bool
    {
        // Never hidden by its reports: a moderator's hiding is a decision, not a wait.
        return false;
    }

    public function hide(Model $item): void
    {
        // Reports alone never hide a review.
    }

    public function restore(Model $item, User $moderator): void
    {
        // Never hidden by reports, so "nothing wrong" has nothing to bring back.
    }

    public function canBeActedOn(Model $item): bool
    {
        return ! $this->review($item)->is_hidden;
    }

    public function actOn(Model $item, User $moderator, string $reason): void
    {
        $this->hideReview->handle($this->review($item), $moderator, $reason);
    }

    private function review(Model $item): Review
    {
        return $item instanceof Review ? $item : throw new LogicException('This kind reports reviews.');
    }
}
