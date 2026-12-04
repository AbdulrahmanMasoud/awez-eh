<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentEdit;
use App\Domains\Moderation\Support\ContentEditPolicy;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Moderation\Support\ContentStatusMachine;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * An owner's edit of moderated content, the same for every kind: under a row lock, refused once
 * the content is closed (sold, rented, archived), and followed by what the edit does to its
 * status. The owning domain's Action makes the changes themselves, on the locked row, in the
 * closure, and says what changed; its ContentEditPolicy says whether that needs review.
 */
final readonly class EditContent
{
    public function __construct(private ContentStatusMachine $machine) {}

    /**
     * @template TContent of Model&ModeratedContent
     *
     * @param  TContent  $content
     * @param  Closure(TContent): ContentEdit  $change  Fills the locked row (without saving it) and writes its lists and files.
     */
    public function handle(Model&ModeratedContent $content, User $owner, ContentEditPolicy $policy, Closure $change): void
    {
        DB::transaction(function () use ($content, $owner, $policy, $change): void {
            $locked = $content->newQuery()->whereKey($content->getKey())->lockForUpdate()->sole();
            $from = $locked->contentState()->status;

            if (! $this->machine->isEditable($from)) {
                throw new NotEditable;
            }

            $edit = $change($locked);

            if ($edit->isEmpty()) {
                return;
            }

            $needsReview = $policy->needsReview($edit);
            $to = $this->machine->statusAfterEdit($from, $needsReview) ?? throw new LogicException('Editable content has a status after an edit.');

            $locked->forceFill([
                'status' => $to,
                'changed_since_review' => $locked->contentState()->changedSinceReview || $this->machine->marksChangeAfterEdit($from, $needsReview),
            ])->save();

            if ($to !== $from) {
                ContentLog::record(ContentLog::EDIT, $locked, $owner, false, $from, $to);
            }
        });

        $content->refresh();
    }
}
