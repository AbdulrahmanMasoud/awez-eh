<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Puts back what a database restored from a backup has lost. `pg_dump` does not carry a change
 * made to a function an extension owns, so the real cost of pg_trgm's strict word similarity
 * operators (the migration `price_trigram_word_operators`, DECISIONS 39) is gone after a
 * restore, and search stops using its trigram indexes. The release step runs this on every
 * deploy; it changes nothing when the cost is already right.
 */
#[Signature('awez:tune-database')]
#[Description('Set again the function costs a restored database loses (safe to run again)')]
final class TuneDatabaseCommand extends Command
{
    public const array FUNCTIONS = [
        'strict_word_similarity_op(text, text)',
        'strict_word_similarity_commutator_op(text, text)',
    ];

    public const int REAL_COST = 100;

    public function handle(): int
    {
        foreach (self::FUNCTIONS as $function) {
            DB::statement("alter function {$function} cost ".self::REAL_COST);
        }

        $this->components->info('The trigram word operators are priced at '.self::REAL_COST.'.');

        return self::SUCCESS;
    }
}
