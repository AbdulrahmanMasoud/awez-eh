<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Exceptions\RequestNotOpen;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A resident closes their own request: they found what they wanted, or changed their mind. It
 * leaves every feed at once and takes no more replies; the replies it has stay with it. Who may
 * close is the policy's; an admin's close is CloseRequestAsAdmin.
 */
final readonly class CloseRequest
{
    public function handle(ServiceRequest $request): ServiceRequest
    {
        return DB::transaction(function () use ($request): ServiceRequest {
            $locked = ServiceRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== RequestStatus::Open) {
                throw new RequestNotOpen;
            }

            $locked->forceFill(['status' => RequestStatus::Closed, 'closed_at' => Date::now()])->save();

            return $locked;
        });
    }
}
