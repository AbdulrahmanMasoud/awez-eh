<?php

declare(strict_types=1);

namespace App\Domains\Search\Support;

use App\Domains\Search\Enums\SuggestionType;

/**
 * A name search can offer before any content: a trade, a category of places, a district, or a
 * published place or craftsman. `words` are the words it is matched by, normalized.
 */
final readonly class ReferenceName
{
    /**
     * @param  array<string, mixed>  $fields  What the API shows of it.
     * @param  list<string>  $words
     */
    public function __construct(
        public SuggestionType $type,
        public ?string $id,
        public string $nameAr,
        public string $nameEn,
        public array $fields,
        public array $words,
    ) {}

    public function name(string $locale): string
    {
        return $locale === 'en' ? $this->nameEn : $this->nameAr;
    }
}
