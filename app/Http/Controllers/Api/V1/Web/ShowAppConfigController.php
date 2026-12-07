<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Web;

use App\Domains\Web\Actions\ShowAppConfig;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Web\AppConfigResource;

/**
 * @group App
 */
final class ShowAppConfigController extends Controller
{
    /**
     * The app's configuration
     *
     * What the app asks before its first screen: the oldest version still supported (an older
     * app shows "update"), how a phone number is confirmed here (`code` or `whatsapp`), the
     * city, the feature switches (a feature that is off is also refused by the API), the support
     * WhatsApp number (null when there is none) and the app's own address. Cached: ask once per
     * app start.
     *
     * @unauthenticated
     *
     * @response {"data": {"minimum_app_version": "1.0.0", "phone_confirmation": "whatsapp", "city": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c00", "slug": "sadat-city", "name_ar": "مدينة السادات", "name_en": "Sadat City", "center": {"lat": 30.3625, "lng": 30.5333}}, "features": {"urgent": true}, "support": {"whatsapp": "+201000000001", "whatsapp_url": "https://wa.me/201000000001"}, "app_url": "https://app.awezeh.com"}}
     */
    public function __invoke(ShowAppConfig $showAppConfig): AppConfigResource
    {
        return new AppConfigResource($showAppConfig->handle());
    }
}
