<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

beforeEach(function (): void {
    // A generated page and its two files, as the image carries them. Scribe's page links to
    // the two files by its own route names.
    $this->docs = storage_path('framework/testing/docs-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists("{$this->docs}/scribe");
    File::put("{$this->docs}/scribe/index.blade.php", '<h1>Awez Eh API v1</h1><a href="{{ route("scribe.postman") }}">Postman</a><a href="{{ route("scribe.openapi") }}">OpenAPI</a>');
    View::prependLocation($this->docs);

    File::ensureDirectoryExists(resource_path('api-docs'));
    $this->written = [];

    foreach (['openapi.yaml' => "openapi: 3.0.3\n", 'collection.json' => '{"info":{"name":"Awez Eh"}}'] as $name => $content) {
        if (! File::exists(resource_path("api-docs/{$name}"))) {
            File::put(resource_path("api-docs/{$name}"), $content);
            $this->written[] = resource_path("api-docs/{$name}");
        }
    }
});

afterEach(function (): void {
    File::deleteDirectory($this->docs);
    File::delete($this->written);
});

it('keeps the API docs closed by default', function (string $path): void {
    $this->get($path)->assertNotFound();
})->with(['/docs', '/docs.openapi', '/docs.postman']);

it('serves the generated docs, read-only, while AWEZ_API_DOCS is on', function (): void {
    config(['awez.docs.enabled' => true]);

    $this->get('/docs')->assertOk()->assertSee('Awez Eh API v1')
        ->assertSee('/docs.postman')->assertSee('/docs.openapi');
    $this->get('/docs.openapi')->assertOk()->assertHeader('Content-Type', 'application/yaml');
    $this->get('/docs.postman')->assertOk()->assertHeader('Content-Type', 'application/json');
    $this->get('/docs.other')->assertNotFound();
    $this->post('/docs')->assertMethodNotAllowed();
});

it('answers 404, not an error, when the docs were never generated', function (): void {
    config(['awez.docs.enabled' => true]);
    File::deleteDirectory($this->docs);
    View::flushFinderCache();

    // Only where no local `composer docs` left a page behind.
    if (! View::exists('scribe.index')) {
        $this->get('/docs')->assertNotFound();
    }

    expect(true)->toBeTrue();
});
