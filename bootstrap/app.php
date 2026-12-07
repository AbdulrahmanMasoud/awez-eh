<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use App\Http\ApiExceptionRenderer;
use App\Http\ForeignCursor;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetLocaleFromAcceptLanguage;
use App\Http\Middleware\StripNullBytes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The client can act on these; they are not bugs to track.
        $exceptions->dontReport(DomainException::class);

        // A cursor of another order of the same list (the app changed the sort and kept the
        // cursor) is the client's mistake, not a crash: it answers 422 on `cursor`.
        $exceptions->map(fn (UnexpectedValueException $exception): Throwable => ForeignCursor::asValidationError($exception));

        $exceptions->render(
            fn (Throwable $exception, Request $request): ?JsonResponse => new ApiExceptionRenderer()->render($exception, $request),
        );
    })->create();
