<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Web\Actions\DescribeShared;
use App\Domains\Web\Data\SharePage;
use App\Domains\Web\Enums\ShareKind;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * A listing's public page: `/p/{id}`, `/c/{id}`, `/s/{id}`, `/u/{id}`. Anything not published
 * answers the friendly "not found" page, as an address that never existed does.
 */
final class ShowSharePageController extends Controller
{
    public function __invoke(string $kind, string $id, DescribeShared $describeShared): Response
    {
        $page = $describeShared->handle(ShareKind::from($kind), $id);

        return $page instanceof SharePage
            ? response()->view('pages.share', ['page' => $page])
            : response()->view('pages.missing', [], Status::HTTP_NOT_FOUND);
    }
}
