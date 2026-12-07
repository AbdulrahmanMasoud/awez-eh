<?php

declare(strict_types=1);

use App\Support\Docs\UniqueOperationIds;
use Illuminate\Support\Facades\Route;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Tools\DocumentationConfig;

it('gives every route of the API its own operation name in the OpenAPI file', function (): void {
    $generator = new UniqueOperationIds(new DocumentationConfig([]));
    $names = [];

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $endpoint = new OutputEndpointData(['httpMethods' => [$method], 'uri' => $route->uri(), 'metadata' => ['title' => 'Pause it']]);
            $names[] = $generator->pathItem(['operationId' => 'pauseIt'], [], $endpoint)['operationId'];
        }
    }

    expect(count($names))->toBeGreaterThan(100)
        ->and(array_unique($names))->toHaveCount(count($names));
});

it('is the generator the docs are built with', function (): void {
    expect(config('scribe.openapi.generators'))->toContain(UniqueOperationIds::class);
});
