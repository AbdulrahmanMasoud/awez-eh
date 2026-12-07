<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Domains\Notifications\Actions\MarkNotificationsRead;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notifications\MarkNotificationsReadRequest;
use App\Http\Resources\V1\Notifications\UnreadNotificationsResource;

/**
 * @group Notifications
 */
final class MarkNotificationsReadController extends Controller
{
    /**
     * Mark notifications as read
     *
     * Some (`ids`) or all (`all: true`). Answers how many are still unread.
     *
     * @response {"data": {"unread": 0}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"ids": ["حقل الإشعارات مطلوب في حال عدم توفر الكل."]}}
     */
    public function __invoke(MarkNotificationsReadRequest $request, MarkNotificationsRead $markNotificationsRead): UnreadNotificationsResource
    {
        return new UnreadNotificationsResource($markNotificationsRead->handle($request->account(), $request->ids()));
    }
}
