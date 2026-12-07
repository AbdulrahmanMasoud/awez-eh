<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;

// phpunit.xml sets AWEZ_WEB_APP_ORIGINS to "https://app.awez.test, https://staging.awez.test":
// these tests go through the same boot the server does.

it('reads the PWA\'s origins from the environment, trimmed', function (): void {
    expect(config('awez.web.app_origins'))->toBe(['https://app.awez.test', 'https://staging.awez.test'])
        ->and(config('cors.allowed_origins'))->toBe(['https://app.awez.test', 'https://staging.awez.test'])
        ->and(config('cors.paths'))->toBe(['api/*'])
        ->and(config('cors.supports_credentials'))->toBeFalse();
});

it('answers the API to the PWA\'s origins, with the headers the API uses', function (string $origin): void {
    $this->getJson('/api/v1/app/config', ['Origin' => $origin])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', $origin)
        ->assertHeader('Access-Control-Expose-Headers', 'X-Request-Id, Retry-After, Content-Language')
        ->assertHeaderMissing('Access-Control-Allow-Credentials');

    $this->call('OPTIONS', '/api/v1/me', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'PATCH',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization, accept-language, content-type, x-request-id',
    ])
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', $origin)
        ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
        ->assertHeader('Access-Control-Allow-Headers', 'authorization, accept, accept-language, content-type, x-request-id')
        ->assertHeader('Access-Control-Max-Age', '3600');
})->with(['https://app.awez.test', 'https://staging.awez.test']);

it('gives another origin no permission', function (string $origin): void {
    $this->getJson('/api/v1/app/config', ['Origin' => $origin])
        ->assertOk()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    $this->call('OPTIONS', '/api/v1/me', server: ['HTTP_ORIGIN' => $origin, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET'])
        ->assertHeaderMissing('Access-Control-Allow-Origin');
})->with(['https://evil.example', 'http://app.awez.test', 'https://app.awez.test.evil.example', 'null']);

it('answers cross-origin on the API only: not the public pages, the webhooks or the admin panel', function (string $path): void {
    $this->withoutVite();

    $this->get($path, ['Origin' => 'https://app.awez.test'])->assertHeaderMissing('Access-Control-Allow-Origin');
})->with(['/', '/sitemap.xml', '/webhooks/whatsapp', '/admin/login']);

it('signs a browser in with a Bearer token and sets no cookie', function (): void {
    $token = User::factory()->create()->createToken('Chrome')->plainTextToken;

    $response = $this->getJson('/api/v1/me', ['Origin' => 'https://app.awez.test', 'Authorization' => 'Bearer '.$token])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.awez.test');

    expect($response->headers->getCookies())->toBe([]);
});
