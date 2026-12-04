<?php

declare(strict_types=1);

namespace App\Http;

use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * For Form Requests under /me/provider: the craftsman's profile of the token's own account. It is
 * found from the account, never from an id, so it is always the caller's own (invariant 1); an
 * account without one answers 404.
 *
 * @phpstan-require-extends FormRequest
 */
trait OwnProvider
{
    use SignedInRequest;

    public function provider(): Provider
    {
        // Read now, not from a relation loaded earlier: the profile's status is checked as it stands.
        return $this->account()->provider()->first() ?? throw new ModelNotFoundException()->setModel(Provider::class);
    }
}
