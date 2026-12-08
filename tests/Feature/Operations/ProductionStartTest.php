<?php

declare(strict_types=1);

use App\Console\Commands\TuneDatabaseCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * A production that is set up, as the environment of a real process: phpunit.xml's forced
 * values are development's.
 *
 * @return array<string, string>
 */
function productionEnvironment(): array
{
    return [
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'APP_URL' => 'https://api.awez.test',
        'AWEZ_SIGN_IN_FAKE' => 'false',
        // The process reads the sign-in settings of whatever database DB_DATABASE names, or their
        // first values where it has none (CI's parallel run migrates other databases): with both
        // providers' ids set it passes either way. What the settings turn on is checked with
        // `Settings::fake` in LaunchSwitchesCheckTest, which this process cannot do.
        'AWEZ_GOOGLE_CLIENT_IDS' => 'web.apps.googleusercontent.com',
        'AWEZ_APPLE_CLIENT_IDS' => 'eg.awez-eh.app',
        'AWEZ_PHONE_VERIFICATION_DRIVER' => '',
        'AWEZ_WHATSAPP_NUMBER' => '201000000000',
        'AWEZ_WHATSAPP_APP_SECRET' => 'app-secret',
        'AWEZ_WHATSAPP_VERIFY_TOKEN' => 'verify-token',
        'AWEZ_PUSH_DRIVER' => 'fcm',
        // Not an account: only its presence is checked.
        'FIREBASE_CREDENTIALS_BASE64' => base64_encode('{"project_id":"awez-test"}'),
        'FIREBASE_CREDENTIALS' => '',
        'MEDIA_DISK' => 'public',
        'MEDIA_PRIVATE_DISK' => 'local',
        'LOG_CHANNEL' => 'null',
    ];
}

it('does not check anything outside production', function (): void {
    $this->artisan('awez:check-production')
        ->expectsOutputToContain('Not production')
        ->assertSuccessful();
});

it('lets a production that is set up start', function (): void {
    $result = Process::path(base_path())->env(productionEnvironment())->run([PHP_BINARY, 'artisan', 'awez:check-production']);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($result->output())->toContain('nothing to fix');
});

it('refuses a production start and names what to change', function (array $environment, string $named): void {
    $result = Process::path(base_path())->env([...productionEnvironment(), ...$environment])->run([PHP_BINARY, 'artisan', 'awez:check-production']);

    expect($result->exitCode())->toBe(1, $result->output().$result->errorOutput())
        ->and($result->output())->toContain($named);
})->with([
    'debug on' => [['APP_DEBUG' => 'true'], 'APP_DEBUG'],
    'plain http' => [['APP_URL' => 'http://api.awez.test'], 'APP_URL'],
    'the fake sign-in' => [['AWEZ_SIGN_IN_FAKE' => 'true'], 'AWEZ_SIGN_IN_FAKE'],
    'codes in a log' => [['AWEZ_PHONE_VERIFICATION_DRIVER' => 'log'], 'AWEZ_PHONE_VERIFICATION_DRIVER'],
    'pushes in a log' => [['AWEZ_PUSH_DRIVER' => 'log'], 'AWEZ_PUSH_DRIVER'],
    'fcm without its account' => [['FIREBASE_CREDENTIALS_BASE64' => base64_encode('[]')], 'FIREBASE_CREDENTIALS_BASE64'],
    'R2 without its keys' => [['MEDIA_DISK' => 'r2', 'R2_ACCESS_KEY_ID' => '', 'R2_BUCKET' => ''], 'R2_BUCKET'],
]);

it('prices the trigram word operators again, as a restored database needs', function (): void {
    $cost = fn (): array => DB::table('pg_proc')->whereIn('proname', ['strict_word_similarity_op', 'strict_word_similarity_commutator_op'])->pluck('procost')->map(fn (mixed $cost): int => (int) $cost)->all();

    // What a restore leaves: the extension's own price.
    foreach (TuneDatabaseCommand::FUNCTIONS as $function) {
        DB::statement("alter function {$function} cost 1");
    }

    expect($cost())->toBe([1, 1]);

    $this->artisan('awez:tune-database')->assertSuccessful();
    $this->artisan('awez:tune-database')->assertSuccessful();

    expect($cost())->toBe([TuneDatabaseCommand::REAL_COST, TuneDatabaseCommand::REAL_COST]);
});
