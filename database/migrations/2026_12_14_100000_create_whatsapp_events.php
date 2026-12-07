<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phone confirmation on WhatsApp (step 4.3b): the messages our webhook receives, and a
 * confirmation that may start without a number (the sender's number is the one confirmed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_verifications', function (Blueprint $table): void {
            $table->string('phone')->nullable()->change();
        });

        // Only a WhatsApp confirmation may wait for its number.
        DB::statement("alter table phone_verifications add constraint phone_verifications_phone_check check (phone is not null or driver = 'whatsapp_inbound')");
        // The webhook finds an open confirmation by the code it received.
        DB::statement("create index phone_verifications_whatsapp_code_index on phone_verifications (code_hash) where driver = 'whatsapp_inbound' and confirmed_at is null");

        Schema::create('whatsapp_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // WhatsApp's id of the message: the same message delivered twice is stored once.
            $table->string('message_id')->unique();
            // The sender's WhatsApp id (their number in digits), as Meta sends it.
            $table->string('sender', 32);
            // The message as received. Deleted after 30 days.
            $table->jsonb('payload');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->enum('outcome', ['confirmed', 'code_unknown', 'sender_mismatch', 'phone_taken', 'too_many_attempts', 'unsupported_number', 'other'])->nullable();
            // Set before the reply is sent, so a second run of the job sends nothing.
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            // Wrong codes and automatic replies are counted per sender in a window.
            $table->index(['sender', 'received_at']);
            // The daily cleanup, and the sweep for events whose job never ran.
            $table->index('received_at');
        });

        DB::statement('alter table whatsapp_events add constraint whatsapp_events_processed_check check ((processed_at is null) = (outcome is null))');
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_events');

        DB::statement('drop index phone_verifications_whatsapp_code_index');
        DB::statement('alter table phone_verifications drop constraint phone_verifications_phone_check');
        // A confirmation that never learned its number cannot keep the old rule.
        DB::table('phone_verifications')->whereNull('phone')->delete();

        Schema::table('phone_verifications', function (Blueprint $table): void {
            $table->string('phone')->nullable(false)->change();
        });
    }
};
