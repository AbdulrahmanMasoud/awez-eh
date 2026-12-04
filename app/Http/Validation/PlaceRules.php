<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Places\Data\OpeningShift;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * The rules a place's fields, hours, items and offers share between create and edit. The
 * conversions and the rules every content domain shares are SharedRules'.
 */
final class PlaceRules
{
    public const int MAX_SHIFTS = 21;

    private const int MAX_NAME = 120;

    private const int MAX_DESCRIPTION = 2000;

    private const int MAX_NOTE = 255;

    private const int MAX_PHONE = 32;

    private const int MAX_ITEM_NAME = 120;

    private const int MAX_ITEM_DESCRIPTION = 500;

    private const int MAX_SECTION = 60;

    private const int MAX_OFFER_TITLE = 120;

    private const int MAX_OFFER_DESCRIPTION = 1000;

    /**
     * @return array<string, list<string|Closure|Exists>>
     */
    public static function fields(): array
    {
        return [
            'name' => ['string', 'min:2', 'max:'.self::MAX_NAME],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
            'category_id' => ['uuid', Rule::exists('place_categories', 'id')->where('is_active', true)],
            'district_id' => ['uuid', Rule::exists('districts', 'id')],
            'address_note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
            'lat' => SharedRules::latitude(),
            'lng' => SharedRules::longitude(),
            // The place's public numbers: a landline is fine for calls, WhatsApp is on a mobile.
            'phone' => ['nullable', 'string', 'max:'.self::MAX_PHONE, self::phone(landlines: true)],
            'whatsapp' => ['nullable', 'string', 'max:'.self::MAX_PHONE, self::phone(landlines: false)],
            'delivers' => ['boolean'],
            'logo' => ['nullable', 'string'],
            'cover' => ['nullable', 'string'],
            'photos' => ['array'],
            'photos.*' => ['string', 'distinct'],
        ];
    }

    /**
     * The whole week: each shift a weekday (0 is Sunday) and two times of day.
     *
     * @return array<string, list<string>>
     */
    public static function hours(string $presence): array
    {
        return [
            'hours' => [$presence, 'array', 'max:'.self::MAX_SHIFTS],
            'hours.*.weekday' => ['required', 'integer', 'between:0,6'],
            'hours.*.opens_at' => ['required', 'date_format:H:i'],
            'hours.*.closes_at' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function item(): array
    {
        return [
            'name' => ['string', 'min:1', 'max:'.self::MAX_ITEM_NAME],
            'description' => ['nullable', 'string', 'max:'.self::MAX_ITEM_DESCRIPTION],
            'section' => ['nullable', 'string', 'max:'.self::MAX_SECTION],
            'price' => ['nullable', ...SharedRules::pounds()],
            'is_available' => ['boolean'],
            'photo' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function offer(): array
    {
        return [
            'title' => ['string', 'min:2', 'max:'.self::MAX_OFFER_TITLE],
            'description' => ['nullable', 'string', 'max:'.self::MAX_OFFER_DESCRIPTION],
            'starts_at' => ['date'],
            'ends_at' => ['date'],
            'photo' => ['nullable', 'string'],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $hours  The validated `hours`.
     * @return list<OpeningShift>
     */
    public static function shifts(array $hours): array
    {
        $shifts = [];

        foreach ($hours as $shift) {
            if (is_array($shift) && is_numeric($shift['weekday'] ?? null) && is_string($shift['opens_at'] ?? null) && is_string($shift['closes_at'] ?? null)) {
                $shifts[] = new OpeningShift((int) $shift['weekday'], $shift['opens_at'], $shift['closes_at']);
            }
        }

        return $shifts;
    }

    public static function phoneNumber(mixed $typed, bool $landlines): ?PhoneNumber
    {
        if (! is_string($typed) || trim($typed) === '') {
            return null;
        }

        return $landlines ? PhoneNumber::fromMobileOrLandline($typed) : PhoneNumber::from($typed);
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return SharedRules::attributeNames('places.attributes');
    }

    private static function phone(bool $landlines): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($landlines): void {
            try {
                self::phoneNumber($value, $landlines);
            } catch (InvalidPhoneNumber) {
                $fail((string) __($landlines ? 'places.validation.phone' : 'places.validation.whatsapp'));
            }
        };
    }
}
