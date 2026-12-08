<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\ListOwnUsedItems;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Marketplace\OwnUsedItemResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Marketplace
 */
final class ListOwnUsedItemsController extends Controller
{
    /**
     * My used items
     *
     * The resident's own items in every status, the sold ones included, newest first, 20 a page,
     * each with why it was rejected and what they may do next (`allowed_actions`: `submit`,
     * `pause`, `resume`, `mark_sold`, `archive`).
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac4c0-33cc-7d44-8e55-1f66a77b8c9d", "category": "appliances", "title": "غسالة توشيبا 7 كيلو", "description": "مستعملة سنتين، شغالة كويس ومعاها الضمان.", "price": {"amount": "4500.00", "currency": "EGP"}, "negotiable": true, "condition": "good", "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "views_count": 12, "published_at": "2026-12-06T09:00:00Z", "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "seller": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-06T08:30:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/used-items", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListOwnUsedItems $listOwnUsedItems): AnonymousResourceCollection
    {
        return OwnUsedItemResource::collection($listOwnUsedItems->handle($user));
    }
}
