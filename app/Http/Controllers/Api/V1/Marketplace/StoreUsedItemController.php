<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Actions\CreateUsedItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Marketplace\StoreUsedItemRequest;
use App\Http\Resources\V1\Marketplace\OwnUsedItemResource;

/**
 * @group Marketplace
 */
final class StoreUsedItemController extends Controller
{
    /**
     * Sell an item
     *
     * Creates the resident's used item with its photos (their uploads, up to 10), as a draft, or
     * sent to review with `submit: true`. It is public only once a moderator approves it. Needs a
     * confirmed phone number, within the account's limits (20 open items, 10 new a day).
     *
     * @response 201 {"data": {{"id": "019ac4c0-33cc-7d44-8e55-1f66a77b8c9d", "category": "appliances", "title": "غسالة توشيبا 7 كيلو", "description": "مستعملة سنتين، شغالة كويس ومعاها الضمان.", "price": {"amount": "4500.00", "currency": "EGP"}, "negotiable": true, "condition": "good", "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "views_count": 12, "published_at": "2026-12-06T09:00:00Z", "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "seller": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-06T08:30:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول عشان الناس تقدر توصلك.", "code": "phone_required", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"condition": ["حقل الحالة مطلوب."]}}
     * @response 422 scenario="too_many_active_listings" {"message": "وصلت لأقصى عدد إعلانات شغالة. أرشف إعلان قديم الأول.", "code": "too_many_active_listings", "errors": {"limit": 20}}
     * @response 422 scenario="too_many_new_listings" {"message": "وصلت لأقصى عدد إعلانات جديدة النهارده. جرّب بكرة.", "code": "too_many_new_listings", "errors": {"limit": 10}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     * @response 422 scenario="too_many_files" {"message": "وصلت لأقصى عدد صور هنا.", "code": "too_many_files", "errors": {"limit": 10}}
     */
    public function __invoke(StoreUsedItemRequest $request, CreateUsedItem $createUsedItem): OwnUsedItemResource
    {
        // A model created in this request answers 201 by itself.
        return new OwnUsedItemResource($createUsedItem->handle($request->account(), $request->toData()));
    }
}
