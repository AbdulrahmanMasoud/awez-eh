<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Notifications\RequestClosedByAdmin;
use Illuminate\Support\Facades\DB;

/**
 * An admin closes a request that abuses the app (الطلبات in the panel), with a reason: the close
 * is written to the admin log with who and why, and the owner is told why. Requests are not
 * reviewed before they show, so this is how one is taken away.
 */
final readonly class CloseRequestAsAdmin
{
    public function __construct(private CloseRequest $closeRequest) {}

    public function handle(ServiceRequest $request, User $admin, string $reason): ServiceRequest
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new ReasonRequired;
        }

        $closed = DB::transaction(function () use ($request, $admin, $reason): ServiceRequest {
            $closed = $this->closeRequest->handle($request);

            AdminLog::record('request_closed', $closed, $admin, $reason, ['status' => RequestStatus::Open->value], ['status' => RequestStatus::Closed->value]);

            return $closed;
        });

        $closed->user?->notify(new RequestClosedByAdmin($closed->id, $reason));

        return $closed;
    }
}
