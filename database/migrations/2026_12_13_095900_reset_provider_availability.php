<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Before craftsman mode (step 4.2) `providers.is_available` meant nothing and older rows hold
 * `true`. The next migration requires an available craftsman to have said where they are, so
 * nobody is available until they turn it on themselves. Dated before that migration on purpose:
 * it could not run on a database with such rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A database that already has craftsman mode holds real answers: leave them.
        if (Schema::hasColumn('providers', 'current_location')) {
            return;
        }

        DB::table('providers')->where('is_available', true)->update(['is_available' => false]);
    }

    public function down(): void
    {
        // The old values said nothing and are not kept.
    }
};
