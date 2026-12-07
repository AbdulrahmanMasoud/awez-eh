<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Requests\Exceptions\RequestNotOpen;
use App\Domains\Requests\Jobs\MatchRequestToAdvertisers;
use App\Domains\Requests\Models\ServiceRequest;

/**
 * An admin runs the matching of an unanswered request again at twice the radius (طلبات من غير
 * رد on the dashboard): craftsmen whose radius falls just short, and places and properties up to
 * twice the settings' distance. Those already told are not told again. Logged in the admin log.
 */
final readonly class RematchRequest
{
    /** How much wider than the first matching. */
    public const int WIDER = 2;

    public function handle(ServiceRequest $request, User $admin): void
    {
        if (! $request->isOpen() || $request->isPublic()) {
            throw new RequestNotOpen;
        }

        AdminLog::record('request_rematched', $request, $admin);

        MatchRequestToAdvertisers::dispatch($request->id, self::WIDER)->afterCommit();
    }
}
