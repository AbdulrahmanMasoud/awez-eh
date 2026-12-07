<?php

declare(strict_types=1);

namespace App\Domains\Web\Support;

use App\Domains\Web\Enums\IndexSection;
use App\Domains\Web\Enums\ShareKind;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * The addresses of the public pages (on this server) and of the same things inside the PWA
 * (`config('awez.web.app_url')`, whose routes mirror the API's: `/properties/{id}`).
 */
final class ShareLinks
{
    /** The image of a page whose listing has no photo yet. */
    public const string DEFAULT_IMAGE = 'share-default.jpg';

    public const int IMAGE_WIDTH = 1200;

    public const int IMAGE_HEIGHT = 630;

    public static function page(ShareKind $kind, string $id): string
    {
        return URL::to("/{$kind->value}/{$id}");
    }

    public static function inApp(ShareKind $kind, string $id): string
    {
        return self::app().'/'.$kind->resource().'/'.$id;
    }

    public static function app(): string
    {
        return rtrim(Config::string('awez.web.app_url'), '/');
    }

    public static function index(IndexSection $section, ?string $districtSlug = null, int $page = 1): string
    {
        $path = '/'.$section->value.($districtSlug === null ? '' : '/'.$districtSlug);

        return URL::to($path).($page > 1 ? '?page='.$page : '');
    }

    public static function home(): string
    {
        return URL::to('/');
    }

    public static function sitemap(): string
    {
        return URL::to('/sitemap.xml');
    }

    public static function defaultImage(): string
    {
        return URL::to('/'.self::DEFAULT_IMAGE);
    }
}
