<?php

declare(strict_types=1);

namespace App\Domains\Places\Events;

/**
 * A moderator took it down while it was public.
 */
final class PlaceTakenDown extends PlaceStatusChanged {}
