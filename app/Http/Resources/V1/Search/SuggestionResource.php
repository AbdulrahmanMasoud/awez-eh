<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Search;

use App\Domains\Search\Support\ReferenceName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;

/**
 * One line under the search box: what it names (`trade`, `place_category`, `district`, or a
 * published `place` or `provider` by its name), its id, and the text to show, in the request's
 * language.
 *
 * @property ReferenceName $resource
 */
final class SuggestionResource extends JsonResource
{
    /**
     * @return array{type: string, id: string|null, text: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->resource->type->value,
            'id' => $this->resource->id,
            'text' => $this->resource->name(App::getLocale()),
        ];
    }
}
