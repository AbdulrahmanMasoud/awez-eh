<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Tests\TestCase;

// Invariant 1 for requests and replies. A request of a matched area (services, places, real
// estate) is read by its owner and by the accounts it was matched to, nobody else; a reply by its
// author and the request's owner only; only the owner closes. Each call carries a real token.

beforeEach(function (): void {
    $this->owner = User::factory()->withPhone('01012345678')->create(['email' => 'owner@example.com']);
    $this->matched = User::factory()->withPhone('01112345678')->create(['email' => 'matched@example.com']);
    $this->rival = User::factory()->withPhone('01212345678')->create(['email' => 'rival@example.com']);
    $this->stranger = User::factory()->withPhone('01512345678')->create(['email' => 'stranger@example.com']);
    $this->request = ServiceRequest::factory()->for($this->owner)->create([
        'area' => RequestArea::Services, 'trade_id' => Trade::factory(), 'expires_at' => now()->addDays(7),
    ]);
    RequestMatch::factory()->for($this->request, 'request')->for($this->matched)->create();
    RequestMatch::factory()->for($this->request, 'request')->for($this->rival)->create();
});

function signedInAs(User $user): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($user->createToken('phone')->plainTextToken);
}

it('hides a services request from an account it was not matched to, as if it did not exist', function (): void {
    $id = $this->request->id;
    $reply = RequestReply::factory()->for($this->request, 'request')->for($this->matched)->create();

    signedInAs($this->stranger)->getJson("/api/v1/requests/{$id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    signedInAs($this->stranger)->postJson("/api/v1/requests/{$id}/replies", ['body' => 'أقدر أجيلك خلال ساعة.'])->assertNotFound();
    signedInAs($this->stranger)->postJson("/api/v1/requests/{$id}/close")->assertNotFound();
    signedInAs($this->stranger)->patchJson("/api/v1/requests/{$id}/replies/{$reply->id}", ['body' => 'رد بتاع حد تاني'])->assertNotFound();
    signedInAs($this->stranger)->getJson('/api/v1/requests/for-me')->assertOk()->assertJsonCount(0, 'data');
    signedInAs($this->stranger)->getJson('/api/v1/requests/open')->assertOk()->assertJsonCount(0, 'data');
    signedInAs($this->stranger)->getJson('/api/v1/me/requests')->assertOk()->assertJsonCount(0, 'data');

    expect($this->request->refresh()->status)->toBe(RequestStatus::Open)
        ->and($this->request->replies()->count())->toBe(1)
        ->and($reply->refresh()->body)->not->toBe('رد بتاع حد تاني');
});

it('hides it from a craftsman of the same trade who was not matched', function (): void {
    $craftsman = Provider::factory()->published()->withTrade($this->request->trade)->create();

    signedInAs($craftsman->user)->getJson("/api/v1/requests/{$this->request->id}")->assertNotFound();
});

it('hides requests of the matched areas whatever their area', function (RequestArea $area): void {
    $request = ServiceRequest::factory()->for($this->owner)->create(['area' => $area, 'expires_at' => now()->addDays(7)]);

    signedInAs($this->stranger)->getJson("/api/v1/requests/{$request->id}")->assertNotFound();
    signedInAs($this->owner)->getJson("/api/v1/requests/{$request->id}")->assertOk();
})->with([RequestArea::Services, RequestArea::Places, RequestArea::RealEstate]);

it('shows a matched account the request, and lets it reply but not close', function (): void {
    $id = $this->request->id;

    signedInAs($this->matched)->getJson("/api/v1/requests/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.mine', false)
        ->assertJsonPath('data.my_reply', null)
        ->assertJsonMissingPath('data.replies')
        ->assertJsonMissingPath('data.replies_count')
        ->assertJsonMissingPath('data.views_count');

    signedInAs($this->matched)->postJson("/api/v1/requests/{$id}/close")->assertForbidden()->assertJsonPath('code', 'forbidden');

    expect($this->request->refresh()->status)->toBe(RequestStatus::Open);
});

it('shows each replier only their own reply, and the owner all of them', function (): void {
    $id = $this->request->id;

    $mine = signedInAs($this->matched)->postJson("/api/v1/requests/{$id}/replies", ['body' => 'أقدر أجيلك خلال ساعة.', 'offered_price' => '350'])->assertCreated()->json('data.id');
    $rivals = signedInAs($this->rival)->postJson("/api/v1/requests/{$id}/replies", ['body' => 'أنا أرخص وأقرب.', 'offered_price' => '300'])->assertCreated()->json('data.id');

    $asMatched = signedInAs($this->matched)->getJson("/api/v1/requests/{$id}")->assertOk();
    $asMatched->assertJsonPath('data.my_reply.id', $mine)->assertJsonMissingPath('data.replies');
    expect($asMatched->getContent())->not->toContain($rivals, 'أنا أرخص وأقرب', '300.00');

    $feed = signedInAs($this->rival)->getJson('/api/v1/requests/for-me')->assertOk();
    $feed->assertJsonPath('data.0.my_reply.id', $rivals);
    expect($feed->getContent())->not->toContain($mine, 'أقدر أجيلك خلال ساعة', '350.00');

    signedInAs($this->owner)->getJson("/api/v1/requests/{$id}")
        ->assertOk()
        ->assertJsonPath('data.replies_count', 2)
        ->assertJsonPath('data.replies.*.id', [$mine, $rivals])
        ->assertJsonPath('data.replies.0.mine', false);

    // A reply cannot be changed by the rival (it does not exist for them) nor by the owner (who reads it).
    signedInAs($this->rival)->patchJson("/api/v1/requests/{$id}/replies/{$mine}", ['body' => 'رد متغير'])->assertNotFound();
    signedInAs($this->owner)->patchJson("/api/v1/requests/{$id}/replies/{$mine}", ['body' => 'رد متغير'])->assertForbidden();
    signedInAs($this->matched)->patchJson("/api/v1/requests/{$id}/replies/{$mine}", ['body' => 'أقدر أجيلك بكرة الصبح.'])->assertOk()->assertJsonPath('data.body', 'أقدر أجيلك بكرة الصبح.');

    expect(RequestReply::query()->find($mine)?->body)->toBe('أقدر أجيلك بكرة الصبح.');
});

it('does not find a reply through another request\'s address', function (): void {
    $reply = RequestReply::factory()->for($this->request, 'request')->for($this->matched)->create();
    $other = ServiceRequest::factory()->create(['area' => RequestArea::Other, 'expires_at' => now()->addDays(7)]);

    signedInAs($this->matched)->patchJson("/api/v1/requests/{$other->id}/replies/{$reply->id}", ['body' => 'أقدر أجيلك بكرة الصبح.'])->assertNotFound();
});

it('lets only the owner close, and the owner not reply to their own', function (): void {
    $id = $this->request->id;

    signedInAs($this->owner)->postJson("/api/v1/requests/{$id}/replies", ['body' => 'برد على نفسي.'])->assertForbidden();
    signedInAs($this->rival)->postJson("/api/v1/requests/{$id}/close")->assertForbidden();

    signedInAs($this->owner)->postJson("/api/v1/requests/{$id}/close")
        ->assertOk()
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.allowed_actions', []);

    expect($this->request->refresh()->status)->toBe(RequestStatus::Closed)
        ->and($this->request->closed_at)->not->toBeNull();

    signedInAs($this->owner)->postJson("/api/v1/requests/{$id}/close")->assertConflict()->assertJsonPath('code', 'request_not_open');
});

it('hides a closed or expired request from everyone but its owner, the matched included', function (array $state): void {
    $this->request->forceFill($state)->save();
    $id = $this->request->id;

    signedInAs($this->matched)->getJson("/api/v1/requests/{$id}")->assertNotFound();
    signedInAs($this->matched)->postJson("/api/v1/requests/{$id}/replies", ['body' => 'أقدر أجيلك خلال ساعة.'])->assertNotFound();
    signedInAs($this->matched)->getJson('/api/v1/requests/for-me')->assertJsonCount(0, 'data');
    signedInAs($this->owner)->getJson("/api/v1/requests/{$id}")->assertOk();
    signedInAs($this->owner)->getJson('/api/v1/me/requests')->assertJsonCount(1, 'data');
})->with([
    'closed' => [['status' => 'closed']],
    'expired by the job' => [['status' => 'expired']],
    'past its expiry, before the job ran' => [['expires_at' => '2020-01-01 00:00:00']],
]);

it('lists each resident their own requests only', function (): void {
    $bobs = ServiceRequest::factory()->for($this->stranger)->create();

    expect(signedInAs($this->owner)->getJson('/api/v1/me/requests')->json('data.*.id'))->toBe([$this->request->id])
        ->and(signedInAs($this->stranger)->getJson('/api/v1/me/requests')->json('data.*.id'))->toBe([$bobs->id]);
});

it('never returns a phone number, an email or an account id in any request or reply answer', function (): void {
    $id = $this->request->id;
    signedInAs($this->matched)->postJson("/api/v1/requests/{$id}/replies", ['body' => 'أقدر أجيلك خلال ساعة.'])->assertCreated();
    $public = ServiceRequest::factory()->for($this->owner)->create(['area' => RequestArea::Marketplace, 'expires_at' => now()->addDays(7)]);
    $reply = signedInAs($this->rival)->postJson("/api/v1/requests/{$public->id}/replies", ['body' => 'عندي واحدة حالتها كويسة.'])->assertCreated();

    $answers = [
        $reply->getContent(),
        signedInAs($this->owner)->getJson("/api/v1/requests/{$id}")->assertOk()->getContent(),
        signedInAs($this->owner)->getJson('/api/v1/me/requests')->assertOk()->getContent(),
        signedInAs($this->matched)->getJson("/api/v1/requests/{$id}")->assertOk()->getContent(),
        signedInAs($this->matched)->getJson('/api/v1/requests/for-me')->assertOk()->getContent(),
        signedInAs($this->stranger)->getJson('/api/v1/requests/open')->assertOk()->getContent(),
        signedInAs($this->stranger)->getJson("/api/v1/requests/{$public->id}")->assertOk()->getContent(),
        signedInAs($this->owner)->postJson("/api/v1/requests/{$id}/close")->assertOk()->getContent(),
    ];

    foreach ($answers as $answer) {
        expect($answer)
            ->not->toContain('01012345678', '01112345678', '01212345678', '1012345678', '1112345678', '1212345678')
            ->not->toContain('@example.com', '"phone"', '"email"', '"user_id"')
            ->not->toContain($this->owner->id, $this->matched->id, $this->rival->id);
    }
});
