<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentActor;
use App\Domains\Moderation\Events\ContentStatusChanged;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Moderation\Support\ContentStatusMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Moves moderated content as ContentStatusMachine allows: under a row lock, with the columns of a
 * review, the activity entry and the event after commit. The same for every kind, so it is written
 * once; it is called only by the owning domain's own Actions, for their own model
 * (ChangePropertyStatus, ChangeProviderStatus, ...), which name the event of each action. Who may
 * act at all is the caller's policy check.
 */
final readonly class ChangeContentStatus
{
    public function __construct(private ContentStatusMachine $machine) {}

    /**
     * @param  array<string, class-string<ContentStatusChanged>>  $events  The domain's event per action (ContentAction's value).
     */
    public function handle(Model&ModeratedContent $content, ContentAction $action, User $by, ?string $reason, array $events): void
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        if ($this->machine->requiresReason($action) && $reason === null) {
            throw new ReasonRequired;
        }

        $event = $events[$action->value] ?? throw new LogicException("No event is named for {$action->value}.");

        DB::transaction(function () use ($content, $action, $by, $reason, $event): void {
            $locked = $content->newQuery()->whereKey($content->getKey())->lockForUpdate()->sole();

            $actor = $this->machine->actorOf($action);
            $state = $locked->contentState();
            $to = $this->machine->next($state, $action, $actor)
                ?? throw new ActionNotAllowed($this->machine->allowedActions($state, $actor));
            $from = $state->status;

            $locked->forceFill([...$this->columns($action, $by, $reason, $locked), 'status' => $to])->save();

            ContentLog::record($action->value, $locked, $by, $actor === ContentActor::Moderator, $from, $to, $reason);

            $id = $locked->getKey();

            event(new $event(is_string($id) ? $id : throw new LogicException('Moderated content has a UUID key.'), $action, $from, $to, $reason));
        });

        $content->refresh();
    }

    /**
     * What else changes with the status: a review clears the "changed" flag and records who and
     * when; a first approval stamps the publication date, which later approvals keep.
     *
     * @return array<string, mixed>
     */
    private function columns(ContentAction $action, User $by, ?string $reason, Model $content): array
    {
        $now = Date::now();

        return match ($action) {
            ContentAction::Approve => [
                'reviewed_by' => $by->id,
                'reviewed_at' => $now,
                'published_at' => $content->getAttribute('published_at') ?? $now,
                'rejection_reason' => null,
                'changed_since_review' => false,
            ],
            ContentAction::Reject, ContentAction::TakeDown => [
                'reviewed_by' => $by->id,
                'reviewed_at' => $now,
                'rejection_reason' => $reason,
                'changed_since_review' => false,
            ],
            // Back in the queue: the changes are what the moderator now reviews.
            ContentAction::Submit, ContentAction::Resume => ['changed_since_review' => false],
            ContentAction::Pause, ContentAction::MarkSold, ContentAction::MarkRented, ContentAction::Archive => [],
        };
    }
}
