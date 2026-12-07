<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Search;

use App\Domains\Search\Actions\SuggestSearches;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Search\SuggestSearchesRequest;
use App\Http\Resources\V1\Search\SuggestionResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Search
 */
final class SuggestSearchesController extends Controller
{
    /**
     * Suggestions while typing
     *
     * Up to 8 lines for what the resident has typed so far, two letters or more: trades,
     * categories of places and districts whose name it begins or resembles, then terms people
     * search often. `type` says what a line names; `id` is the trade's, category's or district's
     * (null for a term), to open its list directly; `text` is in the request's language. Answered
     * from the cache, with a rate limit of its own. No sign-in needed.
     *
     * @unauthenticated
     *
     * @response {"data": [{"type": "trade", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c10", "text": "سباك"}, {"type": "term", "id": null, "text": "سباك شاطر"}]}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"q": ["يجب أن يكون طول نص q على الأقل 2 حروفٍ/حرفًا."]}}
     */
    public function __invoke(SuggestSearchesRequest $request, SuggestSearches $suggestSearches): AnonymousResourceCollection
    {
        return SuggestionResource::collection($suggestSearches->handle($request->typed()));
    }
}
