<?php

declare(strict_types=1);

use App\Domains\Web\Enums\IndexSection;
use App\Domains\Web\Enums\ShareKind;
use App\Http\Controllers\Web\ShowHomePageController;
use App\Http\Controllers\Web\ShowIndexPageController;
use App\Http\Controllers\Web\ShowRobotsController;
use App\Http\Controllers\Web\ShowSharePageController;
use App\Http\Controllers\Web\ShowSitemapController;
use App\Http\Middleware\ServePublicPage;
use Illuminate\Support\Facades\Route;

// The public pages (step 4.0). Outside the `web` group on purpose: no session and no cookie, so
// browsers, crawlers and a CDN may keep them.
Route::middleware(ServePublicPage::class)->name('pages.')->group(function (): void {
    Route::get('/', ShowHomePageController::class)->name('home');
    Route::get('sitemap.xml', ShowSitemapController::class)->name('sitemap');
    Route::get('robots.txt', ShowRobotsController::class)->name('robots');

    Route::get('{kind}/{id}', ShowSharePageController::class)->whereIn('kind', ShareKind::prefixes())->name('share');
    Route::get('{section}/{district?}', ShowIndexPageController::class)->whereIn('section', IndexSection::slugs())->name('index');
});
