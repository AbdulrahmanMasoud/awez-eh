<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The public list reads published profiles only, so its indexes are partial: each answers a
     * sort of GET /api/v1/providers (DECISIONS 121). The rating index holds the Bayesian average
     * as config('awez.services.rating') defines it (5 reviews of 4 stars before any real one):
     * changing those constants needs a migration that rebuilds this index, and a test compares
     * the two.
     *
     * @var array<string, string>
     */
    private const array PUBLIC_PROVIDER_INDEXES = [
        'providers_published_newest_index' => 'id',
        'providers_published_jobs_done_index' => 'jobs_done, id',
        'providers_published_rating_index' => '(((rating_sum + 20)::numeric / (rating_count + 5))), id',
    ];

    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            // The verified badge's request and its decision, apart from the profile's moderation.
            $table->timestamp('verification_requested_at')->nullable();
            $table->timestamp('verification_decided_at')->nullable();
            $table->foreignUuid('verification_decided_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->text('verification_rejection_reason')->nullable();
        });

        // A craftsman reaches from 1 to 30 km around where they work from.
        DB::statement('alter table providers add constraint providers_service_radius_check check (service_radius_m between 1000 and 30000)');

        foreach (self::PUBLIC_PROVIDER_INDEXES as $name => $columns) {
            DB::statement("create index {$name} on providers ({$columns}) where status = 'published'");
        }

        // The ID images are deleted 30 days after a decision: the job finds decided requests by date.
        DB::statement('create index providers_verification_decided_at_index on providers (verification_decided_at) where verification_decided_at is not null');
    }

    public function down(): void
    {
        DB::statement('drop index providers_verification_decided_at_index');

        foreach (array_keys(self::PUBLIC_PROVIDER_INDEXES) as $name) {
            DB::statement("drop index {$name}");
        }

        DB::statement('alter table providers drop constraint providers_service_radius_check');

        Schema::table('providers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('verification_decided_by');
            $table->dropColumn(['verification_requested_at', 'verification_decided_at', 'verification_rejection_reason']);
        });
    }
};
