<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * For Form Requests on routes that bind one model ({property}, {provider}, ...): that model,
 * typed, whatever its parameter is called.
 *
 * @phpstan-require-extends FormRequest
 */
trait RouteContent
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $type
     * @return TModel
     */
    public function content(string $type): Model
    {
        foreach ($this->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof $type) {
                return $parameter;
            }
        }

        // The route binds its model before this request is resolved.
        throw new LogicException("The route binds no {$type}.");
    }

    /**
     * The route's bound model, whichever it is: what the policy is asked about.
     */
    protected function boundModel(): Model
    {
        return $this->content(Model::class);
    }
}
