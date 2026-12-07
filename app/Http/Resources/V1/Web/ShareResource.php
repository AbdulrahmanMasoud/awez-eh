<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Web;

use App\Domains\Web\Data\SharePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A listing's share link: its public page, the title and image a preview shows, and a ready
 * message for WhatsApp.
 *
 * @property SharePage $resource
 */
final class ShareResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'url' => $this->resource->url,
            'title' => $this->resource->title,
            'text' => $this->resource->text,
            'image_url' => $this->resource->imageUrl,
        ];
    }
}
