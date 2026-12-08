<?php

declare(strict_types=1);

use App\Domains\Identity\Settings\SignInSettings;
use Illuminate\Support\Facades\DB;

/** A production with nothing but the minimum: no Google ids, no WhatsApp, no Firebase. */
beforeEach(function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config([
        'app.debug' => false,
        'app.url' => 'https://api.awez.test',
        'awez.sign_in.fake' => false,
        'awez.sign_in.google.client_ids' => [],
        'awez.sign_in.apple.client_ids' => [],
        'awez.phone_verification.driver' => 'settings',
        'awez.push.driver' => 'none',
        'awez.push.firebase_credentials' => null,
        'awez.whatsapp.number' => null,
        'awez.whatsapp.app_secret' => null,
        'awez.whatsapp.verify_token' => null,
        'awez.media.disk' => 'public',
        'awez.media.private_disk' => 'local',
    ]);
});

it('lets the minimum start while the panel has Google and Apple off and the static code on', function (): void {
    SignInSettings::fake(['google' => false, 'apple' => false, 'phone' => true, 'confirmation' => 'static_code']);

    $this->artisan('awez:check-production')
        ->expectsOutputToContain('nothing to fix')
        ->assertSuccessful();
});

it('asks for Google\'s ids while Google is on', function (): void {
    SignInSettings::fake(['google' => true, 'apple' => false, 'phone' => true, 'confirmation' => 'static_code']);

    $this->artisan('awez:check-production')
        ->expectsOutputToContain('AWEZ_GOOGLE_CLIENT_IDS')
        ->assertFailed();
});

it('checks the first values while the settings are not in the database yet', function (): void {
    DB::table('settings')->where('group', 'sign_in')->delete();
    $this->app->forgetInstance(SignInSettings::class);

    $this->artisan('awez:check-production')
        ->expectsOutputToContain('first values')
        ->expectsOutputToContain('nothing to fix')
        ->assertSuccessful();
});
