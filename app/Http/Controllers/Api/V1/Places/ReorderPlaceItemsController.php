<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\ReorderPlaceItems;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\ReorderPlaceItemsRequest;
use App\Http\Resources\V1\Places\PlaceItemResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Places
 */
final class ReorderPlaceItemsController extends Controller
{
    /**
     * Reorder the items
     *
     * Puts the place's items in the order given and answers with the whole list. The owner's only.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c04", "name": "قياس الضغط", "description": null, "section": "خدمات", "price": {"amount": "20.00", "currency": "EGP"}, "is_available": true, "photo": null}]}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     */
    public function __invoke(ReorderPlaceItemsRequest $request, ReorderPlaceItems $reorderPlaceItems): AnonymousResourceCollection
    {
        return PlaceItemResource::collection($reorderPlaceItems->handle($request->place(), $request->account(), $request->itemIds()));
    }
}
