<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Domains\Notifications\Actions\UpdateNotificationPreferences;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notifications\UpdateNotificationPreferencesRequest;
use App\Http\Resources\V1\Notifications\NotificationPreferencesResource;

/**
 * @group Notifications
 */
final class UpdateNotificationPreferencesController extends Controller
{
    /**
     * Mute or unmute push
     *
     * Turns the push of the named groups on or off; the others keep what they had.
     *
     * @response {"data": {"push": {"listings": true, "requests": true, "bookings": true, "reviews": false, "account": true}}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"push": ["حقل الإشعارات مطلوب."]}}
     */
    public function __invoke(UpdateNotificationPreferencesRequest $request, UpdateNotificationPreferences $updateNotificationPreferences): NotificationPreferencesResource
    {
        $updateNotificationPreferences->handle($request->account(), $request->push());

        return new NotificationPreferencesResource($request->account());
    }
}
