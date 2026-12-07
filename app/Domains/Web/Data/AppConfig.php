<?php

declare(strict_types=1);

namespace App\Domains\Web\Data;

use Spatie\LaravelData\Data;

/**
 * What the app needs before its first screen (GET /api/v1/app/config).
 */
final class AppConfig extends Data
{
    /**
     * @param  string  $phoneConfirmation  `code` or `whatsapp`: what POST me/phone will answer.
     * @param  array{id: string, slug: string, name_ar: string, name_en: string, center: array{lat: float, lng: float}|null}|null  $city
     * @param  array<string, bool>  $features
     * @param  array{whatsapp: string, whatsapp_url: string}|null  $support
     */
    public function __construct(
        public readonly string $minimumAppVersion,
        public readonly string $phoneConfirmation,
        public readonly ?array $city,
        public readonly array $features,
        public readonly ?array $support,
        public readonly string $appUrl,
    ) {}
}
