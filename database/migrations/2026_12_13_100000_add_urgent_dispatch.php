<?php

declare(strict_types=1);

use App\Support\Database\AppendOnly;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Steps 4.2 and 3.3: "a craftsman in 30 minutes". An available craftsman says where they are now,
 * apart from their profile's own location. An urgent booking starts with a trade and no craftsman,
 * and each craftsman asked about it is a row of `urgent_dispatches`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            // Where the craftsman is now, while available: never shown, only the distance from it.
            $table->geography('current_location', subtype: 'point', srid: 4326)->nullable();
            $table->timestamp('current_location_at')->nullable();
            // When availability was turned on or last renewed: it ends a set time after.
            $table->timestamp('available_since')->nullable();

            $table->spatialIndex('current_location');
        });

        DB::statement('alter table providers add constraint providers_available_check check (not is_available or (current_location is not null and available_since is not null))');

        Schema::table('bookings', function (Blueprint $table): void {
            // The trade an urgent request asks for, before any craftsman takes it.
            $table->foreignUuid('trade_id')->nullable()->index()->constrained('trades')->restrictOnDelete();
            $table->uuid('bookable_id')->nullable()->change();
        });

        // Only an urgent visit nobody took yet has no craftsman, and it never goes past being asked for.
        DB::statement("alter table bookings add constraint bookings_unassigned_check check (bookable_id is not null or (is_urgent and kind = 'service_visit' and counterpart_id is null and trade_id is not null and status in ('requested', 'declined', 'cancelled_by_resident')))");
        // One urgent request waiting for a craftsman per resident.
        DB::statement("create unique index bookings_open_urgent_unique on bookings (resident_id) where is_urgent and bookable_id is null and status = 'requested'");
        DB::statement('create index bookings_urgent_index on bookings (created_at) where is_urgent');

        Schema::create('urgent_dispatches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('provider_id')->constrained()->restrictOnDelete();
            $table->smallInteger('round');
            // How far the craftsman was from the pin when asked, in metres.
            $table->integer('distance_m');
            $table->timestamp('notified_at');
            $table->timestamp('answered_at')->nullable();
            $table->enum('answer', ['offer', 'decline', 'timeout'])->nullable();
            $table->smallInteger('eta_minutes')->nullable();
            // Null on an offer: the price is said after inspection.
            $table->bigInteger('price')->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            // A craftsman is asked about a request once.
            $table->unique(['booking_id', 'provider_id']);
            $table->index(['provider_id', 'notified_at']);
            $table->index(['booking_id', 'round']);
        });

        DB::statement('alter table urgent_dispatches add constraint urgent_dispatches_round_check check (round >= 1)');
        DB::statement('alter table urgent_dispatches add constraint urgent_dispatches_answered_check check ((answer is null) = (answered_at is null))');
        DB::statement("alter table urgent_dispatches add constraint urgent_dispatches_offer_check check ((answer is not distinct from 'offer') = (eta_minutes is not null) and (price is null or answer = 'offer') and (accepted_at is null or answer = 'offer'))");
        DB::statement('alter table urgent_dispatches add constraint urgent_dispatches_currency_check check (price is null or currency is not null)');
    }

    public function down(): void
    {
        Schema::dropIfExists('urgent_dispatches');

        DB::statement('drop index bookings_urgent_index');
        DB::statement('drop index bookings_open_urgent_unique');
        DB::statement('alter table bookings drop constraint bookings_unassigned_check');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('trade_id');
        });

        // A request nobody took has no craftsman to go back to: it goes with the feature, and its
        // events with it, which the append-only triggers would refuse.
        AppendOnly::disable('booking_events');
        DB::statement('delete from booking_events where booking_id in (select id from bookings where bookable_id is null)');
        AppendOnly::enable('booking_events');
        DB::statement('delete from bookings where bookable_id is null');
        DB::statement('alter table bookings alter column bookable_id set not null');

        DB::statement('alter table providers drop constraint providers_available_check');

        Schema::table('providers', function (Blueprint $table): void {
            $table->dropSpatialIndex(['current_location']);
            $table->dropColumn(['current_location', 'current_location_at', 'available_since']);
        });
    }
};
