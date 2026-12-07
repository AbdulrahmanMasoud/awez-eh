<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Moderation;

use App\Domains\Moderation\Enums\ReportReason;
use App\Domains\Moderation\Support\ReportableKinds;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreReportRequest extends FormRequest
{
    use SignedInRequest;

    public const int NOTE_MAX_LENGTH = 500;

    public function authorize(): bool
    {
        // Whether this account can see what it names is the Action's question: it answers 404.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(app(ReportableKinds::class)->types())],
            'id' => ['required', 'uuid'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX_LENGTH],
        ];
    }

    public function reason(): ReportReason
    {
        return $this->enum('reason', ReportReason::class) ?? ReportReason::Other;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'type' => ['description' => 'What is reported: `property`, `provider`, `place`, `used_item`, `request`, `request_reply` or `user`.', 'example' => 'request'],
            'id' => ['description' => 'Its id.', 'example' => '019ac6a0-11aa-7b22-8c33-4d55e66f7a01'],
            'reason' => ['description' => '`fake`, `scam`, `spam`, `wrong_price`, `offensive` or `other`.', 'example' => 'spam'],
            'note' => ['description' => 'Optional, up to 500 characters: what the moderator should know.', 'example' => 'نفس الطلب متكرر كل يوم.'],
        ];
    }
}
