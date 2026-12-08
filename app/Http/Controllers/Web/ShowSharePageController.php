<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Web\Actions\OpenShared;
use App\Domains\Web\Data\SharePage;
use App\Domains\Web\Data\ShareRedirect;
use App\Domains\Web\Enums\ShareKind;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * A listing's public page: `/p/{id}`, `/c/{id}`, `/s/{id}`, `/u/{id}`, or a permanent redirect to
 * the listing on the website while `AWEZ_WEB_REDIRECT_SHARE_PAGES` is on. Anything not published
 * answers the friendly "not found" page, as an address that never existed does.
 */
final class ShowSharePageController extends Controller
{
    public function __invoke(string $kind, string $id, OpenShared $openShared): Response
    {
        $answer = $openShared->handle(ShareKind::from($kind), $id);

        return match (true) {
            $answer instanceof SharePage => response()->view('pages.share', ['page' => $answer]),
            $answer instanceof ShareRedirect => redirect()->away($answer->url, Response::HTTP_MOVED_PERMANENTLY),
            default => response()->view('pages.missing', [], Response::HTTP_NOT_FOUND),
        };
    }
}
