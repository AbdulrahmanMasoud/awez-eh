<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\RealEstate;

use App\Domains\RealEstate\Models\Property;
use App\Domains\Web\Actions\DescribeShared;
use App\Domains\Web\Data\SharePage;
use App\Domains\Web\Enums\ShareKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Web\ShareResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @group Real estate
 */
final class SharePropertyController extends Controller
{
    /**
     * A property's share link
     *
     * The address of its public page, which shows a photo and a title when pasted into WhatsApp
     * or Facebook, and a ready message ending with it. Only what is published has one: anything
     * else, the caller's own draft included, is not found.
     *
     * @unauthenticated
     *
     * @urlParam property string required The property's id. Example: 019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d
     *
     * @response {"data": {"url": "https://awezeh.com/p/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "title": "شقة للإيجار 3 غرف في الحي الثاني", "text": "شقة للإيجار 3 غرف في الحي الثاني\n6,500 جنيه / شهري · الحي الثاني\nشوف التفاصيل على «عاوز إيه»:\nhttps://awezeh.com/p/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "image_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-share.jpg"}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Property $property, DescribeShared $describeShared): ShareResource
    {
        $page = $describeShared->handle(ShareKind::Property, $property->id);

        return $page instanceof SharePage ? new ShareResource($page) : throw new NotFoundHttpException;
    }
}
