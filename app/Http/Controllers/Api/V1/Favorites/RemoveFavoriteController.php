<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Favorites;

use App\Domains\Favorites\Actions\RemoveFavorite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Favorites\FavoriteRequest;
use Illuminate\Http\Response;

/**
 * @group Favorites
 */
final class RemoveFavoriteController extends Controller
{
    /**
     * Remove a saved item
     *
     * Whatever became of the item since. Removing what is not saved changes nothing.
     *
     * @urlParam type string required `property`, `provider`, `place` or `used_item`. Example: property
     * @urlParam id string required The item's id. Example: 019ac1a0-22bb-7c33-8d44-5e66f77a8b01
     *
     * @response 204
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(FavoriteRequest $request, RemoveFavorite $removeFavorite): Response
    {
        $removeFavorite->handle($request->account(), $request->type(), $request->itemId());

        return response()->noContent();
    }
}
