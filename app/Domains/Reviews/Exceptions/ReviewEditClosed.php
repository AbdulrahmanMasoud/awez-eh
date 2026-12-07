<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The hours a review may be edited in are over.
 */
final class ReviewEditClosed extends DomainException
{
    public function __construct()
    {
        parent::__construct('review_edit_closed', 'errors.review_edit_closed', Response::HTTP_CONFLICT);
    }
}
