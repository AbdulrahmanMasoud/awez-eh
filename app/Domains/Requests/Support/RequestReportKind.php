<?php

declare(strict_types=1);

namespace App\Domains\Requests\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ReportableKind;
use App\Domains\Requests\Actions\CloseRequestAsAdmin;
use App\Domains\Requests\Actions\HideRequest;
use App\Domains\Requests\Actions\RestoreRequest;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use LogicException;

/**
 * Reports about a request. Nobody reviewed it before it showed, so enough reports hide it at
 * once; a moderator then restores it, or closes it with a reason its owner reads.
 */
final readonly class RequestReportKind implements ReportableKind
{
    private const int TITLE_LENGTH = 80;

    public function __construct(private HideRequest $hideRequest, private RestoreRequest $restoreRequest, private CloseRequestAsAdmin $closeRequestAsAdmin) {}

    public function type(): string
    {
        return new ServiceRequest()->getMorphClass();
    }

    public function find(string $id): ?Model
    {
        return ServiceRequest::query()->find($id);
    }

    public function mayBeReportedBy(Model $item, User $reporter): bool
    {
        $request = $this->request($item);

        // Whoever the policy lets read it, but its owner.
        return ! $request->isOwnedBy($reporter) && Gate::forUser($reporter)->allows('view', $request);
    }

    public function owner(Model $item): ?User
    {
        return $this->request($item)->user;
    }

    public function title(Model $item): string
    {
        return Str::limit($this->request($item)->body, self::TITLE_LENGTH);
    }

    public function hidesAfterReports(): bool
    {
        return true;
    }

    public function isHidden(Model $item): bool
    {
        return $this->request($item)->isHidden();
    }

    public function hide(Model $item): void
    {
        $this->hideRequest->handle($this->request($item));
    }

    public function restore(Model $item, User $moderator): void
    {
        $this->restoreRequest->handle($this->request($item), $moderator);
    }

    public function canBeActedOn(Model $item): bool
    {
        return $this->request($item)->isOpen();
    }

    public function actOn(Model $item, User $moderator, string $reason): void
    {
        $this->closeRequestAsAdmin->handle($this->request($item), $moderator, $reason);
    }

    private function request(Model $item): ServiceRequest
    {
        return $item instanceof ServiceRequest ? $item : throw new LogicException('This kind reports requests.');
    }
}
