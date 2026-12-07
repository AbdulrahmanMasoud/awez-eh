<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Search;

use App\Domains\Search\Actions\SearchEverything;
use App\Http\Controllers\Controller;
use App\Http\Viewer;
use App\Http\Requests\Api\V1\Search\SearchEverythingRequest;
use App\Http\Resources\V1\Search\SearchResultsResource;
use App\Http\Validation\SearchRules;
use Carbon\CarbonImmutable;

/**
 * @group Search
 */
final class SearchEverythingController extends Controller
{
    /**
     * Search everything
     *
     * One call for the home screen. First the names the term means: `trades`, `place_categories`
     * and `districts` (as the options show them), so "سباك" first offers the trade. Then the best
     * 5 of each kind of content, `properties`, `providers`, `places` and `used_items`, each as its
     * own list shows it. Every group carries its `total`; ask the kind's own list with the same
     * `q` for the rest. Only published content is found. Spelling is forgiven (`شقه` finds `شقة`,
     * a typo still finds). Words under three letters are left out: when nothing is left, every
     * group is empty and `hint` says why. No sign-in needed.
     *
     * @unauthenticated
     *
     * @response {"data": {"term": "سباك", "hint": null, "trades": {"total": 1, "items": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c10", "slug": "plumber", "name_ar": "سباك", "name_en": "Plumber", "icon": "wrench"}]}, "place_categories": {"total": 0, "items": []}, "districts": {"total": 0, "items": []}, "properties": {"total": 0, "items": []}, "providers": {"total": 12, "items": [{"id": "019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d", "display_name": "الأسطى محمود", "bio": "سباك، خبرة 15 سنة", "verified": true}]}, "places": {"total": 0, "items": []}, "used_items": {"total": 0, "items": []}}}
     * @response 200 scenario="only short words" {"data": {"term": "", "hint": "اكتب كلمة من ٣ حروف أو أكتر.", "trades": {"total": 0, "items": []}, "place_categories": {"total": 0, "items": []}, "districts": {"total": 0, "items": []}, "properties": {"total": 0, "items": []}, "providers": {"total": 0, "items": []}, "places": {"total": 0, "items": []}, "used_items": {"total": 0, "items": []}}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"q": ["حقل q مطلوب."]}}
     */
    public function __invoke(SearchEverythingRequest $request, SearchEverything $searchEverything): SearchResultsResource
    {
        return new SearchResultsResource($searchEverything->handle($request->term(), CarbonImmutable::now(), SearchRules::searcher($request), Viewer::of($request)));
    }
}
