<?php

declare(strict_types=1);

namespace App\Domains\Places\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a place with no owner can be claimed.
 */
final class PlaceAlreadyOwned extends DomainException
{
    public function __construct()
    {
        parent::__construct('place_already_owned', 'errors.place_already_owned', Response::HTTP_CONFLICT);
    }
}
