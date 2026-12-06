<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Actions\UpdateUsedItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Marketplace\UpdateUsedItemRequest;
use App\Http\Resources\V1\Marketplace\OwnUsedItemResource;

/**
 * @group Marketplace
 */
final class UpdateUsedItemController extends Controller
{
    /**
     * Edit an item
     *
     * Changes only the fields sent. Changing the price or `negotiable`, or removing or reordering
     * photos, keeps a published item public; any other change, or a new photo, sends it back to
     * review and hides it until approved. A sold or archived item is not edited, its photos
     * included.
     *
     * @urlParam usedItem string required The item's id. Example: 019ac4c0-33cc-7d44-8e55-1f66a77b8c9d
     *
     * @response {"data": {{"id": "019ac4c0-33cc-7d44-8e55-1f66a77b8c9d", "category": "appliances", "title": "غسالة توشيبا 7 كيلو", "description": "مستعملة سنتين، شغالة كويس ومعاها الضمان.", "price": {"amount": "4500.00", "currency": "EGP"}, "negotiable": true, "condition": "good", "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "views_count": 12, "published_at": "2026-12-06T09:00:00Z", "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "seller": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-06T08:30:00Z"}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"price": ["يجب أن يحتوي الحقل السعر على 0-2 منزلة/منازل عشرية."]}}
     */
    public function __invoke(UpdateUsedItemRequest $request, UpdateUsedItem $updateUsedItem): OwnUsedItemResource
    {
        return new OwnUsedItemResource($updateUsedItem->handle($request->content(UsedItem::class), $request->account(), $request->toData()));
    }
}
