<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every distinct word of every `search_text`. A search compares what was typed with these
     * few thousand words, not with every row's text, then finds the rows by the words they hold
     * (DECISIONS: step 2.6). The trigram index finds the words like a typed one.
     */
    public function up(): void
    {
        Schema::create('search_words', function (Blueprint $table): void {
            $table->text('word')->primary();
            // When the word was first met: the refill forgets only words older than its own run.
            $table->timestamp('created_at')->useCurrent();

            $table->index([new Expression('word gin_trgm_ops')], 'search_words_word_trgm_index', 'gin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_words');
    }
};
