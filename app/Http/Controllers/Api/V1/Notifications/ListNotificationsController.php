<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Actions\ListNotifications;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Notifications\NotificationResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Notifications
 */
final class ListNotificationsController extends Controller
{
    /**
     * My notifications
     *
     * The latest first, 20 a page. `route` is the screen the app opens; `data` holds what the
     * kind carries. The same `type`, `route` and ids arrive in the push's data.
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "9d5f1c3e-8a52-4a8e-9b6e-5d2a7c1e4f10", "type": "booking_confirmed", "group": "bookings", "title": "الحجز اتأكد", "body": "حجزك على «أحمد السباك» اتأكد.", "route": "/bookings/019ac5a0-66ff-7a77-8b88-2c99d00e1f04", "data": {"booking_id": "019ac5a0-66ff-7a77-8b88-2c99d00e1f04", "subject_id": "019ac5a0-66ff-7a77-8b88-2c99d00e1f04"}, "read_at": null, "created_at": "2026-12-12T10:05:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/notifications", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListNotifications $listNotifications): AnonymousResourceCollection
    {
        return NotificationResource::collection($listNotifications->handle($user));
    }
}
