<?php

declare(strict_types=1);

use App\Domains\Bookings\Jobs\DeclineStaleBookings;
use App\Domains\Bookings\Jobs\FlagOverdueViewings;
use App\Domains\Bookings\Jobs\SweepUrgent;
use App\Domains\Identity\Jobs\EndStaticCode;
use App\Domains\Identity\Jobs\SweepWhatsapp;
use App\Domains\Media\Jobs\DeleteExpiredUploads;
use App\Domains\Moderation\Jobs\DeleteDecidedDocuments;
use App\Domains\Requests\Jobs\ExpireRequests;
use App\Domains\Search\Jobs\PruneSearchedTerms;
use App\Domains\Services\Jobs\EndStaleAvailabilities;
use App\Domains\Services\Jobs\RefreshBadges;
use App\Domains\Web\Jobs\RefreshSitemap;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new DeleteExpiredUploads)->hourly();
// Open requests past their expiry are marked expired (step 2.7).
Schedule::job(new ExpireRequests)->hourly();

// Bookings nobody answered in time are declined, and viewings a day past their time are marked
// as waiting for an outcome (step 3.1).
Schedule::job(new DeclineStaleBookings)->everyFifteenMinutes();
Schedule::job(new FlagOverdueViewings)->hourly();

// Urgent requests ("a craftsman in 30 minutes", step 3.3): whatever a timed job missed is moved
// on each minute, and availability nobody renewed turns itself off (step 4.2).
Schedule::job(new SweepUrgent)->everyMinute();
// WhatsApp messages nobody read are queued again; those older than 30 days are deleted.
Schedule::job(new SweepWhatsapp)->everyTenMinutes();
// The static code turns itself off at its end date (step 4.5).
Schedule::job(new EndStaticCode)->everyFiveMinutes();
Schedule::job(new EndStaleAvailabilities)->everyTenMinutes();

// The craftsmen's earned badges are worked out again every night (step 3.2).
Schedule::job(new RefreshBadges)->dailyAt('04:00');

// The images of national IDs and the proof of claims of places go 30 days after their decision
// (DECISIONS 122 and 130).
Schedule::job(new DeleteDecidedDocuments)->dailyAt('03:30');

// What people searched for is kept 180 days (step 2.6).
Schedule::job(new PruneSearchedTerms)->dailyAt('03:45');

// The search texts and the words search knows are put right once a week: whatever a missed
// hook left behind, and the words no row holds any more (step 2.6). It writes only what differs.
Schedule::command('awez:refill-search-text')->weeklyOn(0, '04:15');

// `sitemap.xml` is built again every hour (step 4.0); a request reads the last one from the cache.
Schedule::job(new RefreshSitemap)->hourly();

// The database is dumped to the backups disk every night, in production only (step 4.4): a
// developer's scheduler never fills a laptop with dumps.
Schedule::command('awez:backup-database')
    ->dailyAt(Config::string('awez.backups.at'))
    ->timezone(Config::string('awez.backups.timezone'))
    ->environments(['production']);
