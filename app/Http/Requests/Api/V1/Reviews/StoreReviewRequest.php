<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Reviews;

use App\Domains\Bookings\Models\Booking;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\ReviewRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The resident of a booking reviews it. Whether it can be reviewed is the Action's to say.
 */
final class StoreReviewRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        Gate::authorize('view', $this->content(Booking::class));

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ReviewRules::review();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ReviewRules::attributeNames();
    }

    public function rating(): int
    {
        return $this->integer('rating');
    }

    public function comment(): ?string
    {
        return $this->filled('comment') ? $this->string('comment')->toString() : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'rating' => ['description' => 'From 1 to 5.', 'example' => 5],
            'comment' => ['description' => 'Optional, up to 1000 characters, without phone numbers or links.', 'example' => 'شغل نضيف وفي الميعاد.'],
        ];
    }
}
