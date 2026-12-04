<?php

declare(strict_types=1);

namespace App\Domains\Services\Support;

/**
 * The events of a craftsman's verification in the activity log: the decision, who made it and
 * when stay there after the ID images are deleted (DECISIONS 122).
 */
final class VerificationLog
{
    public const string REQUESTED = 'verification_requested';

    public const string APPROVED = 'verification_approved';

    public const string REJECTED = 'verification_rejected';

    public const string DOCUMENTS_DELETED = 'verification_documents_deleted';
}
