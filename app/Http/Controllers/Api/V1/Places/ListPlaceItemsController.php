<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\ListPlaceItems;
use App\Domains\Places\Models\Place;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Places\PlaceItemResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * @group Places
 */
final class ListPlaceItemsController extends Controller
{
    /**
     * A place's items
     *
     * The menu or the shelf of a published place (or of the signed-in owner's own), in the
     * owner's order. Items that are not available now are listed with `is_available: false`.
     *
     * @unauthenticated
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c04", "name": "قياس الضغط", "description": null, "section": "خدمات", "price": {"amount": "20.00", "currency": "EGP"}, "is_available": true, "photo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d94", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d94/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d94/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}}]}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Request $request, Place $place, ListPlaceItems $listPlaceItems): AnonymousResourceCollection
    {
        $viewer = $request->user('sanctum');
        $viewer = $viewer instanceof User ? $viewer : null;
        Gate::forUser($viewer)->authorize('view', $place);

        return PlaceItemResource::collection($listPlaceItems->handle($place));
    }
}
