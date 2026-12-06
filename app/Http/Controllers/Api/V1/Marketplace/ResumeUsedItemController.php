<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Actions\ResumeUsedItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\OwnerActionRequest;
use App\Http\Resources\V1\Marketplace\OwnUsedItemResource;

/**
 * @group Marketplace
 */
final class ResumeUsedItemController extends Controller
{
    /**
     * Resume it
     *
     * A paused item goes back to the public list, or to review first if its seller changed it while it was paused.
     * The seller's only. When the item's status does not allow it, the answer lists what is allowed
     * (`action_not_allowed`).
     *
     * @urlParam usedItem string required The item's id. Example: 019ac4c0-33cc-7d44-8e55-1f66a77b8c9d
     *
     * @response {"data": {"id": "019ac4c0-33cc-7d44-8e55-1f66a77b8c9d", "status": "published", "allowed_actions": ["pause", "mark_sold", "archive"]}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="action_not_allowed" {"message": "مينفعش تعمل كده دلوقتي. شوف الحاجات المسموحة.", "code": "action_not_allowed", "errors": {"allowed_actions": ["archive"]}}
     */
    public function __invoke(OwnerActionRequest $request, ResumeUsedItem $resumeUsedItem): OwnUsedItemResource
    {
        return new OwnUsedItemResource($resumeUsedItem->handle($request->content(UsedItem::class), $request->account()));
    }
}
