<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

final class VerifyPhoneSignInRequest extends FormRequest
{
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
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'digits_between:6,12'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::from($this->string('phone')->toString());
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'phone' => ['description' => 'The number the sign-in was started for.', 'example' => '01012345678'],
            'code' => ['description' => 'The code: six digits, or the static code the platform gave (6 to 12 digits).', 'example' => '483920'],
            'device_name' => ['description' => 'Names the device\'s token: signing in again under the same name replaces it.', 'example' => 'Pixel 8 بتاع أحمد'],
        ];
    }
}
