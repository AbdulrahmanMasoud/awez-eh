<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Favorites;

use App\Domains\Favorites\Actions\AddFavorite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Favorites\FavoriteRequest;
use Illuminate\Http\Response;

/**
 * @group Favorites
 */
final class AddFavoriteController extends Controller
{
    /**
     * Save an item
     *
     * A published property, craftsman, place or used item. Saving twice changes nothing. The
     * item's `is_favorite` is true from then on, in every list and on its page.
     *
     * @urlParam type string required `property`, `provider`, `place` or `used_item`. Example: property
     * @urlParam id string required The item's id. Example: 019ac1a0-22bb-7c33-8d44-5e66f77a8b01
     *
     * @response 204
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 422 scenario="too_many_favorites" {"message": "وصلت لأقصى عدد في المفضلة. امسح حاجة الأول.", "code": "too_many_favorites", "errors": {"limit": 500}}
     */
    public function __invoke(FavoriteRequest $request, AddFavorite $addFavorite): Response
    {
        $addFavorite->handle($request->account(), $request->type(), $request->itemId());

        return response()->noContent();
    }
}
