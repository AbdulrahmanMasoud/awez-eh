<?php

declare(strict_types=1);

namespace App\Filament\Review\Concerns;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Support\ReasonList;
use App\Filament\Review\ReviewableKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * What every kind in المراجعة does the same way: who may review it (`Approve` and `Reject` on its
 * subject), what waits (pending review, oldest first), the owner and their language, and the
 * flags worth a glance. A kind names its model, its permission subject and its Actions.
 *
 * @phpstan-require-implements ReviewableKind
 */
trait ReviewsModeratedContent
{
    /**
     * @return class-string<Model&ModeratedContent>
     */
    abstract protected function model(): string;

    /** The subject of its permissions: `Property`, `Provider`, ... */
    abstract protected function subject(): string;

    /**
     * What a row of the queue reads beside the record.
     *
     * @return list<string>
     */
    protected function relations(): array
    {
        return ['media', 'user'];
    }

    public function canReview(User $admin): bool
    {
        return $admin->mayAdminister(AdminPermissions::for('Approve', $this->subject()))
            && $admin->mayAdminister(AdminPermissions::for('Reject', $this->subject()));
    }

    /**
     * @return Builder<Model>
     */
    public function pending(): Builder
    {
        /** @var Builder<Model> */
        return $this->model()::query()
            ->where('status', ContentStatus::PendingReview)
            ->with($this->relations())
            ->withCount(['reports'])
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function owner(Model $record): ?string
    {
        return $record instanceof ModeratedContent ? $record->contentOwner()?->name : null;
    }

    public function ownerLocale(Model $record): string
    {
        $owner = $record instanceof ModeratedContent ? $record->contentOwner() : null;

        return $owner?->preferredLocale() ?? Config::string('app.locale');
    }

    public function price(Model $record): ?string
    {
        return null;
    }

    public function rejectionReasons(): ReasonList
    {
        return ReasonList::common();
    }

    /**
     * @return list<string>
     */
    public function flags(Model $record): array
    {
        return $this->reviewFlags($record);
    }

    /**
     * Reported, and edited after it was published.
     *
     * @return list<string>
     */
    protected function reviewFlags(Model $record): array
    {
        $reports = $record->getAttribute('reports_count');

        return array_values(array_filter([
            is_int($reports) && $reports > 0 ? (string) __('admin.review.flags.reported') : null,
            // Published before: it is back because its owner edited it.
            $record->getAttribute('published_at') !== null ? (string) __('admin.review.flags.edited') : null,
        ]));
    }
}
