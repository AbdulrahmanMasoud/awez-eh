<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\DecideReports;
use App\Domains\Moderation\Enums\ReportDecision;
use App\Domains\Moderation\Enums\ReportStatus;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Models\Report;
use App\Domains\Moderation\Settings\ModerationSettings;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Actions\MatchRequest;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->owner = User::factory()->withPhone()->create();
    $this->request = ServiceRequest::factory()->for($this->owner)->create(['area' => RequestArea::Other, 'expires_at' => now()->addDays(7)]);
    $this->reporter = User::factory()->withPhone()->create();
});

function sendReport(User $reporter, string $type, string $id, array $more = []): TestResponse
{
    Sanctum::actingAs($reporter);

    return test()->postJson('/api/v1/reports', ['type' => $type, 'id' => $id, 'reason' => 'spam', ...$more]);
}

it('stores a report of something the caller can see', function (): void {
    sendReport($this->reporter, 'request', $this->request->id, ['note' => '  نفس الطلب متكرر كل يوم.  '])
        ->assertCreated()
        ->assertJsonPath('data.type', 'request')
        ->assertJsonPath('data.reported_id', $this->request->id)
        ->assertJsonPath('data.reason', 'spam')
        ->assertJsonPath('data.note', 'نفس الطلب متكرر كل يوم.')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.decided_at', null);

    expect(Report::query()->sole()->user_id)->toBe($this->reporter->id);
});

it('takes one open report per reporter and item', function (): void {
    sendReport($this->reporter, 'request', $this->request->id)->assertCreated();
    sendReport($this->reporter, 'request', $this->request->id)->assertConflict()->assertJsonPath('code', 'already_reported');

    expect(Report::query()->count())->toBe(1);
});

it('needs a confirmed number', function (): void {
    sendReport(User::factory()->create(), 'request', $this->request->id)->assertForbidden()->assertJsonPath('code', 'phone_required');
});

it('answers as missing for what the caller cannot see, their own content, and unknown ids', function (): void {
    $matchedOnly = ServiceRequest::factory()->for($this->owner)->create(['area' => RequestArea::Services, 'expires_at' => now()->addDays(7)]);
    $draft = Property::factory()->for($this->owner)->create();
    $published = Property::factory()->for($this->owner)->published()->create();

    // A services request the reporter was not matched to does not exist for them.
    sendReport($this->reporter, 'request', $matchedOnly->id)->assertNotFound();
    sendReport($this->reporter, 'property', $draft->id)->assertNotFound();
    sendReport($this->reporter, 'property', '019ac6a0-11aa-7b22-8c33-4d55e66f7a01')->assertNotFound();
    // Nobody reports their own.
    sendReport($this->owner, 'request', $this->request->id)->assertNotFound();
    sendReport($this->owner, 'property', $published->id)->assertNotFound();
    sendReport($this->owner, 'user', $this->owner->id)->assertNotFound();

    expect(Report::query()->count())->toBe(0);
});

it('refuses a report that is not well formed', function (array $body, string $field): void {
    Sanctum::actingAs($this->reporter);

    $this->postJson('/api/v1/reports', ['type' => 'request', 'id' => $this->request->id, 'reason' => 'spam', ...$body])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'an unknown type' => [['type' => 'booking'], 'type'],
    'an id that is not one' => [['id' => 'abc'], 'id'],
    'an unknown reason' => [['reason' => 'boring'], 'reason'],
    'a note too long' => [['note' => str_repeat('ا', 501)], 'note'],
]);

it('limits how many reports an account sends in a day', function (): void {
    ModerationSettings::fake(['reports_per_day' => 2, 'hide_after_reports' => 3]);
    $properties = Property::factory()->count(3)->published()->create();

    sendReport($this->reporter, 'property', $properties[0]->id)->assertCreated();
    sendReport($this->reporter, 'property', $properties[1]->id)->assertCreated();
    sendReport($this->reporter, 'property', $properties[2]->id)->assertUnprocessable()->assertJsonPath('code', 'too_many_reports')->assertJsonPath('errors.limit', 2);

    $this->travel(25)->hours();
    sendReport($this->reporter, 'property', $properties[2]->id)->assertCreated();
});

