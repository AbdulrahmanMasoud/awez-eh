<?php

declare(strict_types=1);

namespace App\Domains\Identity\Enums;

/**
 * Why a number is being proven (step 4.5): an account confirming its number, or someone signing
 * in with it, who may have no account yet. A code proves only what it was issued for.
 */
enum PhonePurpose: string
{
    case Confirm = 'confirm';
    case SignIn = 'sign_in';
}
