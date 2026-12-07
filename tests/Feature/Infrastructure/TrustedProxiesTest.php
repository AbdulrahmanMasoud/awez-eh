<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::get('/api/who', fn (Request $request) => response()->json(['ip' => $request->ip(), 'secure' => $request->isSecure(), 'url' => $request->url()]));
});

afterEach(function (): void {
    // Symfony keeps the trusted proxies in a static: the next test starts with none.
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

/**
 * @param  array<string, string>  $headers
 * @return array{ip: string, secure: bool, url: string}
 */
function whoFrom(string $address, array $headers): array
{
    return test()->withServerVariables(['REMOTE_ADDR' => $address])->getJson('/api/who', $headers)->assertOk()->json();
}

it('believes the proxy on Docker\'s network about the visitor and HTTPS', function (): void {
    $who = whoFrom('172.18.0.5', ['X-Forwarded-For' => '41.33.10.2', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'api.awez.test']);

    expect($who)->toBe(['ip' => '41.33.10.2', 'secure' => true, 'url' => 'https://api.awez.test/api/who']);
});

it('ignores forwarded headers from an address that is not a trusted proxy', function (): void {
    $who = whoFrom('41.33.10.2', ['X-Forwarded-For' => '8.8.8.8', 'X-Forwarded-Proto' => 'https', 'CF-Connecting-IP' => '9.9.9.9']);

    expect($who['ip'])->toBe('41.33.10.2')
        ->and($who['secure'])->toBeFalse();
});

it('takes the visitor from Cloudflare when the proxy saw a Cloudflare address', function (): void {
    // Traefik, on Docker's network, replaced X-Forwarded-For with the Cloudflare address it saw.
    $who = whoFrom('172.18.0.5', ['X-Forwarded-For' => '173.245.48.9', 'X-Forwarded-Proto' => 'https', 'CF-Connecting-IP' => '41.33.10.2']);

    expect($who['ip'])->toBe('41.33.10.2')
        ->and($who['secure'])->toBeTrue();
});

it('ignores a CF-Connecting-IP that did not come through Cloudflare', function (string $forwardedFor, string $claimed): void {
    $who = whoFrom('172.18.0.5', ['X-Forwarded-For' => $forwardedFor, 'CF-Connecting-IP' => $claimed]);

    expect($who['ip'])->toBe($forwardedFor);
})->with([
    'a visitor straight to the server' => ['41.33.10.2', '9.9.9.9'],
    'something that is not an address' => ['173.245.48.9', 'not-an-address'],
]);

it('trusts only the proxies of TRUSTED_PROXIES', function (): void {
    config(['awez.http.trusted_proxies' => ['10.9.0.0/16']]);

    expect(whoFrom('172.18.0.5', ['X-Forwarded-For' => '41.33.10.2'])['ip'])->toBe('172.18.0.5')
        ->and(whoFrom('10.9.0.7', ['X-Forwarded-For' => '41.33.10.2'])['ip'])->toBe('41.33.10.2');
});

it('counts the per-address limit against the visitor, not the proxy', function (): void {
    config(['awez.rate_limits.api.per_ip_per_minute' => 2]);

    foreach (['41.33.10.2', '41.33.10.2', '41.33.10.3', '41.33.10.3'] as $visitor) {
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])->getJson('/api/v1/places/options', ['X-Forwarded-For' => $visitor])->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])->getJson('/api/v1/places/options', ['X-Forwarded-For' => '41.33.10.2'])->assertTooManyRequests();
});
