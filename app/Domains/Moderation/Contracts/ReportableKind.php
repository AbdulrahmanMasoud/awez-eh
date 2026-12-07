<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Contracts;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One kind of thing a resident can report: a property, a craftsman, a place, a used item, a
 * request, a reply, an account. Each domain describes its own (`ReportableKinds` lists them), so
 * Moderation never writes another domain's table: hiding, restoring and acting go through the
 * kind, which calls its domain's own Actions.
 */
interface ReportableKind
{
    /** Its short name in the morph map, which is also what the API takes as `type`. */
    public function type(): string;

    /** The item with this id, whatever its state, or null. */
    public function find(string $id): ?Model;

    /** Whether this account can see the item now, so it can report it. Never its own. */
    public function mayBeReportedBy(Model $item, User $reporter): bool;

    /** The account behind it: who a moderator may suspend. */
    public function owner(Model $item): ?User;

    /** A line that names it in the queue and in "my reports". */
    public function title(Model $item): string;

    /**
     * Whether nobody reviewed it before it showed (a request, a reply), so that enough reports
     * hide it at once. Reviewed content waits for a moderator instead.
     */
    public function hidesAfterReports(): bool;

    public function isHidden(Model $item): bool;

    /** Hidden by its reports, until a moderator looks. Idempotent. */
    public function hide(Model $item): void;

    /** A moderator found nothing wrong: shown again. Idempotent. */
    public function restore(Model $item, User $moderator): void;

    /** Whether there is still something to act on: a published listing, an open request, an active account. */
    public function canBeActedOn(Model $item): bool;

    /** The moderator's move against it, through its own domain's Action: take down, close, hide, suspend. */
    public function actOn(Model $item, User $moderator, string $reason): void;
}
