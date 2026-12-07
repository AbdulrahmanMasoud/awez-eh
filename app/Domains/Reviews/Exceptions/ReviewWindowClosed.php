<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The days a completed visit may be reviewed in are over.
 */
final class ReviewWindowClosed extends DomainException
{
    public function __construct()
    {
        parent::__construct('review_window_closed', 'errors.review_window_closed', Response::HTTP_CONFLICT);
    }
}
