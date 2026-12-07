<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Requests;

use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Models\ServiceRequest;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\RequestRules;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StoreReplyRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        // A request the account may not read does not exist (404); its own takes no reply from it (403).
        Gate::authorize('reply', $this->content(ServiceRequest::class));

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', ...RequestRules::reply()],
            'offered_price' => ['nullable', ...SharedRules::pounds()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return RequestRules::attributeNames();
    }

    public function toData(): ReplyDraft
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();

        return new ReplyDraft(
            body: trim($this->string('body')->toString()),
            offeredPrice: $this->filled('offered_price') ? SharedRules::money($valid['offered_price'] ?? null) : null,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'body' => ['description' => 'The reply, 2 to 1,000 characters. A phone number or a link is refused: the resident opens the replier\'s profile or place, or chats.', 'example' => 'أقدر أجيلك خلال ساعة، والمعاينة مجانًا.'],
            'offered_price' => ['description' => 'Optional, in Egyptian pounds, up to two decimals.', 'example' => '350'],
        ];
    }
}
