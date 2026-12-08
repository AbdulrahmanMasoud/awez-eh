<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\ListPlaceOffers;
use App\Domains\Places\Models\Place;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Places\PlaceOfferResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * @group Places
 */
final class ListPlaceOffersController extends Controller
{
    /**
     * A place's offers
     *
     * The offers of a published place running at the moment. The signed-in owner gets all of
     * their place's offers, the ones still to start and the ended ones included, newest first.
     *
     * @unauthenticated
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c06", "title": "خصم ١٠٪ على مستحضرات التجميل", "description": null, "starts_at": "2026-12-01T22:00:00Z", "ends_at": "2026-12-20T22:00:00Z", "photo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d94", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d94/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d94/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}}]}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Request $request, Place $place, ListPlaceOffers $listPlaceOffers): AnonymousResourceCollection
    {
        $viewer = $request->user('sanctum');
        $viewer = $viewer instanceof User ? $viewer : null;
        Gate::forUser($viewer)->authorize('view', $place);

        return PlaceOfferResource::collection($listPlaceOffers->handle($place, $place->isOwnedBy($viewer), CarbonImmutable::now()));
    }
}
