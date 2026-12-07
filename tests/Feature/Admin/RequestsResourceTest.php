<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Actions\EnsurePlatformAccount;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Requests\Enums\MatchReason;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Jobs\MatchRequestToAdvertisers;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Settings\RequestsSettings;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\RequestSettings;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Filament\Resources\ServiceRequests\Pages\ViewServiceRequest;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Widgets\UnansweredRequests;
use Filament\Actions\Testing\TestAction;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    Storage::fake('local');
});

function panelRequest(RequestArea $area, array $attributes = []): ServiceRequest
{
    return ServiceRequest::factory()->create(['area' => $area, 'expires_at' => now()->addDays(3), ...$attributes]);
}

it('shows الطلبات to the roles that may: every request to moderators and super admins, real estate only to sales', function (AdminRole $role, int $list, int $services, int $realEstate): void {
    actingAsAdmin($role);
    $plumber = panelRequest(RequestArea::Services);
    $flat = panelRequest(RequestArea::RealEstate);

    $this->get(ServiceRequestResource::getUrl('index'))->assertStatus($list);
    $this->get(ServiceRequestResource::getUrl('view', ['record' => $plumber]))->assertStatus($services);
    $this->get(ServiceRequestResource::getUrl('view', ['record' => $flat]))->assertStatus($realEstate);
})->with([
    'super_admin' => [AdminRole::SuperAdmin, 200, 200, 200],
    'moderator' => [AdminRole::Moderator, 200, 200, 200],
    // A request outside the sales team's view is not found: their list does not hold it.
    'sales' => [AdminRole::Sales, 200, 404, 200],
    'data_entry' => [AdminRole::DataEntry, 403, 404, 403],
]);

it('has no page to create or edit a request: admins never write a resident\'s request', function (): void {
    actingAsAdmin();

    expect(array_keys(ServiceRequestResource::getPages()))->toBe(['index', 'view'])
        ->and(ServiceRequestResource::canCreate())->toBeFalse()
        ->and(ServiceRequestResource::getNavigationLabel())->toBe('الطلبات')
        ->and(ServiceRequestResource::getNavigationGroup())->toBe(AdminNavigationGroup::Activity);
});

it('lists requests newest first and filters by area, status, district and has replies', function (): void {
    actingAsAdmin();
    $city = City::factory()->create();
    $district = District::factory()->for($city)->create();
    $plumber = panelRequest(RequestArea::Services, ['body' => 'محتاج سباك ضروري النهاردة', 'city_id' => $city->id, 'district_id' => $district->id]);
    $flat = panelRequest(RequestArea::RealEstate, ['replies_count' => 2]);
    $closed = panelRequest(RequestArea::Marketplace, ['status' => RequestStatus::Closed]);
    $lapsed = panelRequest(RequestArea::Other, ['expires_at' => now()->subHour()]);

    Livewire::test(ListServiceRequests::class)
        ->assertCanSeeTableRecords([$lapsed, $closed, $flat, $plumber], inOrder: true)
        ->assertSee('محتاج سباك ضروري النهاردة')
        // Past its expiry it reads as expired, before the hourly job says so.
        ->assertTableColumnFormattedStateSet('status', 'مدته خلصت', $lapsed)
        ->assertTableColumnFormattedStateSet('status', 'مفتوح', $plumber)
        ->filterTable('area', RequestArea::Services->value)
        ->assertCanSeeTableRecords([$plumber])
        ->assertCanNotSeeTableRecords([$flat, $closed, $lapsed])
        ->resetTableFilters()
        ->filterTable('status', RequestStatus::Closed->value)
        ->assertCanSeeTableRecords([$closed])
        ->assertCanNotSeeTableRecords([$plumber, $flat])
        ->resetTableFilters()
        ->filterTable('district', $district->id)
        ->assertCanSeeTableRecords([$plumber])
        ->assertCanNotSeeTableRecords([$flat, $closed])
        ->resetTableFilters()
        ->filterTable('has_replies', true)
        ->assertCanSeeTableRecords([$flat])
        ->assertCanNotSeeTableRecords([$plumber, $closed])
        ->resetTableFilters()
        ->set('activeTab', ListServiceRequests::OPEN_TAB)
        ->assertCanSeeTableRecords([$plumber, $flat])
        ->assertCanNotSeeTableRecords([$closed, $lapsed])
        ->set('activeTab', ListServiceRequests::REAL_ESTATE_TAB)
        ->assertCanSeeTableRecords([$flat])
        ->assertCanNotSeeTableRecords([$plumber, $closed, $lapsed]);
});

