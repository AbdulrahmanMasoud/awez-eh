<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The requests' wiring: the {serviceRequest} and {reply} route bindings. The parameter is not
 * called {request}: that is the HTTP request's name in every controller.
 */
final class RequestsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::model('serviceRequest', ServiceRequest::class);
        Route::model('reply', RequestReply::class);
    }
}
