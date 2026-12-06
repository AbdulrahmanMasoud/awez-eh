<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Search;

use App\Domains\Search\Actions\SuggestSearches;
use App\Support\Search\SearchTerm;
use Illuminate\Foundation\Http\FormRequest;

final class SuggestSearchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['q' => ['required', 'string', 'min:'.SuggestSearches::MIN_LETTERS, 'max:'.SearchTerm::MAX_LENGTH]];
    }

    public function typed(): string
    {
        return $this->string('q')->value();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return ['q' => ['description' => 'What the resident has typed so far, two letters or more.', 'example' => 'سب']];
    }
}
