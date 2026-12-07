<?php

declare(strict_types=1);

use App\Support\Docs\UniqueOperationIds;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Tools\DocumentationConfig;

function operationIdOf(string $method, string $uri, string $title = 'Send it to review'): string
{
    $endpoint = new OutputEndpointData(['httpMethods' => [$method], 'uri' => $uri, 'metadata' => ['title' => $title]]);
    $item = new UniqueOperationIds(new DocumentationConfig([]))->pathItem(['operationId' => 'sendItToReview', 'summary' => $title], [], $endpoint);

    expect($item['summary'])->toBe($title);

    return $item['operationId'];
}

it('names an operation by its method and path, so two endpoints with one title never share a name', function (): void {
    expect(operationIdOf('POST', 'api/v1/used-items/{usedItem}/submit'))->toBe('postUsedItemsUsedItemSubmit')
        ->and(operationIdOf('POST', 'api/v1/places/{place}/submit'))->toBe('postPlacesPlaceSubmit')
        ->and(operationIdOf('PATCH', 'api/v1/places/{place_id}/items/{placeItem}'))->toBe('patchPlacesPlaceIdItemsPlaceItem')
        ->and(operationIdOf('GET', 'api/v1/me'))->toBe('getMe')
        ->and(operationIdOf('DELETE', 'api/v1/me'))->toBe('deleteMe')
        ->and(operationIdOf('GET', 'api/v1/bookings/{booking_id}/{move}'))->toBe('getBookingsBookingIdMove');
});
