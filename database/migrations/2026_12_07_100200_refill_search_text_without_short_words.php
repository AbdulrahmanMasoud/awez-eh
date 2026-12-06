<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * `search_text` no longer holds words under three letters or punctuation, and craftsmen and
     * places are found by their trades, categories and items (DECISIONS 39 and step 2.6): the
     * rows written before are recomputed. Row by row in chunks, so it can be run again and
     * resumed (`awez:refill-search-text`).
     */
    public function up(): void
    {
        Artisan::call('awez:refill-search-text');
    }

    /**
     * Nothing to restore: the earlier text was the same words plus the short ones, and the
     * earlier code writes it again whenever a row is saved. Search works with either form.
     */
    public function down(): void {}
};
