<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Favorites;

use App\Domains\Favorites\Actions\ListFavorites;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Favorites\ListFavoritesRequest;
use App\Http\Resources\V1\Favorites\FavoriteResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Favorites
 */
final class ListFavoritesController extends Controller
{
    /**
     * My saved items
     *
     * The latest first, 20 a page, of one kind (`type`) or of all. An item that is no longer
     * public stays in the list with `available: false` and no `item`, so the resident sees where
     * it went and can remove it.
     *
     * @response {"data": [{"type": "property", "id": "019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "title": "شقة للإيجار 3 غرف في الحي الثاني", "available": true, "item": {"id": "019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "is_favorite": false, "purpose": "rent", "type": "apartment", "title": "شقة للإيجار 3 غرف في الحي الثاني", "description": "الشقة في الدور التالت بأسانسير، قريبة من المدارس والمواصلات.", "price": {"amount": "6500.00", "currency": "EGP"}, "rent_period": "monthly", "area_m2": 140, "bedrooms": 3, "bathrooms": 2, "floor": 3, "furnished": false, "finishing": "finished", "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "address_note": "بجوار مسجد الرحمن", "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "brokered": false, "views_count": 42, "published_at": "2026-11-27T09:00:00Z", "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 2560, "height": 1920, "processing": false}], "advertiser": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c77", "name": "أحمد السيد", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}}, "saved_at": "2026-12-09T10:06:00Z"}, {"type": "used_item", "id": "019ac5a0-66ff-7a77-8b88-2c99d00e1f04", "title": "غسالة توشيبا 10 كيلو", "available": false, "item": null, "saved_at": "2026-12-09T10:05:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/favorites", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(ListFavoritesRequest $request, ListFavorites $listFavorites): AnonymousResourceCollection
    {
        return FavoriteResource::collection($listFavorites->handle($request->account(), $request->type(), CarbonImmutable::now()));
    }
}