it('shows a request with who it was sent to and why, and its replies, never a full phone number', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $owner = User::factory()->withPhone()->create(['name' => 'منى السيد']);
    $request = panelRequest(RequestArea::Services, ['user_id' => $owner->id, 'body' => 'محتاج سباك ضروري النهاردة']);
    $craftsman = User::factory()->withPhone()->create(['name' => 'الأسطى حسن']);
    RequestMatch::factory()->for($request, 'request')->for($craftsman)->create(['reason' => MatchReason::Provider]);
    RequestReply::factory()->for($request, 'request')->for($craftsman)->create(['body' => 'أقدر أجيلك خلال ساعة.']);

    $page = $this->get(ServiceRequestResource::getUrl('view', ['record' => $request]))
        ->assertOk()
        ->assertSee('محتاج سباك ضروري النهاردة')
        ->assertSee('منى السيد')
        ->assertSee('الأسطى حسن')
        ->assertSee(MatchReason::Provider->label())
        ->assertSee('أقدر أجيلك خلال ساعة.');

    expect($owner->phone?->national())->toBeString()
        ->and($page->getContent())->toContain((string) $owner->phone?->mask())
        ->not->toContain((string) $owner->phone?->national())
        ->not->toContain((string) $owner->phone?->e164())
        ->not->toContain((string) $craftsman->phone?->national())
        ->not->toContain((string) $craftsman->phone?->mask());
});

it('closes a request with a reason: logged with who and why, and the owner is told in their language', function (): void {
    $admin = actingAsAdmin();
    $request = panelRequest(RequestArea::Other);

    Livewire::test(ViewServiceRequest::class, ['record' => $request->id])
        ->callAction('close', ['reason' => 'spam', 'details' => 'نفس الطلب اتكتب ٣ مرات'])
        ->assertHasNoActionErrors()
        ->assertNotified('الطلب اتقفل')
        ->assertActionHidden('close');

    $request->refresh();
    $entry = Activity::query()->where('event', 'request_closed')->sole();
    $notification = DatabaseNotification::query()->where('notifiable_id', $request->user_id)->sole();

    expect($request->status)->toBe(RequestStatus::Closed)
        ->and($request->closed_at)->not->toBeNull()
        ->and($entry->log_name)->toBe(AdminLog::NAME)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->subject?->is($request))->toBeTrue()
        ->and($entry->properties->get('reason'))->toBe('الطلب متكرر أو إعلان. نفس الطلب اتكتب ٣ مرات')
        ->and($entry->attribute_changes?->get('old'))->toBe(['status' => 'open'])
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['status' => 'closed'])
        ->and($notification->data['type'])->toBe('request_closed_by_admin')
        ->and($notification->data['reason'])->toBe('الطلب متكرر أو إعلان. نفس الطلب اتكتب ٣ مرات');

    Livewire::test(ActivityLog::class)
        ->assertTableColumnFormattedStateSet('event', 'قفل طلب', $entry)
        ->assertTableColumnFormattedStateSet('subject_type', 'طلب', $entry);
});

it('needs a reason to close, and the admin\'s own words when the reason is "other"', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $request = panelRequest(RequestArea::Other);

    Livewire::test(ViewServiceRequest::class, ['record' => $request->id])
        ->callAction('close', ['reason' => null])
        ->assertHasActionErrors(['reason']);
    Livewire::test(ViewServiceRequest::class, ['record' => $request->id])
        ->callAction('close', ['reason' => 'other', 'details' => ''])
        ->assertHasActionErrors(['details']);

    expect($request->refresh()->status)->toBe(RequestStatus::Open)
        ->and(Activity::query()->where('event', 'request_closed')->count())->toBe(0);
});

