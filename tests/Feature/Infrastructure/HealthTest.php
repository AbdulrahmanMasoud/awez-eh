<?php

declare(strict_types=1);

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

it('answers the health check', function (): void {
    $this->get('/up')->assertOk();
});

it('names the commit the image was built from, and is never cached', function (): void {
    config(['awez.release.revision' => '1a2b3c4']);

    $this->get('/up')
        ->assertOk()
        ->assertHeader('X-Revision', '1a2b3c4')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertContent('ok');
});

it('answers without a revision in a local build, reads no database and sets no cookie', function (): void {
    Event::fake([DiagnosingHealth::class]);
    DB::enableQueryLog();

    $response = $this->get('/up')->assertOk()->assertHeader('X-Revision', '');

    expect(DB::getQueryLog())->toBe([])
        ->and($response->headers->getCookies())->toBe([]);
    Event::assertDispatched(DiagnosingHealth::class);
});
