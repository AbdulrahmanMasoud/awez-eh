<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Web\Support\ActiveCity;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * The home page: what Awez Eh is, the sections' indexes and the way into the app.
 */
final class ShowHomePageController extends Controller
{
    public function __invoke(): Response
    {
        return response()->view('pages.home', ['city' => ActiveCity::find()?->name]);
    }
}
