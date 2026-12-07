<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Contracts\ReportableKind;
use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Reports about content a moderator approved before it showed (a property, a craftsman, a place,
 * a used item): only what is published can be reported, it is never hidden by its reports, and
 * the moderator's move is its domain's own take-down.
 *
 * @template TModel of Model&ModeratedContent
 */
final readonly class ModeratedReportKind implements ReportableKind
{
    /**
     * @param  class-string<TModel>  $model
     * @param  Closure(TModel): string  $title
     * @param  Closure(TModel, User, string): mixed  $takeDown  The domain's take-down Action.
     */
    public function __construct(private string $model, private Closure $title, private Closure $takeDown) {}

    public function type(): string
    {
        return new $this->model()->getMorphClass();
    }

    public function find(string $id): ?Model
    {
        return $this->model::query()->find($id);
    }

    public function mayBeReportedBy(Model $item, User $reporter): bool
    {
        $content = $this->content($item);

        return $content->contentState()->status->isPublic() && ! $content->isOwnedBy($reporter);
    }

    public function owner(Model $item): ?User
    {
        return $this->content($item)->contentOwner();
    }

    public function title(Model $item): string
    {
        return ($this->title)($this->content($item));
    }

    public function hidesAfterReports(): bool
    {
        return false;
    }

    public function isHidden(Model $item): bool
    {
        return false;
    }

    public function hide(Model $item): void
    {
        // Reviewed content waits for a moderator: reports alone never hide it.
    }

    public function restore(Model $item, User $moderator): void
    {
        // Never hidden by reports, so there is nothing to bring back.
    }

    public function canBeActedOn(Model $item): bool
    {
        return $this->content($item)->contentState()->status->isPublic();
    }

    public function actOn(Model $item, User $moderator, string $reason): void
    {
        ($this->takeDown)($this->content($item), $moderator, $reason);
    }

    /**
     * @return TModel
     */
    private function content(Model $item): Model
    {
        return $item instanceof $this->model ? $item : throw new LogicException("This kind reports {$this->model}.");
    }
}
