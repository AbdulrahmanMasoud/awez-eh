<?php

declare(strict_types=1);

namespace App\Domains\Places\Events;

use App\Domains\Moderation\Events\ContentStatusChanged;

/**
 * A place moved from one status to another (ChangePlaceStatus). One final class per action;
 * `contentId` is the place's id.
 */
abstract class PlaceStatusChanged extends ContentStatusChanged {}
