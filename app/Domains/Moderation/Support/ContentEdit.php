<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Support;

/**
 * What an owner's edit changed: the fields (columns, or names a domain gives to its lists, such as
 * `trades`), and whether its files changed at all and whether new ones came.
 */
final readonly class ContentEdit
{
    public bool $filesChanged;

    /**
     * @param  list<string>  $fields
     */
    public function __construct(
        public array $fields,
        bool $filesChanged = false,
        public bool $filesAdded = false,
    ) {
        // A new file is a change of files, whatever the caller counted.
        $this->filesChanged = $filesChanged || $filesAdded;
    }

    public function isEmpty(): bool
    {
        return $this->fields === [] && ! $this->filesChanged;
    }
}
