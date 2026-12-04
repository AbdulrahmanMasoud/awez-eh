<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The public list reads published places only, so its indexes are partial: one per sort of
     * GET /api/v1/places that an index can answer (DECISIONS 128).
     *
     * @var array<string, string>
     */
    private const array PUBLIC_PLACE_INDEXES = [
        'places_published_newest_index' => 'id',
        'places_published_name_index' => 'name, id',
    ];

    public function up(): void
    {
        // A resident says an unowned place is theirs, with a note and proof (private images on
        // the claim). A moderator decides; approving gives the place its owner.
        Schema::create('place_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('place_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->index()->constrained()->cascadeOnDelete();
            $table->text('note');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignUuid('decided_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // One open claim per place and account.
        DB::statement("create unique index place_claims_open_unique on place_claims (place_id, user_id) where status = 'pending'");
        // The proof is deleted 30 days after a decision: the job finds decided claims by date.
        DB::statement('create index place_claims_decided_at_index on place_claims (decided_at) where decided_at is not null');

        // The heading an item sits under on a menu or a shelf ("مشروبات"), if the owner groups them.
        Schema::table('place_items', function (Blueprint $table): void {
            $table->string('section')->nullable();
        });

        foreach (self::PUBLIC_PLACE_INDEXES as $name => $columns) {
            DB::statement("create index {$name} on places ({$columns}) where status = 'published'");
        }

        // "Has an offer now" reads offers by their window.
        Schema::table('place_offers', function (Blueprint $table): void {
            $table->index(['ends_at', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('place_offers', function (Blueprint $table): void {
            $table->dropIndex(['ends_at', 'starts_at']);
        });

        foreach (array_keys(self::PUBLIC_PLACE_INDEXES) as $name) {
            DB::statement("drop index {$name}");
        }

        Schema::table('place_items', function (Blueprint $table): void {
            $table->dropColumn('section');
        });

        Schema::dropIfExists('place_claims');
    }
};
