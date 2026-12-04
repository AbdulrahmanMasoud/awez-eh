<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\ResumePlace;
use App\Domains\Places\Models\Place;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\OwnerActionRequest;
use App\Http\Resources\V1\Places\OwnPlaceResource;

/**
 * @group Places
 */
final class ResumePlaceController extends Controller
{
    /**
     * Resume it
     *
     * A paused place goes back to the public, or to review first if it changed in a way that
     * needs one while it was paused.
     * The owner's only. When the place's status does not allow it, the answer lists what is allowed
     * (`action_not_allowed`).
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "status": "paused", "allowed_actions": ["resume", "archive"]}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="action_not_allowed" {"message": "مينفعش تعمل كده دلوقتي. شوف الحاجات المسموحة.", "code": "action_not_allowed", "errors": {"allowed_actions": ["archive"]}}
     */
    public function __invoke(OwnerActionRequest $request, ResumePlace $resumePlace): OwnPlaceResource
    {
        return new OwnPlaceResource($resumePlace->handle($request->content(Place::class), $request->account()));
    }
}
