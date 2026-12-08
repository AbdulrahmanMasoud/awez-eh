<?php

declare(strict_types=1);

namespace App\Domains\Web\Actions;

use App\Domains\Geography\Models\City;
use App\Domains\Identity\Enums\PhoneChallengeMethod;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Notifications\Enums\PushDriverName;
use App\Domains\Web\Data\AppConfig;
use App\Domains\Web\Support\ActiveCity;
use App\Domains\Web\Support\ShareLinks;
use App\Support\Geo\Point;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * What the app asks before its first screen (step 4.0): the oldest version still supported, how
 * a phone number is confirmed here, the city, the feature switches, the support number, the
 * photo limits, and (step 4.5) which ways to sign in are on and whether push is. The city is read from the database, so it is kept for a few minutes; the photo
 * limits are an admin's settings, read as they are now.
 */
final readonly class ShowAppConfig
{
    public const string CACHE_KEY = 'web:app-config';

    public function __construct(
        private MediaSettings $mediaSettings,
        private SignInSettings $signInSettings,
    ) {}

    public function handle(): AppConfig
    {
        /** @var array{id: string, slug: string, name_ar: string, name_en: string, center: array{lat: float, lng: float}|null}|null $city */
        $city = Cache::remember(self::CACHE_KEY, Config::integer('awez.app.config_cache_seconds'), fn (): ?array => $this->city());
        $support = Config::get('awez.app.support_whatsapp');
        $support = is_string($support) ? preg_replace('/\D+/', '', $support) : null;

        return new AppConfig(
            minimumAppVersion: Config::string('awez.app.min_version'),
            phoneConfirmation: $this->phoneConfirmation()->value,
            city: $city,
            features: ['urgent' => Config::boolean('awez.features.urgent')],
            support: is_string($support) && $support !== '' ? ['whatsapp' => '+'.$support, 'whatsapp_url' => 'https://wa.me/'.$support] : null,
            appUrl: ShareLinks::app(),
            media: $this->media(),
            signIn: ['google' => $this->signInSettings->google, 'apple' => $this->signInSettings->apple, 'phone' => $this->signInSettings->phone],
            push: Config::string('awez.push.driver') !== PushDriverName::None->value,
        );
    }

    /**
     * What POST me/phone and auth/phone/start will answer: the development `log` driver asks for
     * a code, and otherwise the panel's choice (step 4.5) does.
     */
    private function phoneConfirmation(): PhoneChallengeMethod
    {
        if (Config::string('awez.phone_verification.driver') === PhoneVerificationDriver::Log->value) {
            return PhoneChallengeMethod::Code;
        }

        return $this->signInSettings->confirmationDriver() === PhoneVerificationDriver::WhatsappInbound ? PhoneChallengeMethod::Whatsapp : PhoneChallengeMethod::Code;
    }

    /**
     * @return array{max_file_size_mb: int, photos: array{property: int, provider_work: int, place: int, used_item: int, request: int}}
     */
    private function media(): array
    {
        return [
            'max_file_size_mb' => $this->mediaSettings->max_file_size_mb,
            'photos' => [
                'property' => $this->mediaSettings->property_photos,
                'provider_work' => $this->mediaSettings->provider_work_photos,
                'place' => $this->mediaSettings->place_photos,
                'used_item' => $this->mediaSettings->used_item_photos,
                'request' => $this->mediaSettings->request_photos,
            ],
        ];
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
