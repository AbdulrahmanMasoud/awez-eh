<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;

/*
 * Once the website draws the listings itself, a share page may send its visitor there
 * (`AWEZ_WEB_REDIRECT_SHARE_PAGES`): a published listing only, so a redirect never tells that an
 * unpublished one exists.
 */

beforeEach(function (): void {
    $this->withoutVite();
    Livewire::flushState();
});

/**
 * @return array<string, array{0: string, 1: string, 2: Closure(): Model}>
 */
function sharedKinds(): array
{
    return [
        'a property' => ['p', 'properties', fn (): Model => Property::factory()->published()->create()],
        'a craftsman' => ['c', 'providers', fn (): Model => Provider::factory()->published()->withTrade()->create()],
        'a place' => ['s', 'places', fn (): Model => Place::factory()->published()->create()],
        'a used item' => ['u', 'used-items', fn (): Model => UsedItem::factory()->published()->create()],
    ];
}

it('is off unless the deployment turns it on', function (): void {
    expect(config('awez.web.redirect_share_pages'))->toBeFalse();
});

it('draws the share page as before while it is off', function (string $prefix, string $resource, Closure $make): void {
    $listing = $make();

    $this->get("/{$prefix}/{$listing->getKey()}")
        ->assertOk()
        ->assertSee('افتح في عاوز إيه')
        ->assertSee('https://app.awez.test/'.$resource.'/'.$listing->getKey(), false);
})->with(sharedKinds());

it('sends a published listing\'s visitor to the website, permanently, once it is on', function (string $prefix, string $resource, Closure $make): void {
    config(['awez.web.redirect_share_pages' => true]);
    $listing = $make();

    $answer = $this->get("/{$prefix}/{$listing->getKey()}")
        ->assertStatus(301)
        ->assertRedirect("https://app.awez.test/{$resource}/{$listing->getKey()}")
        ->assertHeader('Cache-Control', 'max-age=300, public');

    expect($answer->headers->getCookies())->toBe([])
        ->and($answer->headers->has('Set-Cookie'))->toBeFalse();
})->with(sharedKinds());

it('sends an id written in capitals to the listing\'s own address', function (): void {
    config(['awez.web.redirect_share_pages' => true]);
    $flat = Property::factory()->published()->create();

    $this->get('/p/'.strtoupper($flat->id))->assertStatus(301)->assertRedirect("https://app.awez.test/properties/{$flat->id}");
});

it('still answers the friendly page, never a redirect, for a listing that is not published', function (ContentStatus $status): void {
    config(['awez.web.redirect_share_pages' => true]);
    $owner = User::factory()->withPhone()->create();
    $flat = Property::factory()->for($owner)->create(['status' => $status, 'published_at' => null]);

    foreach ([null, $owner] as $viewer) {
        if ($viewer instanceof User) {
            $this->actingAs($viewer, 'sanctum');
        }

        $answer = $this->get("/p/{$flat->id}")->assertNotFound()->assertSee('الصفحة دي مش موجودة');

        expect($answer->headers->has('Location'))->toBeFalse()
            ->and($answer->headers->getCookies())->toBe([]);
    }
})->with(array_values(array_filter(ContentStatus::cases(), fn (ContentStatus $status): bool => $status !== ContentStatus::Published)));

it('still answers the friendly page for an address that names nothing', function (string $path): void {
    config(['awez.web.redirect_share_pages' => true]);

    $answer = $this->get($path)->assertNotFound()->assertSee('الصفحة دي مش موجودة');

    expect($answer->headers->has('Location'))->toBeFalse();
})->with([
    'an id that is not one' => '/p/123',
    'an unknown id' => '/c/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d',
    'a property\'s id under another kind' => fn (): string => '/u/'.Property::factory()->published()->create()->id,
]);

it('leaves the home page, the index pages and the sitemap as they are', function (): void {
    config(['awez.web.redirect_share_pages' => true]);
    $flat = Property::factory()->published()->create();

    $this->get('/')->assertOk();
    $this->get('/craftsmen')->assertOk();
    $this->get('/sitemap.xml')->assertOk()->assertSee("/p/{$flat->id}");
});
