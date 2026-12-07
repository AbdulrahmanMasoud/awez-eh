<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 3.2: reviews and badges. A review remembers that it was edited; a booking remembers when
 * it was completed, which opens the days a review may be written in; a craftsman keeps the
 * badges they earned and the median time they take to answer, refreshed by RefreshProviderBadges.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->timestamp('edited_at')->nullable();
        });

        // A craftsman's public reviews, newest first.
        DB::statement('create index reviews_visible_index on reviews (reviewable_type, reviewable_id, created_at desc, id desc) where is_hidden = false');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->timestamp('completed_at')->nullable();
        });

        DB::statement("update bookings set completed_at = (select max(created_at) from booking_events where booking_events.booking_id = bookings.id and booking_events.to_status = 'completed') where status = 'completed'");
        DB::statement("alter table bookings add constraint bookings_completed_at_check check ((status = 'completed') = (completed_at is not null))");

        Schema::table('providers', function (Blueprint $table): void {
            // The earned badges by name (`quick_reply`, `many_jobs`, `top_rated`); verified is its own column.
            $table->jsonb('badges')->default('[]');
            $table->integer('answer_seconds_median')->nullable();
        });

        DB::statement('create index providers_badges_index on providers using gin (badges)');
    }

    public function down(): void
    {
        DB::statement('drop index providers_badges_index');

        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn(['badges', 'answer_seconds_median']);
        });

        DB::statement('alter table bookings drop constraint bookings_completed_at_check');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('completed_at');
        });

        DB::statement('drop index reviews_visible_index');

        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropColumn('edited_at');
        });
    }
};
