<?php

declare(strict_types=1);

namespace App\Domains\Web\Actions;

use App\Domains\Geography\Models\City;
use App\Domains\Identity\Enums\PhoneChallengeMethod;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Web\Data\AppConfig;
use App\Domains\Web\Support\ActiveCity;
use App\Domains\Web\Support\ShareLinks;
use App\Support\Geo\Point;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * What the app asks before its first screen (step 4.0): the oldest version still supported, how
 * a phone number is confirmed here, the city, the feature switches and the support number. The
 * city is read from the database, so the answer is kept for a few minutes.
 */
final readonly class ShowAppConfig
{
    public const string CACHE_KEY = 'web:app-config';

    public function handle(): AppConfig
    {
        /** @var array{id: string, slug: string, name_ar: string, name_en: string, center: array{lat: float, lng: float}|null}|null $city */
        $city = Cache::remember(self::CACHE_KEY, Config::integer('awez.app.config_cache_seconds'), fn (): ?array => $this->city());
        $support = Config::get('awez.app.support_whatsapp');
        $support = is_string($support) ? preg_replace('/\D+/', '', $support) : null;

        return new AppConfig(
            minimumAppVersion: Config::string('awez.app.min_version'),
            phoneConfirmation: (Config::get('awez.phone_verification.driver') === PhoneVerificationDriver::WhatsappInbound->value
                ? PhoneChallengeMethod::Whatsapp
                : PhoneChallengeMethod::Code)->value,
            city: $city,
            features: ['urgent' => Config::boolean('awez.features.urgent')],
            support: is_string($support) && $support !== '' ? ['whatsapp' => '+'.$support, 'whatsapp_url' => 'https://wa.me/'.$support] : null,
            appUrl: ShareLinks::app(),
        );
    }

    /**
     * @return array{id: string, slug: string, name_ar: string, name_en: string, center: array{lat: float, lng: float}|null}|null
     */
    private function city(): ?array
    {
        $city = ActiveCity::find();

        if (! $city instanceof City) {
            return null;
        }

        return [
            'id' => $city->id,
            'slug' => $city->slug,
            'name_ar' => $city->name_ar,
            'name_en' => $city->name_en,
            'center' => $city->center instanceof Point ? ['lat' => $city->center->latitude, 'lng' => $city->center->longitude] : null,
        ];
    }
}
