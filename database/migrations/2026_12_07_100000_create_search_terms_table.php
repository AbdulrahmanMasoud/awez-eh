<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What residents searched for, counted per term, area and day. No account and no address:
     * the table cannot say who searched.
     */
    public function up(): void
    {
        Schema::create('search_terms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Normalized, as it was compared.
            $table->string('term', 100);
            $table->enum('area', ['all', 'properties', 'providers', 'places', 'used_items']);
            // What the day's last search of the term found.
            $table->integer('results_count');
            // A UTC date (invariant 4).
            $table->date('searched_on');
            $table->integer('count')->default(1);
            $table->timestamps();

            $table->unique(['searched_on', 'area', 'term']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_terms');
    }
};
