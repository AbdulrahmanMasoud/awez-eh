<?php

declare(strict_types=1);

namespace App\Domains\Services\Events;

/**
 * A moderator took a published profile down, with a reason.
 */
final class ProviderTakenDown extends ProviderStatusChanged {}