it('hides a request at once when three accounts with confirmed numbers report it', function (): void {
    $reader = User::factory()->withPhone()->create();

    sendReport($this->reporter, 'request', $this->request->id)->assertCreated();
    sendReport(User::factory()->withPhone()->create(), 'request', $this->request->id)->assertCreated();
    expect($this->request->refresh()->isHidden())->toBeFalse();

    sendReport(User::factory()->withPhone()->create(), 'request', $this->request->id)->assertCreated();
    expect($this->request->refresh()->isHidden())->toBeTrue();

    // Gone from the feed and from its page for everyone but its owner, and it takes no reply.
    Sanctum::actingAs($reader);
    $this->getJson('/api/v1/requests/open')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/requests/{$this->request->id}")->assertNotFound();
    $this->postJson("/api/v1/requests/{$this->request->id}/replies", ['body' => 'أقدر أساعدك في ده.'])->assertNotFound();

    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/requests/{$this->request->id}")->assertOk()->assertJsonPath('data.hidden', true);
});

it('does not count the reports of an account whose number is no longer confirmed', function (): void {
    foreach (range(1, 3) as $index) {
        Report::factory()->for(User::factory())->create(['reportable_type' => 'request', 'reportable_id' => $this->request->id]);
    }

    sendReport($this->reporter, 'request', $this->request->id)->assertCreated();

    expect($this->request->refresh()->isHidden())->toBeFalse();
});

it('never hides reviewed content by reports alone', function (): void {
    $property = Property::factory()->published()->create();

    foreach (range(1, 5) as $index) {
        sendReport(User::factory()->withPhone()->create(), 'property', $property->id)->assertCreated();
    }

    $this->getJson("/api/v1/properties/{$property->id}")->assertOk();
});

it('lets the owner of a request report a reply, and a moderator hide and restore it with the count', function (): void {
    $replier = User::factory()->withPhone()->create();
    $reply = RequestReply::factory()->for($this->request, 'request')->for($replier)->create();
    $this->request->forceFill(['replies_count' => 1])->save();
    $moderator = User::factory()->admin()->create();

    // Only the request's owner reads a reply, so only they can report it.
    sendReport($this->reporter, 'request_reply', $reply->id)->assertNotFound();
    sendReport($this->owner, 'request_reply', $reply->id)->assertCreated();

    app(DecideReports::class)->handle(Report::query()->sole(), $moderator, ReportDecision::Act, 'كلام مسيء');

    expect($reply->refresh()->isHidden())->toBeTrue()
        ->and($this->request->refresh()->replies_count)->toBe(0)
        ->and(Report::query()->sole()->status)->toBe(ReportStatus::Resolved);

    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/requests/{$this->request->id}")->assertOk()->assertJsonCount(0, 'data.replies');
    // Its author still reads it, marked.
    Sanctum::actingAs($replier);
    $this->getJson("/api/v1/requests/{$this->request->id}")->assertOk()->assertJsonPath('data.my_reply.hidden', true);

    sendReport($this->owner, 'request_reply', $reply->id)->assertNotFound();
});

it('decides every open report of an item at once, tells each reporter, and logs it', function (): void {
    $moderator = User::factory()->admin()->create();
    $second = User::factory()->withPhone()->create();
    sendReport($this->reporter, 'request', $this->request->id)->assertCreated();
    sendReport($second, 'request', $this->request->id)->assertCreated();

    $decided = app(DecideReports::class)->handle(Report::query()->firstOrFail(), $moderator, ReportDecision::Act, 'طلب مخالف');

    expect($decided)->toBe(2)
        ->and(Report::query()->where('status', ReportStatus::Resolved)->where('resolved_by', $moderator->id)->whereNotNull('resolved_at')->count())->toBe(2)
        ->and($this->request->refresh()->status)->toBe(RequestStatus::Closed)
        ->and($this->reporter->notifications()->sole()->data['type'])->toBe('report_reviewed')
        ->and($second->notifications()->sole()->data['type'])->toBe('report_reviewed')
        // The owner hears why it was closed; a reporter never does.
        ->and($this->reporter->notifications()->sole()->data)->not->toHaveKey('reason')
        ->and($this->owner->notifications()->sole()->data['reason'])->toBe('طلب مخالف')
        ->and(Activity::query()->where('log_name', 'admin')->where('event', 'reports_resolved')->sole()->causer_id)->toBe($moderator->id);

    // Decided already: a second decision has nothing to decide.
    expect(fn () => app(DecideReports::class)->handle(Report::query()->firstOrFail(), $moderator, ReportDecision::Dismiss))
        ->toThrow(ActionNotAllowed::class);
});

