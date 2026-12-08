<?php

declare(strict_types=1);

use App\Console\Commands\LoadDemoCommand;
use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use Database\Seeders\ReferenceDataSeeder;

beforeEach(function (): void {
    $this->seed(ReferenceDataSeeder::class);
});

it('refuses production unless AWEZ_ALLOW_DEMO_CONTENT is on', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config(['awez.demo.allow_in_production' => false]);

    $this->artisan('awez:demo:load')
        ->expectsOutputToContain('AWEZ_ALLOW_DEMO_CONTENT')
        ->assertFailed();

    expect(Property::query()->count())->toBe(0);
});

it('refuses production without the typed confirmation', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config(['awez.demo.allow_in_production' => true]);

    $this->artisan('awez:demo:load')
        ->expectsQuestion(LoadDemoCommand::QUESTION, 'yes')
        ->assertFailed();

    expect(User::query()->where('is_demo', true)->count())->toBe(0);
});

it('loads the demo city in production when allowed and confirmed: marked, with no phone numbers and no demo admin', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config(['awez.demo.allow_in_production' => true, 'awez.demo.photos' => false]);

    $this->artisan('awez:demo:load')
        ->expectsQuestion(LoadDemoCommand::QUESTION, LoadDemoCommand::CONFIRMATION)
        ->assertSuccessful();

    $people = User::query()->whereDoesntHave('roles')->get();

    expect(Property::query()->count())->toBeGreaterThan(0)
        ->and($people)->not->toBeEmpty()
        ->and($people->every(fn (User $user): bool => $user->is_demo))->toBeTrue()
        ->and(User::query()->whereNotNull('phone')->count())->toBe(0)
        ->and(Place::query()->whereNotNull('phone')->orWhereNotNull('whatsapp')->count())->toBe(0)
        ->and(User::query()->where('email', 'admin@awez.test')->exists())->toBeFalse();
});

it('refuses a database that already has listings', function (): void {
    Property::factory()->create();

    $this->artisan('awez:demo:load')
        ->expectsOutputToContain('already has listings')
        ->assertFailed();
});
