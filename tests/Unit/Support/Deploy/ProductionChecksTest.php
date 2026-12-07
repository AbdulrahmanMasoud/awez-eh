<?php

declare(strict_types=1);

use App\Support\Deploy\ProductionChecks;
use Illuminate\Config\Repository;

/**
 * @param  array<string, mixed>  $changes
 * @return list<string>
 */
function productionProblems(array $changes = []): array
{
    $config = new Repository([
        'app' => ['key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'debug' => false, 'url' => 'https://api.awez.test'],
        'awez' => [
            'sign_in' => ['fake' => false, 'google' => ['client_ids' => ['web.apps.googleusercontent.com']], 'apple' => ['client_ids' => []]],
            'phone_verification' => ['driver' => 'whatsapp_inbound'],
            'push' => ['driver' => 'fcm', 'firebase_credentials' => ['project_id' => 'awez-test']],
            'whatsapp' => ['number' => '201000000000', 'app_secret' => 'secret', 'verify_token' => 'token'],
            'media' => ['disk' => 'public', 'private_disk' => 'local'],
        ],
        'filesystems' => ['disks' => [
            'r2' => ['key' => 'k', 'secret' => 's', 'endpoint' => 'https://r2.test', 'bucket' => 'media', 'url' => 'https://media.awez.test'],
            'r2_private' => ['key' => 'k', 'secret' => 's', 'endpoint' => 'https://r2.test', 'bucket' => 'private'],
        ]],
    ]);

    foreach ($changes as $key => $value) {
        $config->set($key, $value);
    }

    return new ProductionChecks($config)->problems();
}

it('finds nothing to fix in a production that is set up', function (): void {
    expect(productionProblems())->toBe([])
        ->and(productionProblems(['awez.media.disk' => 'r2', 'awez.media.private_disk' => 'r2_private']))->toBe([])
        // Apple alone is a way to sign in too.
        ->and(productionProblems(['awez.sign_in.google.client_ids' => [], 'awez.sign_in.apple.client_ids' => ['com.awez.app']]))->toBe([]);
});

it('names each unsafe or missing setting', function (string $key, mixed $value, string $named): void {
    $problems = productionProblems([$key => $value]);

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain($named);
})->with([
    'debug on' => ['app.debug', true, 'APP_DEBUG'],
    'no key' => ['app.key', '', 'APP_KEY'],
    'a missing key' => ['app.key', null, 'APP_KEY'],
    'plain http' => ['app.url', 'http://api.awez.test', 'APP_URL'],
    'no address' => ['app.url', null, 'APP_URL'],
    'the fake sign-in' => ['awez.sign_in.fake', true, 'AWEZ_SIGN_IN_FAKE'],
    'codes written to a log' => ['awez.phone_verification.driver', 'log', 'AWEZ_PHONE_VERIFICATION_DRIVER'],
    'pushes written to a log' => ['awez.push.driver', 'log', 'AWEZ_PUSH_DRIVER'],
    'fcm without its account' => ['awez.push.firebase_credentials', null, 'FIREBASE_CREDENTIALS_BASE64'],
    'no WhatsApp number' => ['awez.whatsapp.number', null, 'AWEZ_WHATSAPP_NUMBER'],
    'no WhatsApp app secret' => ['awez.whatsapp.app_secret', '', 'AWEZ_WHATSAPP_APP_SECRET'],
    'no WhatsApp verify token' => ['awez.whatsapp.verify_token', null, 'AWEZ_WHATSAPP_VERIFY_TOKEN'],
    'nobody can sign in' => ['awez.sign_in.google.client_ids', [], 'AWEZ_GOOGLE_CLIENT_IDS'],
    'empty client ids' => ['awez.sign_in.google.client_ids', ['', null], 'AWEZ_GOOGLE_CLIENT_IDS'],
]);

it('names every R2 value a chosen disk lacks, once', function (): void {
    $problems = productionProblems([
        'awez.media.disk' => 'r2',
        'awez.media.private_disk' => 'r2_private',
        'filesystems.disks.r2.key' => null,
        'filesystems.disks.r2_private.key' => null,
        'filesystems.disks.r2.url' => '',
        'filesystems.disks.r2_private.bucket' => null,
    ]);

    expect($problems)->toBe([
        'MEDIA_DISK is r2, and R2_ACCESS_KEY_ID is missing.',
        'MEDIA_DISK is r2, and R2_PUBLIC_URL is missing.',
        'MEDIA_PRIVATE_DISK is r2_private, and R2_ACCESS_KEY_ID is missing.',
        'MEDIA_PRIVATE_DISK is r2_private, and R2_PRIVATE_BUCKET is missing.',
    ]);
});

it('does not ask for R2 values while the local disks are used', function (): void {
    expect(productionProblems(['filesystems.disks.r2' => [], 'filesystems.disks.r2_private' => []]))->toBe([]);
});

it('reports every problem together', function (): void {
    expect(productionProblems(['app.debug' => true, 'awez.sign_in.fake' => true, 'awez.push.driver' => 'log']))->toHaveCount(3);
});
