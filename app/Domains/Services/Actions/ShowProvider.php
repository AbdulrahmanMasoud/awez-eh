<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRelations;

/**
 * A craftsman's profile with everything the API shows beside it. Who may see it is the caller's
 * policy check.
 */
final readonly class ShowProvider
{
    public function handle(Provider $provider): Provider
    {
        return $provider->load(ProviderRelations::SHOWN);
    }
}
