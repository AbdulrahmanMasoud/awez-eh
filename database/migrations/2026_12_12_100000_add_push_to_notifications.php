<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            // Set once, by the job that sends the push: the same notification is never pushed twice.
            $table->timestamp('pushed_at')->nullable();
            // GET /me/notifications: an account's notifications, newest first.
            $table->index(['notifiable_type', 'notifiable_id', 'created_at', 'id'], 'notifications_feed_index');
        });

        // The PWA receives web push through the same service.
        DB::statement('alter table device_tokens drop constraint device_tokens_platform_check');
        DB::statement("alter table device_tokens add constraint device_tokens_platform_check check (platform in ('ios', 'android', 'web'))");

        // A row is a group whose push the account muted.
        Schema::create('notification_mutes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->enum('group', ['listings', 'requests', 'bookings', 'reviews', 'account']);
            $table->timestamps();

            $table->unique(['user_id', 'group']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_mutes');

        DB::statement("delete from device_tokens where platform = 'web'");
        DB::statement('alter table device_tokens drop constraint device_tokens_platform_check');
        DB::statement("alter table device_tokens add constraint device_tokens_platform_check check (platform in ('ios', 'android'))");

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_feed_index');
            $table->dropColumn('pushed_at');
        });
    }
};
