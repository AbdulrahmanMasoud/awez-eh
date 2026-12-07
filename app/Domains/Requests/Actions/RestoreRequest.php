<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Requests\Models\ServiceRequest;

/**
 * A moderator looked at a request its reports hid and found nothing wrong: it shows again. Logged
 * with who did it.
 */
final readonly class RestoreRequest
{
    public function handle(ServiceRequest $request, User $moderator): ServiceRequest
    {
        if ($request->isHidden()) {
            $request->forceFill(['hidden_at' => null])->save();
            AdminLog::record('request_restored', $request, $moderator);
        }

        return $request;
    }
}
