<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Search\Actions\RefillSearchText;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Recomputes the text search compares for every searchable row. Needed once after the rule of
 * the text changes (DECISIONS 39); safe to run again at any time.
 */
#[Signature('awez:refill-search-text')]
#[Description('Recompute search_text for every searchable row (safe to run again)')]
final class RefillSearchTextCommand extends Command
{
    public function handle(RefillSearchText $refillSearchText): int
    {
        foreach ($refillSearchText->handle() as $model => $counts) {
            $this->components->twoColumnDetail(class_basename($model), sprintf('%d rows, %d changed', $counts['rows'], $counts['changed']));
        }

        return self::SUCCESS;
    }
}
