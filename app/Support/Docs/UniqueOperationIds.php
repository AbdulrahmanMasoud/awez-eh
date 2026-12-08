<?php

declare(strict_types=1);

namespace App\Support\Docs;

use Illuminate\Support\Str;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator;

/**
 * Names each operation of the OpenAPI file by its method and path (`postPlacesPlaceSubmit`).
 * Scribe names it from the endpoint's title, and several endpoints share a title ("Pause it"
 * for a property, a used item, a place): the file was then invalid, and the clients' types
 * could not be generated from it. Used only while the docs are generated (config/scribe.php).
 */
final class UniqueOperationIds extends OpenApiGenerator
{
    private const string PREFIX = 'api/v1/';

    /**
     * @param  array<string, mixed>  $pathItem
     * @param  array<int, array{description: string, name: string, endpoints: OutputEndpointData[]}>  $groupedEndpoints
     * @return array<string, mixed>
     */
    public function pathItem(array $pathItem, array $groupedEndpoints, OutputEndpointData $endpoint): array
    {
        $path = Str::after($endpoint->uri, self::PREFIX);
        $parts = preg_split('/[^A-Za-z0-9]+/', $path, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $pathItem['operationId'] = Str::lower($endpoint->httpMethods[0]).implode('', array_map(ucfirst(...), $parts));

        return $pathItem;
    }
}
