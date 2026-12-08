<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Launch switches (step 4.5): signing in with a phone number reuses phone_verifications, so its
 * codes, expiry, attempts and rate limits are the confirmation's. A sign-in has no account until
 * it succeeds; the `static_code` driver keeps no code of its own (the panel's is the code); a
 * WhatsApp sign-in hands its token out once. Demo accounts are marked, so the panel can say they
 * are there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_verifications', function (Blueprint $table): void {
            $table->uuid('user_id')->nullable()->change();
            $table->string('code_hash')->nullable()->change();
            $table->string('purpose', 16)->default('confirm');
            // When the token of a WhatsApp sign-in was handed out: once only.
            $table->timestamp('signed_in_at')->nullable();
        });

        DB::statement('alter table phone_verifications drop constraint phone_verifications_driver_check');
        DB::statement("alter table phone_verifications add constraint phone_verifications_driver_check check (driver in ('log', 'whatsapp_inbound', 'static_code'))");
        DB::statement("alter table phone_verifications add constraint phone_verifications_purpose_check check (purpose in ('confirm', 'sign_in'))");
        // A confirmation belongs to its account from the start; a sign-in names its number.
        DB::statement("alter table phone_verifications add constraint phone_verifications_owner_check check (purpose = 'sign_in' or user_id is not null)");
        DB::statement("alter table phone_verifications add constraint phone_verifications_sign_in_phone_check check (purpose = 'confirm' or phone is not null)");
        // Only the static code keeps no code of its own.
        DB::statement("alter table phone_verifications add constraint phone_verifications_code_check check (code_hash is not null or driver = 'static_code')");

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_demo')->default(false);
        });

        // The panel asks "is there any demo account?" on every page.
        DB::statement('create index users_is_demo_index on users (id) where is_demo');
    }

    public function down(): void
    {
        DB::statement('drop index users_is_demo_index');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_demo');
        });

        // Rows the old table cannot hold.
        DB::table('phone_verifications')->where('purpose', 'sign_in')->orWhere('driver', 'static_code')->delete();

        foreach (['code', 'sign_in_phone', 'owner', 'purpose', 'driver'] as $constraint) {
            DB::statement("alter table phone_verifications drop constraint phone_verifications_{$constraint}_check");
        }

        DB::statement("alter table phone_verifications add constraint phone_verifications_driver_check check (driver in ('log', 'whatsapp_inbound'))");

        Schema::table('phone_verifications', function (Blueprint $table): void {
            $table->dropColumn(['purpose', 'signed_in_at']);
            $table->string('code_hash')->nullable(false)->change();
            $table->uuid('user_id')->nullable(false)->change();
        });
    }
};
