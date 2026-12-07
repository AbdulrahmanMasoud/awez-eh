<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Web\Actions\DescribeShared;
use App\Domains\Web\Data\SharePage;
use App\Domains\Web\Enums\ShareKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Web\ShareResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @group Used items
 */
final class ShareUsedItemController extends Controller
{
    /**
     * A used item's share link
     *
     * The address of its public page, which shows a photo and a title when pasted into WhatsApp
     * or Facebook, and a ready message ending with it. Only what is published has one: anything
     * else, the caller's own draft included, is not found.
     *
     * @unauthenticated
     *
     * @urlParam usedItem string required The item's id. Example: 019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d
     *
     * @response {"data": {"url": "https://awezeh.com/u/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "title": "غسالة أوتوماتيك 7 كيلو", "text": "غسالة أوتوماتيك 7 كيلو\n4,500 جنيه · قابل للتفاوض · الحي الثاني\nشوف التفاصيل على «عاوز إيه»:\nhttps://awezeh.com/u/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "image_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-share.jpg"}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(UsedItem $usedItem, DescribeShared $describeShared): ShareResource
    {
        $page = $describeShared->handle(ShareKind::UsedItem, $usedItem->id);

        return $page instanceof SharePage ? new ShareResource($page) : throw new NotFoundHttpException;
    }
}
