<?php

declare(strict_types=1);

namespace App\Domains\Media\Support;

use Illuminate\Support\Facades\Config;

/**
 * The two WebP sizes of every public photo; their widths are in config('awez.media.conversions').
 * Photos of what has a share page get a third file, the JPEG that link previews show.
 */
final class MediaConversions
{
    /** For lists. */
    public const string THUMB = 'thumb';

    /** For a listing's own page. */
    public const string LARGE = 'large';

    public const array ALL = [self::THUMB, self::LARGE];

    /**
     * For link previews (Open Graph): a 1200×630 JPEG, cropped. Facebook and WhatsApp do not
     * show WebP reliably. Not one of ALL: the app never waits for it.
     */
    public const string SHARE = 'share';

    public const int SHARE_WIDTH = 1200;

    public const int SHARE_HEIGHT = 630;

    public static function width(string $conversion): int
    {
        return Config::integer("awez.media.conversions.{$conversion}");
    }
}
