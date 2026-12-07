<?php

declare(strict_types=1);

namespace App\Domains\Web\Data;

use App\Domains\Web\Enums\IndexSection;
use Spatie\LaravelData\Data;

/**
 * One page of a public index: the published listings of a section, in the whole city or one
 * district, newest first.
 */
final class IndexPage extends Data
{
    /**
     * @param  list<array{title: string, headline: string|null, district: string|null, url: string, thumb: string|null}>  $items
     * @param  list<array{name: string, url: string, current: bool}>  $districts
     */
    public function __construct(
        public readonly IndexSection $section,
        public readonly string $title,
        public readonly string $description,
        public readonly string $url,
        public readonly int $page,
        public readonly array $items,
        public readonly array $districts,
        public readonly ?string $previousUrl,
        public readonly ?string $nextUrl,
    ) {}
}
