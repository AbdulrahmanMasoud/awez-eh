<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Actions\ListUsedItems;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Marketplace\ListUsedItemsRequest;
use App\Http\Resources\V1\Marketplace\UsedItemResource;
use App\Http\Resources\V1\Search\SearchMeta;
use App\Http\Viewer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Marketplace
 */
final class ListUsedItemsController extends Controller
{
    /**
     * Used items
     *
     * Published second-hand items, 20 a page (cursor pagination: pass `meta.next_cursor` as
     * `cursor`). Sold, paused and unreviewed items are never here. Pins are rounded to about 100 m.
     * No sign-in needed.
     *
     * @unauthenticated
     *
     * @response {"data": [{"id": "019ac4c0-33cc-7d44-8e55-1f66a77b8c9d", "is_favorite": false, "category": "appliances", "title": "غسالة توشيبا 7 كيلو", "description": "مستعملة سنتين، شغالة كويس ومعاها الضمان.", "price": {"amount": "4500.00", "currency": "EGP"}, "negotiable": true, "condition": "good", "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "distance_m": 389, "views_count": 12, "published_at": "2026-12-06T09:00:00Z", "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "seller": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c7a", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/used-items", "per_page": 20, "next_cursor": null, "prev_cursor": null, "search": {"term": "شقة", "hint": null}}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"lat": ["حقل خط العرض مطلوب في حال ما إذا كان الترتيب يساوي nearest."]}}
     */
    public function __invoke(ListUsedItemsRequest $request, ListUsedItems $listUsedItems): AnonymousResourceCollection
    {
        $filters = $request->toData();

        return UsedItemResource::collection($listUsedItems->handle($filters, Viewer::of($request)))->additional(SearchMeta::of($filters->search));
    }
}
