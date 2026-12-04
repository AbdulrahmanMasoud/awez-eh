<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Services;

use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Media\Support\MediaTypes;
use App\Domains\Services\Actions\RequestVerification;
use App\Http\OwnProvider;
use App\Http\Validation\ProviderRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * The images of a verification request, sent as a multipart form straight to this endpoint: they
 * never pass through POST /uploads, whose photos get public sizes. Checked by content (finfo),
 * never by name or claimed type, within MediaSettings' size.
 */
final class RequestVerificationRequest extends FormRequest
{
    use OwnProvider;

    private const array FIELDS = [
        'id_front' => RequestVerification::FRONT,
        'id_back' => RequestVerification::BACK,
        'holding_id' => RequestVerification::HOLDING,
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $image = ['file', 'mimetypes:'.implode(',', MediaTypes::IMAGES), 'max:'.resolve(MediaSettings::class)->maxFileSizeKilobytes()];

        return [
            'id_front' => ['required', ...$image],
            'id_back' => ['required', ...$image],
            'holding_id' => ['nullable', ...$image],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [];

        foreach (array_keys(self::FIELDS) as $field) {
            $messages["{$field}.required"] = (string) __('services.validation.image_required');
            $messages["{$field}.file"] = (string) __('services.validation.image_required');
            $messages["{$field}.mimetypes"] = (string) __('media.validation.format');
            $messages["{$field}.max"] = (string) __('media.validation.size', ['max' => resolve(MediaSettings::class)->max_file_size_mb]);
        }

        return $messages;
    }

    public function attributes(): array
    {
        return ProviderRules::attributeNames();
    }

    /**
     * The uploaded files' paths by what each shows.
     *
     * @return array<string, string>
     */
    public function images(): array
    {
        $images = [];

        foreach (self::FIELDS as $field => $shows) {
            $file = $this->file($field);

            if ($file instanceof UploadedFile) {
                $images[$shows] = $file->getRealPath();
            }
        }

        return $images;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'id_front' => ['description' => 'The front of the national ID: a JPEG, PNG or WebP photo. Stored privately, without its metadata, and deleted 30 days after the decision.'],
            'id_back' => ['description' => 'The back of the national ID.'],
            'holding_id' => ['description' => 'Optional: a photo of the craftsman holding the ID.'],
        ];
    }
}
