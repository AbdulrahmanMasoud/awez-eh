<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Actions\RevealOwnerContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\ContactOwnerRequest;
use App\Http\Resources\V1\Moderation\OwnerContactResource;

/**
 * @group Marketplace
 */
final class ContactUsedItemSellerController extends Controller
{
    /**
     * The seller's number
     *
     * For a published item: the seller's number and a WhatsApp link. Limited to 30 an hour per
     * account, together with the other kinds of content. A sold or paused item answers as missing.
     *
     * @urlParam usedItem string required The item's id. Example: 019ac4c0-33cc-7d44-8e55-1f66a77b8c9d
     *
     * @response {"data": {"phone": "+201012345678", "whatsapp_url": "https://wa.me/201012345678"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="contact_unavailable" {"message": "صاحب الإعلان مش متاح على الموبايل دلوقتي.", "code": "contact_unavailable", "errors": {}}
     * @response 429 scenario="too_many_requests" {"message": "طلبات كثيرة جدًا، حاول مرة أخرى بعد قليل.", "code": "too_many_requests", "errors": {}}
     */
    public function __invoke(ContactOwnerRequest $request, RevealOwnerContact $revealOwnerContact): OwnerContactResource
    {
        return new OwnerContactResource($revealOwnerContact->handle($request->content(UsedItem::class)->user, $request->account()));
    }
}
