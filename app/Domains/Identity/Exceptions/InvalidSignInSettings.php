<?php

declare(strict_types=1);

namespace App\Domains\Identity\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * إعدادات الدخول that cannot be saved (step 4.5): each field's reason, so the page shows it there.
 */
final class InvalidSignInSettings extends DomainException
{
    /**
     * @param  array<string, string>  $fieldErrors  By setting name.
     */
    public function __construct(public readonly array $fieldErrors)
    {
        parent::__construct('invalid_sign_in_settings', 'errors.validation_failed', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @return array<string, list<string>>
     */
    #[\Override]
    public function errors(): array
    {
        return array_map(fn (string $message): array => [$message], $this->fieldErrors);
    }
}
