<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\CreatePlaceItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\StorePlaceItemRequest;
use App\Http\Resources\V1\Places\PlaceItemResource;

/**
 * @group Places
 */
final class StorePlaceItemController extends Controller
{
    /**
     * Add an item
     *
     * A dish or a product, added last in the owner's order. Items are not reviewed: a published
     * place stays public. The owner's only.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response 201 {"data": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c04", "name": "قياس الضغط", "description": null, "section": "خدمات", "price": {"amount": "20.00", "currency": "EGP"}, "is_available": true, "photo": null}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"name": ["حقل اسم الصنف مطلوب."]}}
     * @response 422 scenario="too_many_items" {"message": "وصلت لأقصى عدد أصناف للمكان.", "code": "too_many_items", "errors": {"limit": 300}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     */
    public function __invoke(StorePlaceItemRequest $request, CreatePlaceItem $createPlaceItem): PlaceItemResource
    {
        return new PlaceItemResource($createPlaceItem->handle($request->place(), $request->account(), $request->toData()));
    }
}
