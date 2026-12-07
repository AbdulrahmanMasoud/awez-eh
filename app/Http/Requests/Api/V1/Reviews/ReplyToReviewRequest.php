<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Reviews;

use App\Domains\Reviews\Models\Review;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\ReviewRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The craftsman answers a review of theirs.
 */
final class ReplyToReviewRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        Gate::authorize('reply', $this->content(Review::class));

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['reply' => ReviewRules::reply()];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ReviewRules::attributeNames();
    }

    public function reply(): string
    {
        return $this->string('reply')->toString();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'reply' => ['description' => 'The answer, 2 to 1000 characters, without phone numbers or links.', 'example' => 'شكرًا لحضرتك، في الخدمة دايمًا.'],
        ];
    }
}
