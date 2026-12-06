<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * pg_trgm prices the functions behind its strict word similarity operators (`<<%`, `%>>`) at
     * cost 1 a row, as if comparing two texts were free. The planner then prefers reading every
     * row to using the GIN trigram index, which is slower by an order of magnitude (DECISIONS 39,
     * the owner's decision). At 100, PostgreSQL's own cost for a function of that weight, it uses
     * the index. The extension's owner runs this: we host PostgreSQL ourselves.
     */
    private const array FUNCTIONS = [
        'strict_word_similarity_op(text, text)',
        'strict_word_similarity_commutator_op(text, text)',
    ];

    private const int REAL_COST = 100;

    private const int EXTENSION_COST = 1;

    public function up(): void
    {
        foreach (self::FUNCTIONS as $function) {
            DB::statement("alter function {$function} cost ".self::REAL_COST);
        }
    }

    public function down(): void
    {
        foreach (self::FUNCTIONS as $function) {
            DB::statement("alter function {$function} cost ".self::EXTENSION_COST);
        }
    }
};
