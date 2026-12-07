<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Requests;

use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\RequestRules;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The replier rewrites their reply: the whole of it, the text and the price (left out or null,
 * the price is taken away).
 */
final class UpdateReplyRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        $reply = $this->content(RequestReply::class);

        // A reply reached through another request's address does not exist.
        abort_unless($reply->request_id === $this->content(ServiceRequest::class)->id, 404);

        // The author's only: the request's owner is refused (403), anyone else gets 404.
        Gate::authorize('update', $reply);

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
            'body' => ['description' => 'The reply, 2 to 1,000 characters, under the same filter.', 'example' => 'أقدر أجيلك بكرة الصبح.'],
            'offered_price' => ['description' => 'In Egyptian pounds; left out or null, the reply has no price.', 'example' => '300'],
        ];
    }
}
