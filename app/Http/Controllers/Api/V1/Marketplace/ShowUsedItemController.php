<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\ViewUsedItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Marketplace\UsedItemResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * @group Marketplace
 */
final class ShowUsedItemController extends Controller
{
    /**
     * A used item
     *
     * A published item, or one of the signed-in resident's own in any status (with its exact pin).
     * Anything else is not found. Opening it counts a view, once a day per account or device,
     * never the seller's own.
     *
     * @unauthenticated
     *
     * @urlParam usedItem string required The item's id. Example: 019ac4c0-33cc-7d44-8e55-1f66a77b8c9d
     *
     * @response {"data": {"id": "019ac4c0-33cc-7d44-8e55-1f66a77b8c9d", "is_favorite": false, "category": "appliances", "title": "غسالة توشيبا 7 كيلو", "description": "مستعملة سنتين، شغالة كويس ومعاها الضمان.", "price": {"amount": "4500.00", "currency": "EGP"}, "negotiable": true, "condition": "good", "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "views_count": 12, "published_at": "2026-12-06T09:00:00Z", "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "seller": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c7a", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Request $request, UsedItem $usedItem, ViewUsedItem $viewUsedItem): UsedItemResource
    {
        $viewer = $request->user('sanctum');
        $viewer = $viewer instanceof User ? $viewer : null;
        Gate::forUser($viewer)->authorize('view', $usedItem);

        return new UsedItemResource($viewUsedItem->handle($usedItem, $viewer, (string) $request->ip()));
    }
}
