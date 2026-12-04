<?php

declare(strict_types=1);

use App\Domains\Media\Jobs\DeleteExpiredUploads;
use App\Domains\Services\Jobs\DeleteDecidedVerificationDocuments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new DeleteExpiredUploads)->hourly();

// The images of national IDs go 30 days after a verification is decided (DECISIONS 122).
Schedule::job(new DeleteDecidedVerificationDocuments)->dailyAt('03:30');
