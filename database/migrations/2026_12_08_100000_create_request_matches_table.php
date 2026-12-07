<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Step 2.7. Who a request was shown to (`request_matches`), one row per request and account,
     * so the feed and the counts are queries and a second run of the matching tells nobody
     * twice. One reply per account per request. When a request was closed. And the feed of open
     * requests as an area of search.
     */
    public function up(): void
    {
        Schema::create('request_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // Why the account was matched: its craftsman's profile, its place or its property.
            $table->enum('reason', ['provider', 'place', 'property']);
            $table->timestamp('matched_at');
            // Set before the notification is sent: a match is told once (invariant 7).
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'user_id']);
            // GET /requests/for-me: an account's matches, newest first.
            $table->index(['user_id', 'id']);
        });

        // Rows older than this step may hold two replies of one account to one request: the
        // newest stays.
        DB::statement(<<<'SQL'
            delete from request_replies older using request_replies newer
            where older.request_id = newer.request_id and older.user_id = newer.user_id and older.id < newer.id
            SQL);
        DB::statement('update requests set replies_count = (select count(*) from request_replies where request_replies.request_id = requests.id)');

        Schema::table('request_replies', function (Blueprint $table): void {
            $table->unique(['request_id', 'user_id']);
        });

        Schema::table('requests', function (Blueprint $table): void {
            $table->timestamp('closed_at')->nullable();
        });

        // The public feed (GET /requests/open) and the owner's list read newest first.
        DB::statement("create index requests_open_newest_index on requests (id) where status = 'open'");
        DB::statement('create index requests_user_newest_index on requests (user_id, id)');

        DB::statement('alter table search_terms drop constraint search_terms_area_check');
        DB::statement("alter table search_terms add constraint search_terms_area_check check (area::text = any (array['all'::character varying, 'properties'::character varying, 'providers'::character varying, 'places'::character varying, 'used_items'::character varying, 'requests'::character varying]::text[]))");
    }

    public function down(): void
    {
        DB::statement("delete from search_terms where area = 'requests'");
        DB::statement('alter table search_terms drop constraint search_terms_area_check');
        DB::statement("alter table search_terms add constraint search_terms_area_check check (area::text = any (array['all'::character varying, 'properties'::character varying, 'providers'::character varying, 'places'::character varying, 'used_items'::character varying]::text[]))");

        DB::statement('drop index requests_user_newest_index');
        DB::statement('drop index requests_open_newest_index');

        Schema::table('requests', function (Blueprint $table): void {
            $table->dropColumn('closed_at');
        });

        Schema::table('request_replies', function (Blueprint $table): void {
            $table->dropUnique(['request_id', 'user_id']);
        });

        Schema::dropIfExists('request_matches');
    }
};
