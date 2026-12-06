<?php

declare(strict_types=1);

use App\Domains\Media\Jobs\DeleteExpiredUploads;
use App\Domains\Moderation\Jobs\DeleteDecidedDocuments;
use App\Domains\Search\Jobs\PruneSearchedTerms;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new DeleteExpiredUploads)->hourly();

// The images of national IDs and the proof of claims of places go 30 days after their decision
// (DECISIONS 122 and 130).
Schedule::job(new DeleteDecidedDocuments)->dailyAt('03:30');

// What people searched for is kept 180 days (step 2.6).
Schedule::job(new PruneSearchedTerms)->dailyAt('03:45');
