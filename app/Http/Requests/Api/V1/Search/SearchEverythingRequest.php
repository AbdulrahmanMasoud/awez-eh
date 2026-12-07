<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Search;

use App\Support\Search\SearchTerm;
use Illuminate\Foundation\Http\FormRequest;

final class SearchEverythingRequest extends FormRequest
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
        return ['q' => ['required', 'string', 'max:'.SearchTerm::MAX_LENGTH]];
    }

    public function term(): SearchTerm
    {
        return SearchTerm::from($this->string('q')->value());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return ['q' => ['description' => 'What the resident typed. Spelling is forgiven; words under three letters are left out.', 'example' => 'سباك']];
    }
}
