<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Web;

use App\Domains\Web\Data\AppConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Config;

/**
 * What the app needs at start. The same for everyone, so browsers may keep it a few minutes.
 *
 * @property AppConfig $resource
 */
final class AppConfigResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'minimum_app_version' => $this->resource->minimumAppVersion,
            'phone_confirmation' => $this->resource->phoneConfirmation,
            'city' => $this->resource->city,
            'features' => $this->resource->features,
            'support' => $this->resource->support,
            'app_url' => $this->resource->appUrl,
            'media' => $this->resource->media,
            'sign_in' => $this->resource->signIn,
            'push' => $this->resource->push,
        ];
    }

    #[\Override]
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'public, max-age='.Config::integer('awez.app.config_cache_seconds'));
    }
}
