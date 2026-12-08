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
     * @param  array{max_file_size_mb: int, photos: array{property: int, provider_work: int, place: int, used_item: int, request: int}}  $media  The photo limits (MediaSettings), so the app refuses before it uploads.
     * @param  array{google: bool, apple: bool, phone: bool}  $signIn  The ways to sign in that are on (SignInSettings).
     * @param  bool  $push  False while nothing is sent (the `none` driver): the app does not ask for permission.
     */
    public function __construct(
        public readonly string $minimumAppVersion,
        public readonly string $phoneConfirmation,
        public readonly ?array $city,
        public readonly array $features,
        public readonly ?array $support,
        public readonly string $appUrl,
        public readonly array $media,
        public readonly array $signIn,
        public readonly bool $push,
    ) {}
}
