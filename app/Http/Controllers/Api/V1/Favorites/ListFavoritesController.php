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
     * @response {"data": [{"type": "used_item", "id": "019ac5a0-66ff-7a77-8b88-2c99d00e1f04", "title": "غسالة توشيبا 10 كيلو", "available": false, "item": null, "saved_at": "2026-12-09T10:05:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/favorites", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(ListFavoritesRequest $request, ListFavorites $listFavorites): AnonymousResourceCollection
    {
        return FavoriteResource::collection($listFavorites->handle($request->account(), $request->type(), CarbonImmutable::now()));
    }
}
