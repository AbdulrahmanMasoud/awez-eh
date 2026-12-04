<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Contracts;

/**
 * An Action that deletes private images kept only to decide something (a craftsman's ID for the
 * verified badge, the proof behind a claim of a place) once the decision is old enough. Each
 * domain writes its own and tags it with this contract; one daily job runs them all
 * (DeleteDecidedDocuments). Running one again finds nothing left to delete (invariant 7).
 */
interface DeletesDecidedDocuments
{
    /**
     * @return int How many records had their images deleted.
     */
    public function handle(): int;
}
