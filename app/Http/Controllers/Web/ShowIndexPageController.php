<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Web\Actions\ListIndexPage;
use App\Domains\Web\Data\IndexPage;
use App\Domains\Web\Enums\IndexSection;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * A section's public index: `/properties-for-rent`, and `/properties-for-rent/{district}` for
 * one district, with `?page=`.
 */
final class ShowIndexPageController extends Controller
{
    private const int LAST_PAGE = 500;

    public function __invoke(Request $request, string $section, ListIndexPage $listIndexPage, ?string $district = null): Response
    {
        $page = $request->integer('page', 1);
        $index = $page >= 1 && $page <= self::LAST_PAGE
            ? $listIndexPage->handle(IndexSection::from($section), $district, $page)
            : null;

        return $index instanceof IndexPage
            ? response()->view('pages.index', ['index' => $index])
            : response()->view('pages.missing', [], Status::HTTP_NOT_FOUND);
    }
}
