<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Notifications\NotificationPreferencesResource;
use Illuminate\Container\Attributes\CurrentUser;

/**
 * @group Notifications
 */
final class ShowNotificationPreferencesController extends Controller
{
    /**
     * My notification preferences
     *
     * For each group, whether its push is on. A notification is listed in the app whatever is
     * chosen here: only the push is muted.
     *
     * @response {"data": {"push": {"listings": true, "requests": true, "bookings": true, "reviews": false, "account": true}}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user): NotificationPreferencesResource
    {
        return new NotificationPreferencesResource($user);
    }
}
