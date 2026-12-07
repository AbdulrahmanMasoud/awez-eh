<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\Date;

/**
 * Enough residents reported a request: it leaves the feeds, the search and its matched accounts'
 * lists at once, and waits for a moderator. Its owner still reads it. Hiding twice changes nothing.
 */
final readonly class HideRequest
{
    public function handle(ServiceRequest $request): ServiceRequest
    {
        if (! $request->isHidden()) {
            // Saved as a model, so search forgets it too.
            $request->forceFill(['hidden_at' => Date::now()])->save();
        }

        return $request;
    }
}
