<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * The font faces of the public pages: Readex Pro in two weights, from the theme build's own
 * files (no font CDN, DECISIONS 96). Vite's helper prints every weight and preloads ten files,
 * which is more than a light page should carry, so the faces are picked from the build's font
 * manifest here. With no build (a test, a fresh checkout) there are none and the page falls back
 * to the system's font.
 */
final class PublicPageFonts
{
    private const string FAMILY = 'readex-pro';

    private const array WEIGHTS = [400, 600];

    public static function css(): string
    {
        $manifest = public_path('build/fonts-manifest.json');

        if (! File::exists($manifest)) {
            return '';
        }

        return Cache::rememberForever('web:page-fonts:'.File::lastModified($manifest), fn (): string => self::pick(File::get($manifest)));
    }

    private static function pick(string $json): string
    {
        $styles = data_get(json_decode($json, true), 'style.familyStyles.'.self::FAMILY);

        if (! is_string($styles) || preg_match_all('/@font-face\s*\{[^}]*\}/', $styles, $faces) === false) {
            return '';
        }

        $kept = array_filter($faces[0], function (string $face): bool {
            $weight = preg_match('/font-weight:\s*(\d+)/', $face, $found) === 1 ? (int) $found[1] : 0;

            return in_array($weight, self::WEIGHTS, true) && str_contains($face, 'format("woff2")');
        });

        return (string) preg_replace('/\s+/', ' ', implode('', $kept));
    }
}
