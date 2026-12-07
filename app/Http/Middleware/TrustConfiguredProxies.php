<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trusts the proxies in `awez.http.trusted_proxies` (Dokploy's Traefik, on Docker's private
 * networks by default), read on each request, so the app sees the visitor's address and HTTPS:
 * the per-address limits count the visitor, not the proxy. A forwarded address from anywhere
 * else is ignored.
 *
 * Behind Cloudflare's proxy, Traefik (which trusts nobody) replaces X-Forwarded-For with the
 * Cloudflare address it saw and passes CF-Connecting-IP on as the sender wrote it. So when the
 * address resolved from the trusted proxies is one of Cloudflare's
 * (`awez.http.cloudflare.ranges`), the visitor is the one in CF-Connecting-IP, and the request
 * is told so here, where Laravel resolves the client address. From anywhere else that header is
 * ignored: a request sent straight to the server with a forged one keeps its own address.
 */
final class TrustConfiguredProxies extends TrustProxies
{
    private const string CLOUDFLARE_VISITOR_HEADER = 'CF-Connecting-IP';

    // Symfony's six trusted-header flags (Forwarded and the X-Forwarded-* headers).
    private const int TRUSTED_HEADER_BITS = 0b111111;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The framework's own two steps, then Cloudflare's, before anything reads the address.
        $request::setTrustedProxies([], $this->headerSet($this->getTrustedHeaderNames()));
        $this->setTrustedProxyIpAddresses($request);
        $this->believeCloudflare($request);

        return $next($request);
    }

    /**
     * @return list<string>
     */
    protected function proxies(): array
    {
        return $this->strings('awez.http.trusted_proxies');
    }

    private function believeCloudflare(Request $request): void
    {
        $visitor = $request->headers->get(self::CLOUDFLARE_VISITOR_HEADER);
        $edge = $request->getClientIp();
        $cloudflare = $this->strings('awez.http.cloudflare.ranges');

        if (! is_string($visitor) || filter_var($visitor, FILTER_VALIDATE_IP) === false || $edge === null || ! IpUtils::checkIp($edge, $cloudflare)) {
            return;
        }

        // The chain is then the visitor, the Cloudflare address and Traefik, with Cloudflare
        // trusted for this request only.
        $request->headers->set('X-Forwarded-For', "{$visitor}, {$edge}");
        $request::setTrustedProxies([...$request::getTrustedProxies(), ...$cloudflare], $this->headerSet($request::getTrustedHeaderSet()));
    }

    /**
     * @return int<0, 63>
     */
    private function headerSet(int $headers): int
    {
        return $headers & self::TRUSTED_HEADER_BITS;
    }

    /**
     * @return list<string>
     */
    private function strings(string $key): array
    {
        return array_values(array_filter(Config::array($key), is_string(...)));
    }
}
