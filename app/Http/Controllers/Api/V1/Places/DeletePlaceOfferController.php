<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\DeletePlaceOffer;
use App\Domains\Places\Models\PlaceOffer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\OwnerActionRequest;
use Illuminate\Http\Response;

/**
 * @group Places
 */
final class DeletePlaceOfferController extends Controller
{
    /**
     * Delete an offer
     *
     * The offer and its photo go. The owner's only.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     * @urlParam placeOffer string required The offer's id. Example: 019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c06
     *
     * @response 204 scenario="deleted"
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(OwnerActionRequest $request, DeletePlaceOffer $deletePlaceOffer): Response
    {
        $deletePlaceOffer->handle($request->content(PlaceOffer::class), $request->account());

        return response()->noContent();
    }
}
