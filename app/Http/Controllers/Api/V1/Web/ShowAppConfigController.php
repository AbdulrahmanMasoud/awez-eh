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
     * WhatsApp number (null when there is none), the app's own address, and `media`: the photo
     * limits an admin sets, so the app can refuse a file or a photo too many before it uploads
     * (`max_file_size_mb` per file, `photos` the most photos of a property, a craftsman's work, a
     * place, a used item, and a request or an urgent visit). The API still enforces them.
     * `sign_in` says which ways to sign in are on (show only those buttons: a method that is off
     * answers `sign_in_method_disabled`), and `push` whether notifications are sent to phones
     * (false: do not ask for notification permission; they still appear in the app's list).
     * Cached: ask once per app start.
     *
     * @unauthenticated
     *
     * @response {"data": {"minimum_app_version": "1.0.0", "phone_confirmation": "whatsapp", "city": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c00", "slug": "sadat-city", "name_ar": "مدينة السادات", "name_en": "Sadat City", "center": {"lat": 30.3625, "lng": 30.5333}}, "features": {"urgent": true}, "support": {"whatsapp": "+201000000001", "whatsapp_url": "https://wa.me/201000000001"}, "app_url": "https://app.awezeh.com", "media": {"max_file_size_mb": 10, "photos": {"property": 20, "provider_work": 30, "place": 20, "used_item": 10, "request": 3}}, "sign_in": {"google": true, "apple": false, "phone": true}, "push": true}}
     */
    public function __invoke(ShowAppConfig $showAppConfig): AppConfigResource
    {
        return new AppConfigResource($showAppConfig->handle());
    }
}
