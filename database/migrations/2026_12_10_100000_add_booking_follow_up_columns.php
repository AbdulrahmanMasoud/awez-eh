<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 3.1: what following a booking needs. An event says what kind of step it is (a status
 * change or a new time), in which role its actor acted, and for a new time the old and the new
 * one. A booking may come from a reply to a request, and a viewing whose time passed is marked
 * as waiting for its outcome. Two indexes serve "my bookings" and "bookings to me".
 */
return new class extends Migration
{
    public function up(): void
    {
        // The trigger refuses UPDATE, and adding a column with a default rewrites no row through it.
        Schema::table('booking_events', function (Blueprint $table): void {
            $table->string('kind', 20)->default('status');
            $table->string('actor_role', 20)->default('system');
            $table->timestamp('old_scheduled_at')->nullable();
            $table->timestamp('new_scheduled_at')->nullable();
        });

        DB::statement("alter table booking_events add constraint booking_events_kind_check check (kind in ('status', 'rescheduled'))");
        DB::statement("alter table booking_events add constraint booking_events_actor_role_check check (actor_role in ('resident', 'counterpart', 'platform', 'system'))");
        DB::statement("alter table booking_events add constraint booking_events_reschedule_check check ((kind = 'rescheduled') = (new_scheduled_at is not null) and (old_scheduled_at is null) = (new_scheduled_at is null))");

        Schema::table('bookings', function (Blueprint $table): void {
            // The reply the resident accepted, when the booking comes from a request.
            $table->foreignUuid('request_reply_id')->nullable()->index()->constrained('request_replies')->nullOnDelete();
            // A confirmed viewing whose time passed a day ago: the panel asks what happened.
            $table->timestamp('outcome_due_at')->nullable();

            $table->index(['resident_id', 'status', 'id']);
            $table->index(['counterpart_id', 'status', 'id']);
        });

        DB::statement('create index bookings_outcome_due_index on bookings (outcome_due_at) where outcome_due_at is not null');
    }

    public function down(): void
    {
        DB::statement('drop index bookings_outcome_due_index');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['resident_id', 'status', 'id']);
            $table->dropIndex(['counterpart_id', 'status', 'id']);
            $table->dropConstrainedForeignId('request_reply_id');
            $table->dropColumn('outcome_due_at');
        });

        DB::statement('alter table booking_events drop constraint booking_events_reschedule_check');
        DB::statement('alter table booking_events drop constraint booking_events_actor_role_check');
        DB::statement('alter table booking_events drop constraint booking_events_kind_check');

        // Dropping a column is not an UPDATE or a DELETE: the append-only trigger stays as it is.
        Schema::table('booking_events', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'actor_role', 'old_scheduled_at', 'new_scheduled_at']);
        });
    }
};
