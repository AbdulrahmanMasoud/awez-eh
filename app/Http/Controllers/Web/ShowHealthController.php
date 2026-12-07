<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;

/**
 * `/up`: the app booted and can answer. The proxy and Docker's health check ask it, and a
 * deploy is checked by its `X-Revision`: the commit the running image was built from. It reads
 * no database, so a slow database does not take the container out of the proxy.
 */
final class ShowHealthController extends Controller
{
    public const string REVISION_HEADER = 'X-Revision';

    public function __invoke(): Response
    {
        Event::dispatch(new DiagnosingHealth);

        return response('ok', Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
            self::REVISION_HEADER => Config::string('awez.release.revision'),
        ]);
    }
}
