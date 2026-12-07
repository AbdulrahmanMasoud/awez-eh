<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * The API docs Scribe generated (`sail composer docs`, and the image's build), read-only:
 * `/docs`, `/docs.openapi` and `/docs.postman`. Scribe itself is a development package, so
 * these are files, served only while `AWEZ_API_DOCS` is on.
 */
final class ShowApiDocsController extends Controller
{
    /** What `/docs.{format}` serves: the file's name and its content type. */
    public const array FILES = [
        'openapi' => ['openapi.yaml', 'application/yaml'],
        'postman' => ['collection.json', 'application/json'],
    ];

    private const string PAGE = 'scribe.index';

    public function __invoke(?string $format = null): Response|BinaryFileResponse
    {
        abort_unless(Config::boolean('awez.docs.enabled'), Status::HTTP_NOT_FOUND);

        if ($format === null) {
            abort_unless(View::exists(self::PAGE), Status::HTTP_NOT_FOUND);

            return response()->view(self::PAGE);
        }

        [$name, $type] = self::FILES[$format] ?? abort(Status::HTTP_NOT_FOUND);
        $path = $this->find($name);

        abort_if($path === null, Status::HTTP_NOT_FOUND);

        return response()->file($path, ['Content-Type' => $type]);
    }

    /**
     * The image keeps the two files beside the page (storage is a volume there); a local
     * `composer docs` leaves them where Scribe writes them.
     */
    private function find(string $name): ?string
    {
        foreach ([resource_path('api-docs/'.$name), storage_path('app/private/scribe/'.$name)] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
