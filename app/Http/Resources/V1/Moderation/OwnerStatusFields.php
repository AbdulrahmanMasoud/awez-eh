<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Moderation;

use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentActor;
use App\Domains\Moderation\Support\ContentStatusMachine;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What an owner sees of their moderated content beside what residents see, the same for every
 * kind: its status, why it was rejected, and what they may do next (ContentStatusMachine).
 */
final class OwnerStatusFields
{
    /**
     * @return array{status: string, rejection_reason: string|null, changed_since_review: bool, editable: bool, allowed_actions: list<string>, created_at: string|null}
     */
    public static function of(Model&ModeratedContent $content): array
    {
        $machine = resolve(ContentStatusMachine::class);
        $state = $content->contentState();
        $reason = $content->getAttribute('rejection_reason');
        $created = $content->getAttribute('created_at');

        return [
            'status' => $state->status->value,
            'rejection_reason' => is_string($reason) ? $reason : null,
            'changed_since_review' => $state->changedSinceReview,
            'editable' => $machine->isEditable($state->status),
            'allowed_actions' => array_map(
                fn (ContentAction $action): string => $action->value,
                $machine->allowedActions($state, ContentActor::Owner),
            ),
            'created_at' => $created instanceof CarbonInterface ? $created->toIso8601ZuluString() : null,
        ];
    }
}
