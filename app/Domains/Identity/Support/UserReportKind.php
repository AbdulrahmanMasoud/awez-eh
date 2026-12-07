<?php

declare(strict_types=1);

namespace App\Domains\Identity\Support;

use App\Domains\Identity\Actions\SuspendUser;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ReportableKind;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Reports about an account itself (its id comes with what it wrote). A moderator's move is to
 * suspend it. An account is never hidden by reports, and admins are not reported.
 */
final readonly class UserReportKind implements ReportableKind
{
    public function __construct(private SuspendUser $suspendUser) {}

    public function type(): string
    {
        return new User()->getMorphClass();
    }

    public function find(string $id): ?Model
    {
        return User::query()->find($id);
    }

    public function mayBeReportedBy(Model $item, User $reporter): bool
    {
        $account = $this->account($item);

        return ! $account->is($reporter) && $account->isActive() && ! $account->isAdmin();
    }

    public function owner(Model $item): ?User
    {
        return $this->account($item);
    }

    public function title(Model $item): string
    {
        return $this->account($item)->name;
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
        // An account is suspended by a moderator, never by its reports.
    }

    public function restore(Model $item, User $moderator): void
    {
        // Never hidden, so there is nothing to bring back.
    }

    public function canBeActedOn(Model $item): bool
    {
        return $this->account($item)->isActive();
    }

    public function actOn(Model $item, User $moderator, string $reason): void
    {
        $this->suspendUser->handle($this->account($item), $moderator, $reason);
    }

    private function account(Model $item): User
    {
        return $item instanceof User ? $item : throw new LogicException('This kind reports accounts.');
    }
}
