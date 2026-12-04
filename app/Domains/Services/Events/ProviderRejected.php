<?php

declare(strict_types=1);

namespace App\Domains\Services\Events;

/**
 * A moderator refused it, with a reason.
 */
final class ProviderRejected extends ProviderStatusChanged {}
