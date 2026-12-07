<?php

declare(strict_types=1);

namespace App\Domains\Requests\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ReportableKind;
use App\Domains\Requests\Actions\HideReply;
use App\Domains\Requests\Actions\RestoreReply;
use App\Domains\Requests\Models\RequestReply;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use LogicException;

/**
 * Reports about a reply. Only the request's owner reads a reply, so only they report it; enough
 * reports cannot come from one reader, so a reply is in practice hidden by a moderator, who
 * may also restore it.
 */
final readonly class ReplyReportKind implements ReportableKind
{
    private const int TITLE_LENGTH = 80;

    public function __construct(private HideReply $hideReply, private RestoreReply $restoreReply) {}

    public function type(): string
    {
        return new RequestReply()->getMorphClass();
    }

    public function find(string $id): ?Model
    {
        return RequestReply::query()->with('request')->find($id);
    }

    public function mayBeReportedBy(Model $item, User $reporter): bool
    {
        $reply = $this->reply($item);

        return $reply->user_id !== $reporter->id && Gate::forUser($reporter)->allows('view', $reply);
    }

    public function owner(Model $item): ?User
    {
        return $this->reply($item)->user;
    }

    public function title(Model $item): string
    {
        return Str::limit($this->reply($item)->body, self::TITLE_LENGTH);
    }

    public function hidesAfterReports(): bool
    {
        return true;
    }

    public function isHidden(Model $item): bool
    {
        return $this->reply($item)->isHidden();
    }

    public function hide(Model $item): void
    {
        $this->hideReply->handle($this->reply($item));
    }

    public function restore(Model $item, User $moderator): void
    {
        $this->restoreReply->handle($this->reply($item), $moderator);
    }

    public function canBeActedOn(Model $item): bool
    {
        return true;
    }

    public function actOn(Model $item, User $moderator, string $reason): void
    {
        $this->hideReply->handle($this->reply($item), $moderator, $reason);
    }

    private function reply(Model $item): RequestReply
    {
        return $item instanceof RequestReply ? $item : throw new LogicException('This kind reports replies.');
    }
}
