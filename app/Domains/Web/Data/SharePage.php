<?php

declare(strict_types=1);

namespace App\Domains\Web\Data;

use App\Domains\Web\Enums\ShareKind;
use Spatie\LaravelData\Data;

/**
 * Everything a share page and a share link say about one published listing. Built from public
 * fields only: of a brokered property it carries the platform's name and nothing of the owner
 * (invariant 2).
 */
final class SharePage extends Data
{
    /**
     * @param  string|null  $headline  The price, the trades or the category: the line under the title.
     * @param  string  $summary  The description in one line, for link previews.
     * @param  string|null  $by  Who offers it, when the page says so ("بوساطة عاوز إيه").
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<array{url: string, width: int|null, height: int|null}>  $photos
     * @param  string  $imageUrl  The 1200×630 JPEG of link previews.
     * @param  string  $text  The ready message for WhatsApp, ending with the link.
     */
    public function __construct(
        public readonly ShareKind $kind,
        public readonly string $id,
        public readonly string $title,
        public readonly ?string $headline,
        public readonly ?string $district,
        public readonly string $description,
        public readonly string $summary,
        public readonly ?string $by,
        public readonly array $facts,
        public readonly array $photos,
        public readonly string $imageUrl,
        public readonly string $url,
        public readonly string $appUrl,
        public readonly string $text,
    ) {}
}
