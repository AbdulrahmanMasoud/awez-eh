<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Media\Support\MediaTypes;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\PlaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * A claim of a place, sent as a multipart form straight to this endpoint: the proof never passes
 * through POST /uploads, whose photos get public sizes (DECISIONS 130). Each image is checked by
 * its content (finfo), never by its name or claimed type, within MediaSettings' size.
 */
final class ClaimPlaceRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    private const int MIN_NOTE = 10;

    private const int MAX_NOTE = 1000;

    public function authorize(): bool
    {
        // Only a published place is claimed; anything else answers 404 (PlacePolicy::claim).
        Gate::authorize('claim', $this->place());

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:'.self::MIN_NOTE, 'max:'.self::MAX_NOTE],
            'proof' => ['required', 'array', 'min:1', 'max:'.PlaceClaim::PROOF_LIMIT],
            'proof.*' => ['file', 'mimetypes:'.implode(',', MediaTypes::IMAGES), 'max:'.resolve(MediaSettings::class)->maxFileSizeKilobytes()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proof.required' => (string) __('places.validation.proof_required'),
            'proof.*.file' => (string) __('places.validation.proof_required'),
            'proof.*.mimetypes' => (string) __('media.validation.format'),
            'proof.*.max' => (string) __('media.validation.size', ['max' => resolve(MediaSettings::class)->max_file_size_mb]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return PlaceRules::attributeNames();
    }

    public function place(): Place
    {
        return $this->content(Place::class);
    }

    public function note(): string
    {
        return trim($this->string('note')->toString());
    }

    /**
     * The uploaded images' paths.
     *
     * @return list<string>
     */
    public function proof(): array
    {
        $files = $this->file('proof');

        return array_values(array_map(
            fn (UploadedFile $file): string => $file->getRealPath(),
            is_array($files) ? $files : [],
        ));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'note' => ['description' => 'Who the resident is to the place, 10 to 1,000 characters.', 'example' => 'أنا صاحب الصيدلية ومعايا السجل التجاري.'],
            'proof' => ['description' => 'One to three photos (`proof[]`): the shop\'s sign with the owner, or its commercial register. JPEG, PNG or WebP. Stored privately, without their metadata, and deleted 30 days after the decision.'],
        ];
    }
}