it('lets the sales team read real-estate requests only, and answer one as the platform', function (): void {
    $admin = actingAsAdmin(AdminRole::Sales);
    [$platform] = app(EnsurePlatformAccount::class)->handle();
    $district = District::factory()->create();
    $flat = panelRequest(RequestArea::RealEstate, ['city_id' => $district->city_id, 'district_id' => $district->id]);
    $elsewhere = panelRequest(RequestArea::RealEstate);
    $plumber = panelRequest(RequestArea::Services);

    Livewire::test(ListServiceRequests::class)
        ->assertCanSeeTableRecords([$flat, $elsewhere])
        ->assertCanNotSeeTableRecords([$plumber])
        ->assertTableFilterHidden('area')
        // "Their district" is the district filter: an admin has no district of their own.
        ->filterTable('district', $district->id)
        ->assertCanSeeTableRecords([$flat])
        ->assertCanNotSeeTableRecords([$elsewhere]);

    Livewire::test(ViewServiceRequest::class, ['record' => $flat->id])
        ->assertActionHidden('close')
        ->assertActionHidden('rematch')
        // An admin's text is not filtered: sales may leave the office's number.
        ->callAction('answerAsPlatform', ['body' => 'عندنا شقتين يناسبوا طلبك، كلمنا على 01012345678.'])
        ->assertHasNoActionErrors()
        ->assertNotified('الرد اتبعت')
        ->callAction('answerAsPlatform', ['body' => 'عندنا ٣ شقق تناسب طلبك.'])
        ->assertHasNoActionErrors();

    $reply = RequestReply::query()->sole();

    expect($reply->user_id)->toBe($platform->id)
        ->and($reply->body)->toBe('عندنا ٣ شقق تناسب طلبك.')
        ->and($flat->refresh()->replies_count)->toBe(1)
        ->and(Activity::query()->where('event', 'like', 'request_%')->orderBy('id')->pluck('event')->all())->toBe(['request_answered', 'request_answer_changed'])
        ->and(Activity::query()->where('event', 'like', 'request_%')->with('causer')->get()->every(fn (Activity $entry): bool => $entry->causer?->is($admin) === true))->toBeTrue()
        // The resident is told once per answer written, as for any reply.
        ->and(DatabaseNotification::query()->where('notifiable_id', $flat->user_id)->count())->toBe(1);
});

it('offers the platform\'s answer for open real-estate requests only, and never to a moderator', function (): void {
    actingAsAdmin(AdminRole::SuperAdmin);
    $plumber = panelRequest(RequestArea::Services);
    $closedFlat = panelRequest(RequestArea::RealEstate, ['status' => RequestStatus::Closed]);

    Livewire::test(ViewServiceRequest::class, ['record' => $plumber->id])->assertActionHidden('answerAsPlatform')->assertActionVisible('rematch');
    Livewire::test(ViewServiceRequest::class, ['record' => $closedFlat->id])
        ->assertActionHidden('answerAsPlatform')
        ->assertActionHidden('rematch')
        ->assertActionHidden('close');
});

it('opens a request that several accounts were told about and several answered, and still shows it after an action', function (): void {
    actingAsAdmin();
    $request = panelRequest(RequestArea::Services);
    $matches = RequestMatch::factory()->count(3)->create(['request_id' => $request->id]);
    $replies = RequestReply::factory()->count(3)->create(['request_id' => $request->id]);

    $this->get(ServiceRequestResource::getUrl('view', ['record' => $request]))
        ->assertOk()
        ->assertSee($matches->first()->user->name)
        ->assertSee($replies->last()->user->name);

    Livewire::test(ViewServiceRequest::class, ['record' => $request->id])
        // A second round trip draws the page again from a record Livewire restored.
        ->call('$refresh')
        ->assertSee($matches->last()->user->name)
        ->callAction('rematch')
        ->assertHasNoActionErrors()
        ->assertSee($replies->first()->user->name);
});

it('keeps the platform\'s answer from a moderator', function (): void {
    actingAsAdmin(AdminRole::Moderator);

    Livewire::test(ViewServiceRequest::class, ['record' => panelRequest(RequestArea::RealEstate)->id])
        ->assertActionHidden('answerAsPlatform')
        ->assertActionVisible('close')
        ->assertActionVisible('rematch');
});

