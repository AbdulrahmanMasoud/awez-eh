<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The public list filters and sorts published used items only, so its indexes are partial:
     * small, and each one answers a sort or a filter of GET /api/v1/used-items. Each ends on the
     * id, the order of "newest", so a filtered page is read from its index in order. The district
     * and the location have their own indexes since step 1.3a.
     *
     * @var array<string, string>
     */
    private const array PUBLIC_INDEXES = [
        'used_items_published_newest_index' => 'id',
        'used_items_published_price_index' => 'price, id',
        'used_items_published_category_index' => 'category, id',
        'used_items_published_condition_index' => 'condition, id',
        'used_items_published_negotiable_index' => 'negotiable, id',
    ];

    public function up(): void
    {
        foreach (self::PUBLIC_INDEXES as $name => $columns) {
            DB::statement("create index {$name} on used_items ({$columns}) where status = 'published'");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PUBLIC_INDEXES) as $name) {
            DB::statement("drop index {$name}");
        }
    }
};
