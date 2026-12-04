<?php

declare(strict_types=1);

namespace App\Domains\Services\Events;

use App\Domains\Moderation\Events\ContentStatusChanged;

/**
 * A craftsman's profile moved from one status to another (ChangeProviderStatus). One final class
 * per action; `contentId` is the provider's id.
 */
abstract class ProviderStatusChanged extends ContentStatusChanged {}
