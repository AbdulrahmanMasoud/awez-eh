<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Http\SignedInRequest;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\RequiredIf;

final class StartPhoneVerificationRequest extends FormRequest
{
    use SignedInRequest;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string|RequiredIf>>
     */
    public function rules(): array
    {
        return [
            // On WhatsApp the number may be left out: the one that sends the code is confirmed.
            'phone' => [Rule::requiredIf(fn (): bool => resolve(PhoneVerifier::class)->driver() !== PhoneVerificationDriver::WhatsappInbound), 'nullable', 'string', 'max:32'],
        ];
    }

    /**
     * An Egyptian mobile, typed any common way; anything else is `invalid_phone_number`.
     */
    public function phone(): ?PhoneNumber
    {
        return $this->filled('phone') ? PhoneNumber::from($this->string('phone')->toString()) : null;
    }

    public function ipAddress(): string
    {
        return (string) $this->ip();
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'phone' => ['description' => 'An Egyptian mobile number (010, 011, 012, 015), with or without +20; Arabic-Indic digits work too. When confirmation is on WhatsApp it may be left out: the number that sends the code is the one confirmed. When given, only that number may send it.', 'example' => '01012345678'],
        ];
    }
}
