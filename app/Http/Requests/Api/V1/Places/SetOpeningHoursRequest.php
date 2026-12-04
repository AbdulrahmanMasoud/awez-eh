<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\OpeningShift;
use App\Http\OwnPlace;
use App\Http\Validation\PlaceRules;
use Illuminate\Foundation\Http\FormRequest;

final class SetOpeningHoursRequest extends FormRequest
{
    use OwnPlace;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return PlaceRules::hours('present');
    }

    /**
     * @return list<OpeningShift>
     */
    public function shifts(): array
    {
        return PlaceRules::shifts($this->array('hours'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'hours' => ['description' => 'The whole week, replacing what was there; an empty list removes every shift. A closing time not later than the opening time is on the next day; the same time twice is 24 hours. Two shifts may not overlap (`opening_hours_overlap`).', 'example' => [['weekday' => 0, 'opens_at' => '10:00', 'closes_at' => '15:00'], ['weekday' => 0, 'opens_at' => '17:00', 'closes_at' => '23:00']]],
            'hours[].weekday' => ['description' => '0 is Sunday, 6 is Saturday.', 'example' => 0],
            'hours[].opens_at' => ['description' => 'Cairo time, `HH:MM`.', 'example' => '10:00'],
            'hours[].closes_at' => ['description' => 'Cairo time, `HH:MM`.', 'example' => '15:00'],
        ];
    }
}
