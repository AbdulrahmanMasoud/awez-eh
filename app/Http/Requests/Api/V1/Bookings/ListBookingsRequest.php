<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Enums\BookingStatus;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListBookingsRequest extends FormRequest
{
    use SignedInRequest;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'cursor' => ['nullable', 'string'],
        ];
    }

    public function status(): ?BookingStatus
    {
        return $this->enum('status', BookingStatus::class);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'status' => ['description' => 'One status: `requested`, `confirmed`, `declined`, `on_the_way`, `in_progress`, `completed`, `cancelled_by_resident`, `cancelled_by_counterpart` or `no_show`. All when left out.', 'example' => 'confirmed'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