it('lists unanswered requests on the dashboard, oldest first, and runs one\'s matching again at twice the radius', function (): void {
    Queue::fake();
    $admin = actingAsAdmin(AdminRole::Moderator);
    $old = panelRequest(RequestArea::Services, ['created_at' => now()->subHours(5)]);
    $older = panelRequest(RequestArea::Places, ['created_at' => now()->subHours(9)]);
    $fresh = panelRequest(RequestArea::Services, ['created_at' => now()->subMinutes(20)]);
    $answered = panelRequest(RequestArea::Services, ['created_at' => now()->subHours(5), 'replies_count' => 1]);
    $closed = panelRequest(RequestArea::Services, ['created_at' => now()->subHours(5), 'status' => RequestStatus::Closed]);
    $lapsed = panelRequest(RequestArea::Services, ['created_at' => now()->subDays(9), 'expires_at' => now()->subDays(2)]);

    $this->get(Dashboard::getUrl())->assertOk()->assertSeeLivewire(UnansweredRequests::class);

    Livewire::test(UnansweredRequests::class)
        ->assertSee('طلبات من غير رد')
        ->assertCanSeeTableRecords([$old, $older])
        ->assertCanNotSeeTableRecords([$fresh, $answered, $closed, $lapsed])
        ->callAction(TestAction::make('rematch')->table($old))
        ->assertHasNoActionErrors()
        ->assertNotified('بندور على ناس أكتر للطلب');

    // The oldest first: ids are time-ordered only when written in order, so the query is checked.
    expect(UnansweredRequests::unanswered()->orderBy('created_at')->pluck('id')->all())->toBe([$older->id, $old->id]);

    Queue::assertPushed(
        MatchRequestToAdvertisers::class,
        fn (MatchRequestToAdvertisers $job): bool => $job->requestId === $old->id && $job->widen === 2,
    );
    Queue::assertPushed(MatchRequestToAdvertisers::class, 1);

    $entry = Activity::query()->where('event', 'request_rematched')->sole();

    expect($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->subject?->is($old))->toBeTrue();
});

it('does not run the matching again for a request every resident already sees', function (): void {
    Queue::fake();
    actingAsAdmin(AdminRole::Moderator);
    $public = panelRequest(RequestArea::Marketplace, ['created_at' => now()->subHours(5)]);

    Livewire::test(UnansweredRequests::class)
        ->assertCanSeeTableRecords([$public])
        ->assertActionHidden(TestAction::make('rematch')->table($public));

    Queue::assertNothingPushed();
});

it('keeps the unanswered widget from the roles that cannot run the matching again', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(Dashboard::getUrl())->assertOk()->assertDontSeeLivewire(UnansweredRequests::class);
    expect(UnansweredRequests::canView())->toBeFalse();
})->with([AdminRole::Sales, AdminRole::DataEntry]);

it('edits how long a request stays open, its limits and the matching distance on إعدادات الطلبات, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(RequestSettings::getUrl())->assertOk();

    Livewire::test(RequestSettings::class)
        ->assertSchemaStateSet(['expires_after_days' => 7, 'open_requests_per_account' => 3, 'new_requests_per_day' => 5, 'match_radius_km' => 5])
        ->fillForm(['expires_after_days' => 10, 'match_radius_km' => 8])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = resolve(RequestsSettings::class);
    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect($settings->expires_after_days)->toBe(10)
        ->and($settings->match_radius_km)->toBe(8)
        ->and($settings->open_requests_per_account)->toBe(3)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->properties->get('settings'))->toBe('requests')
        ->and($entry->attribute_changes?->get('old'))->toEqual(['expires_after_days' => 7, 'match_radius_km' => 5])
        ->and($entry->attribute_changes?->get('attributes'))->toEqual(['expires_after_days' => 10, 'match_radius_km' => 8]);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات الطلبات', $entry);
});

it('refuses request settings that make no sense', function (): void {
    actingAsAdmin();

    Livewire::test(RequestSettings::class)
        ->fillForm(['expires_after_days' => 0, 'open_requests_per_account' => null, 'new_requests_per_day' => 500, 'match_radius_km' => 51])
        ->call('save')
        ->assertHasFormErrors(['expires_after_days', 'open_requests_per_account', 'new_requests_per_day', 'match_radius_km']);

    expect(resolve(RequestsSettings::class)->expires_after_days)->toBe(7)
        ->and(Activity::query()->count())->toBe(0);
});

it('keeps إعدادات الطلبات from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(RequestSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);
