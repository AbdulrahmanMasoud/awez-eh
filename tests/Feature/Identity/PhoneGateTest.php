<?php

declare(strict_types=1);

use App\Domains\Identity\Actions\ConfirmPhoneAsAdmin;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use App\Support\PhoneNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->resident = User::factory()->create();
    Sanctum::actingAs($this->resident);
});

/**
 * What an account does to reach people or to prepare a listing, as [method, address, body].
 *
 * @return array<string, array{string, string, array<string, mixed>}>
 */
function gatedCalls(): array
{
    $owner = User::factory()->withPhone()->create();
    $request = ServiceRequest::factory()->create(['area' => RequestArea::Marketplace, 'expires_at' => now()->addDays(3)]);

    return [
        'a property owner\'s number' => ['POST', '/api/v1/properties/'.Property::factory()->published()->for($owner)->create()->id.'/contact', []],
        'a craftsman\'s number' => ['POST', '/api/v1/providers/'.Provider::factory()->published()->for($owner)->create()->id.'/contact', []],
        'a seller\'s number' => ['POST', '/api/v1/used-items/'.UsedItem::factory()->published()->for($owner)->create()->id.'/contact', []],
        'a reply' => ['POST', "/api/v1/requests/{$request->id}/replies", ['body' => 'عندي اللي حضرتك محتاجه.']],
        'an upload' => ['POST', '/api/v1/uploads', ['file' => UploadedFile::fake()->image('photo.jpg', 800, 600)]],
    ];
}

it('lets an account without a confirmed number read, and nothing more', function (): void {
    foreach (gatedCalls() as $what => [$method, $address, $body]) {
        $response = $method === 'POST' && isset($body['file']) ? $this->post($address, $body, ['Accept' => 'application/json']) : $this->json($method, $address, $body);

        expect($response->status())->toBe(403, $what)
            ->and($response->json('code'))->toBe('phone_required', $what)
            ->and($response->json('message'))->toBe('أكّد رقم موبايلك الأول.');
    }

    expect(RequestReply::query()->count())->toBe(0);

    $this->getJson('/api/v1/properties')->assertOk();
    $this->getJson('/api/v1/requests/open')->assertOk();
    $this->getJson('/api/v1/me')->assertOk();
});

it('does not let an account that lost its number edit a reply it wrote', function (): void {
    $request = ServiceRequest::factory()->create(['area' => RequestArea::Marketplace, 'expires_at' => now()->addDays(3)]);
    $reply = RequestReply::factory()->for($request, 'request')->for($this->resident)->create();

    $this->patchJson("/api/v1/requests/{$request->id}/replies/{$reply->id}", ['body' => 'عندي اللي حضرتك محتاجه بسعر أقل.'])
        ->assertForbidden()->assertJsonPath('code', 'phone_required');
});

it('opens all of it once an admin confirms the number by hand', function (): void {
    $admin = User::factory()->admin(AdminRole::Moderator)->create();
    app(ConfirmPhoneAsAdmin::class)->handle($this->resident, $admin, PhoneNumber::from('01012345678'), 'كلمناه');
    Sanctum::actingAs($this->resident->refresh());

    foreach (gatedCalls() as $what => [$method, $address, $body]) {
        $response = isset($body['file']) ? $this->post($address, $body, ['Accept' => 'application/json']) : $this->json($method, $address, $body);

        expect($response->status())->toBeIn([200, 201], $what);
    }
});