it('restores a hidden request when its reports are dismissed', function (): void {
    $moderator = User::factory()->admin()->create();
    foreach (range(1, 3) as $index) {
        sendReport(User::factory()->withPhone()->create(), 'request', $this->request->id)->assertCreated();
    }
    expect($this->request->refresh()->isHidden())->toBeTrue();

    app(DecideReports::class)->handle(Report::query()->firstOrFail(), $moderator, ReportDecision::Dismiss);

    expect($this->request->refresh()->isHidden())->toBeFalse()
        ->and($this->request->status)->toBe(RequestStatus::Open)
        ->and(Report::query()->where('status', ReportStatus::Dismissed)->count())->toBe(3);

    Sanctum::actingAs($this->reporter);
    $this->getJson('/api/v1/requests/open')->assertOk()->assertJsonCount(1, 'data');
    // Decided, so the same reporter may report it again if it goes wrong again.
    sendReport(User::query()->findOrFail(Report::query()->firstOrFail()->user_id), 'request', $this->request->id)->assertCreated();
});

it('needs a reason to act, and can suspend the account behind the item', function (): void {
    $moderator = User::factory()->admin()->create();
    $craftsman = Provider::factory()->published()->create();
    sendReport($this->reporter, 'provider', $craftsman->id)->assertCreated();

    expect(fn () => app(DecideReports::class)->handle(Report::query()->sole(), $moderator, ReportDecision::Act, '  '))
        ->toThrow(ReasonRequired::class);

    app(DecideReports::class)->handle(Report::query()->sole(), $moderator, ReportDecision::Act, 'نصب على العملاء', suspendOwner: true);

    expect($craftsman->refresh()->contentState()->status->isPublic())->toBeFalse()
        ->and($craftsman->user->refresh()->isActive())->toBeFalse();
});

it('reports an account, which a moderator suspends', function (): void {
    $moderator = User::factory()->admin()->create();
    sendReport($this->reporter, 'user', $this->owner->id)->assertCreated();
    // An admin is not reported.
    sendReport($this->reporter, 'user', $moderator->id)->assertNotFound();

    app(DecideReports::class)->handle(Report::query()->sole(), $moderator, ReportDecision::Act, 'إزعاج متكرر');

    expect($this->owner->refresh()->isActive())->toBeFalse();
});

it('lists my reports and their outcome, and nobody else\'s', function (): void {
    $moderator = User::factory()->admin()->create();
    sendReport($this->reporter, 'request', $this->request->id)->assertCreated();
    sendReport(User::factory()->withPhone()->create(), 'request', $this->request->id)->assertCreated();
    app(DecideReports::class)->handle(Report::query()->firstOrFail(), $moderator, ReportDecision::Act, 'طلب مخالف');

    Sanctum::actingAs($this->reporter);
    $mine = $this->getJson('/api/v1/me/reports')->assertOk()->assertJsonCount(1, 'data')->json('data.0');

    expect($mine['status'])->toBe('resolved')
        ->and($mine['decided_at'])->not->toBeNull()
        ->and(array_keys($mine))->toBe(['id', 'type', 'reported_id', 'reason', 'note', 'status', 'created_at', 'decided_at']);

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/me/reports')->assertOk()->assertJsonCount(0, 'data');
});

it('tells nobody of a hidden request, finds it in no feed search and takes no reply to it', function (): void {
    $trade = Trade::factory()->create();
    $pin = new Point(30.3705, 30.5085);
    $craftsman = Provider::factory()->published()->withTrade($trade)->create(['location' => $pin, 'service_radius_m' => 5000]);
    $matched = ServiceRequest::factory()->create(['area' => RequestArea::Services, 'trade_id' => $trade->id, 'location' => $pin, 'expires_at' => now()->addDays(7), 'hidden_at' => now()]);
    $public = ServiceRequest::factory()->create(['area' => RequestArea::Other, 'body' => 'محتاج حد يشيل عفش بكرة الصبح', 'expires_at' => now()->addDays(7), 'hidden_at' => now()]);

    expect(app(MatchRequest::class)->handle($matched->id))->toBe(0)
        ->and(RequestMatch::query()->count())->toBe(0);

    Sanctum::actingAs($craftsman->user()->sole());
    $this->getJson('/api/v1/requests/open?q='.urlencode('عفش'))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/requests/{$public->id}")->assertNotFound();
    $this->postJson("/api/v1/requests/{$public->id}/replies", ['body' => 'أقدر أساعدك في ده.'])->assertNotFound();

    // Its owner still reads it, and sees that it is hidden.
    Sanctum::actingAs($public->user()->sole());
    $this->getJson("/api/v1/requests/{$public->id}")->assertOk()->assertJsonPath('data.hidden', true);
});
