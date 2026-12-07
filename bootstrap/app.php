<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use App\Http\ApiExceptionRenderer;
use App\Http\Controllers\Web\ShowApiDocsController;
use App\Http\Controllers\Web\ShowHealthController;
use App\Http\ForeignCursor;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetLocaleFromAcceptLanguage;
use App\Http\Middleware\StripNullBytes;
use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            // `/up` names the commit the image was built from (step 4.4); the API docs are files
            // the image carries, served only while AWEZ_API_DOCS is on.
            Route::get('up', ShowHealthController::class)->name('health');
            // The names are Scribe's own: its generated page links to the two files by them.
            Route::get('docs', ShowApiDocsController::class)->name('scribe');

            foreach (array_keys(ShowApiDocsController::FILES) as $format) {
                Route::get("docs.{$format}", ShowApiDocsController::class)->defaults('format', $format)->name("scribe.{$format}");
            }

            Route::group([], __DIR__.'/../routes/webhooks.php');
            Route::group([], __DIR__.'/../routes/pages.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, before routing: an unknown route or a wrong method still gets a request id,
        // and under /api/* a JSON answer in the client's language.
        $middleware->prepend([
            AssignRequestId::class,
            ForceJsonResponse::class,
            SetLocaleFromAcceptLanguage::class,
        ]);
        $middleware->append(StripNullBytes::class);

        // Only the proxies in config/awez.php (http) may say who the visitor is (step 4.4).
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errors go to Sentry when SENTRY_LARAVEL_DSN is set (config/sentry.php).
        Integration::handles($exceptions);

        // The client can act on these; they are not bugs to track.
        $exceptions->dontReport(DomainException::class);

        // A cursor of another order of the same list (the app changed the sort and kept the
        // cursor) is the client's mistake, not a crash: it answers 422 on `cursor`.
        $exceptions->map(fn (UnexpectedValueException $exception): Throwable => ForeignCursor::asValidationError($exception));

        $exceptions->render(
            fn (Throwable $exception, Request $request): ?JsonResponse => new ApiExceptionRenderer()->render($exception, $request),
        );
    })->create();
