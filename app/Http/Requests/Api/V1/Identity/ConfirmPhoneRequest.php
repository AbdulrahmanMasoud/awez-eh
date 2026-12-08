<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;

final class ConfirmPhoneRequest extends FormRequest
{
    use SignedInRequest;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'digits_between:6,12'],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'code' => ['description' => 'The code: six digits, or the static code the platform gave (6 to 12 digits).', 'example' => '483920'],
        ];
    }
}
