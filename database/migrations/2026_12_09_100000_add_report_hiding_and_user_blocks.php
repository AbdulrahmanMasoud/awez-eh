<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2.9: requests and replies can be hidden (by enough reports, or by a moderator), residents
 * block one another, and a report names only what can be reported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table): void {
            $table->timestamp('hidden_at')->nullable();
        });

        Schema::table('request_replies', function (Blueprint $table): void {
            $table->timestamp('hidden_at')->nullable();
        });

        Schema::create('user_blocks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('blocked_id')->index()->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['blocker_id', 'blocked_id']);
        });

        DB::statement('alter table user_blocks add constraint user_blocks_not_self_check check (blocker_id <> blocked_id)');
        DB::statement("alter table reports add constraint reports_reportable_type_check check (reportable_type in ('property', 'provider', 'place', 'used_item', 'request', 'request_reply', 'message', 'review', 'user'))");
        // The queue reads the open reports of one item, and counts them.
        DB::statement("create index reports_open_by_item_index on reports (reportable_type, reportable_id) where status = 'open'");
    }

    public function down(): void
    {
        DB::statement('drop index reports_open_by_item_index');
        DB::statement('alter table reports drop constraint reports_reportable_type_check');
        Schema::dropIfExists('user_blocks');

        Schema::table('request_replies', function (Blueprint $table): void {
            $table->dropColumn('hidden_at');
        });

        Schema::table('requests', function (Blueprint $table): void {
            $table->dropColumn('hidden_at');
        });
    }
};
