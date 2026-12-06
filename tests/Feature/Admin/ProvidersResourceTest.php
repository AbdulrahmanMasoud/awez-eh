<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Enums\UserLocale;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Actions\ApproveProvider;
use App\Domains\Services\Actions\RequestVerification;
use App\Domains\Services\Enums\PriceUnit;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\ProviderPrice;
use App\Domains\Services\Models\Trade;
use App\Filament\Pages\ReviewQueue;
use App\Filament\Resources\Providers\Pages\ListProviders;
use App\Filament\Resources\Providers\Pages\ViewProvider;
use App\Filament\Resources\Providers\ProviderResource;
use App\Filament\Review\ReviewKinds;
use App\Filament\Widgets\PendingReview;
use Brick\Money\Money;
use Filament\Actions\Testing\TestAction;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    Storage::fake('local');
});

/**
 * A craftsman who asked for the badge, with the ID images stored as the API stores them.
 */
function craftsmanAskingForBadge(?User $owner = null): Provider
{
    $provider = Provider::factory()->for($owner ?? User::factory()->withPhone())->published()->create();

    return app(RequestVerification::class)->handle($provider, $provider->user, [
        RequestVerification::FRONT => Images::file(Images::jpeg()),
        RequestVerification::BACK => Images::file(Images::jpeg()),
    ]);
}

it('shows الصنايعية to the roles that may: moderators and super admins act, data entry reads', function (AdminRole $role, int $status): void {
    actingAsAdmin($role);
    $provider = Provider::factory()->create();

    $this->get(ProviderResource::getUrl('index'))->assertStatus($status);
    $this->get(ProviderResource::getUrl('view', ['record' => $provider]))->assertStatus($status);
})->with([
    'super_admin' => [AdminRole::SuperAdmin, 200],
    'moderator' => [AdminRole::Moderator, 200],
    'data_entry' => [AdminRole::DataEntry, 200],
    'sales' => [AdminRole::Sales, 403],
]);

it('has no page to create or edit a craftsman: admins never write a craftsman\'s text', function (): void {
    actingAsAdmin();

    expect(array_keys(ProviderResource::getPages()))->toBe(['index', 'view'])
        ->and(ProviderResource::canCreate())->toBeFalse();
});

it('lists craftsmen with a tab per status and the filters of the brief: trade, district, verified', function (): void {
    actingAsAdmin();
    $city = City::factory()->create();
    $district = District::factory()->for($city)->create();
    $plumber = Trade::factory()->create(['name_ar' => 'سباك']);
    $pending = Provider::factory()->withTrade()->create();
    $published = Provider::factory()->withTrade($plumber)->published()->create(['display_name' => 'الأسطى محمود السباك']);
    $verified = Provider::factory()->recycle($city)->withTrade()->published()->verified()->create(['district_id' => $district->id]);

    Livewire::test(ListProviders::class)
        ->assertCanSeeTableRecords([$pending, $published, $verified])
        ->assertSee('الأسطى محمود السباك')
        ->assertSee('سباك')
        ->set('activeTab', 'pending_review')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$published, $verified])
        ->set('activeTab', 'all')
        ->filterTable('verification', 'verified')
        ->assertCanSeeTableRecords([$verified])
        ->assertCanNotSeeTableRecords([$published, $pending])
        ->resetTableFilters()
        ->filterTable('trade', [$plumber->id])
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$pending, $verified])
        ->resetTableFilters()
        ->filterTable('district', $district->id)
        ->assertCanSeeTableRecords([$verified])
        ->assertCanNotSeeTableRecords([$pending, $published]);
});

it('gives those who decide them a tab طلبات التوثيق: the requests waiting, oldest first', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $newer = Provider::factory()->published()->verificationPending()->create(['verification_requested_at' => Date::now()->subHour()]);
    $older = Provider::factory()->published()->verificationPending()->create(['verification_requested_at' => Date::now()->subDays(3)]);
    $verified = Provider::factory()->published()->verified()->create();
    $never = Provider::factory()->published()->create();
    $closed = Provider::factory()->inStatus(ContentStatus::Archived)->verificationPending()->create();

    $page = Livewire::test(ListProviders::class);

    expect(array_keys($page->instance()->getTabs()))->toContain(ListProviders::VERIFICATION_TAB)
        ->and($page->instance()->getTabs()[ListProviders::VERIFICATION_TAB]->getBadge())->toEqual(2);

    $page->assertSee('طلبات التوثيق')
        ->set('activeTab', ListProviders::VERIFICATION_TAB)
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
        ->assertCanNotSeeTableRecords([$verified, $never, $closed]);
});

it('keeps طلبات التوثيق from data entry', function (): void {
    actingAsAdmin(AdminRole::DataEntry);
    Provider::factory()->published()->verificationPending()->create();

    $page = Livewire::test(ListProviders::class)->assertDontSee('طلبات التوثيق');

    expect(array_keys($page->instance()->getTabs()))->not->toContain(ListProviders::VERIFICATION_TAB);
});

it('shows a craftsman\'s page: prices, pin, masked owner, verification and status history', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $owner = User::factory()->withPhone('01012345678')->create(['name' => 'محمود عبد الله']);
    $provider = Provider::factory()->for($owner)->withTrade(Trade::factory()->create(['name_ar' => 'سباك']))->create([
        'display_name' => 'الأسطى محمود السباك', 'service_radius_m' => 12_000, 'rating_sum' => 106, 'rating_count' => 23,
    ]);
    ProviderPrice::factory()->for($provider)->create(['label' => 'تغيير خلاط', 'price_from' => Money::of(150, 'EGP'), 'price_to' => Money::of('250.50', 'EGP'), 'unit' => PriceUnit::Job]);
    app(ApproveProvider::class)->handle($provider, $moderator);

    $this->get(ProviderResource::getUrl('view', ['record' => $provider]))
        ->assertOk()
        ->assertSee('الأسطى محمود السباك')
        ->assertSee('سباك')
        ->assertSee('تغيير خلاط')
        ->assertSee('150.00')
        ->assertSee('250.50')
        ->assertSee('المقطوعية')
        ->assertSee('12 كم')
        ->assertSee('4.6 (23)')
        ->assertSee('محمود عبد الله')
        ->assertSee('010*****678')
        ->assertDontSee('01012345678')
        ->assertSee((string) $provider->location?->latitude)
        ->assertSee('مش موثّق')
        // The history: the approval, by whom.
        ->assertSee('موافقة')
        ->assertSee($moderator->name);
});

it('writes no Arabic-Indic digit on a craftsman\'s page', function (): void {
    actingAsAdmin();
    $provider = Provider::factory()->published()->verified()->create(['rating_sum' => 45, 'rating_count' => 10, 'jobs_done' => 1234]);
    ProviderPrice::factory()->for($provider)->create();

    expect($this->get(ProviderResource::getUrl('view', ['record' => $provider]))->assertOk()->getContent())->not->toMatch('/[٠-٩]/u');
});

it('offers a moderator only the moves the status machine allows now', function (ContentStatus $status, array $visible, array $hidden): void {
    actingAsAdmin(AdminRole::Moderator);
    $provider = Provider::factory()->inStatus($status)->create();
    $page = Livewire::test(ViewProvider::class, ['record' => $provider->getRouteKey()]);

    foreach ($visible as $action) {
        $page->assertActionVisible($action);
    }

    foreach ($hidden as $action) {
        $page->assertActionHidden($action);
    }
})->with([
    'pending review' => [ContentStatus::PendingReview, ['approve', 'reject'], ['takeDown']],
    'published' => [ContentStatus::Published, ['takeDown'], ['approve', 'reject']],
    'paused' => [ContentStatus::Paused, [], ['approve', 'reject', 'takeDown']],
    'archived' => [ContentStatus::Archived, [], ['approve', 'reject', 'takeDown']],
]);

it('approves, rejects and takes down from the page, through the Actions, into the log', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $approved = Provider::factory()->create();
    $rejected = Provider::factory()->for(User::factory()->state(['locale' => UserLocale::English]))->create();
    $takenDown = Provider::factory()->published()->create();

    Livewire::test(ViewProvider::class, ['record' => $approved->getRouteKey()])->callAction('approve')->assertHasNoErrors();
    Livewire::test(ViewProvider::class, ['record' => $rejected->getRouteKey()])
        ->callAction('reject', ['reason' => null])->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(ViewProvider::class, ['record' => $rejected->getRouteKey()])
        ->callAction('reject', ['reason' => 'missing_details', 'details' => 'Add your prices.'])->assertHasNoFormErrors();
    Livewire::test(ViewProvider::class, ['record' => $takenDown->getRouteKey()])
        ->callAction('takeDown', ['reason' => 'contact_in_text'])->assertHasNoFormErrors();

    expect($approved->refresh()->status)->toBe(ContentStatus::Published)
        ->and($rejected->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($rejected->rejection_reason)->toBe('Details are missing. Add your prices.')
        ->and($takenDown->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($takenDown->rejection_reason)->toBe('فيه رقم تليفون أو وسيلة تواصل في الوصف.')
        ->and(Activity::query()->where('log_name', AdminLog::NAME)->where('subject_type', 'provider')->orderBy('id')->pluck('event')->all())->toBe(['approve', 'reject', 'take_down'])
        ->and(Activity::query()->where('log_name', AdminLog::NAME)->where('subject_type', 'provider')->get()->every(fn (Activity $entry): bool => $entry->causer_id === $moderator->id))->toBeTrue();
});

it('lets data entry read and nothing else', function (): void {
    actingAsAdmin(AdminRole::DataEntry);
    $provider = craftsmanAskingForBadge();
    $provider->forceFill(['status' => ContentStatus::PendingReview])->save();

    Livewire::test(ViewProvider::class, ['record' => $provider->getRouteKey()])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject')
        ->assertActionHidden('revealOwnerPhone')
        ->assertActionHidden('openVerificationDocument')
        ->assertActionHidden('approveVerification')
        ->assertActionHidden('rejectVerification');
});

it('shows a craftsman\'s number to those allowed any account\'s number, logged without the number', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $provider = Provider::factory()->for(User::factory()->withPhone('01012345678'))->create();

    Livewire::test(ViewProvider::class, ['record' => $provider->getRouteKey()])
        ->callAction('revealOwnerPhone')
        ->assertNotified((string) __('admin.users.actions.revealed_phone', ['phone' => '01012345678']));

    $entry = Activity::query()->where('event', 'phone_revealed')->sole();

    expect($entry->causer?->is($moderator))->toBeTrue()
        ->and($entry->subject_type)->toBe('provider')
        ->and(json_encode($entry->toArray()))->not->toContain('1012345678');
});

it('opens an ID image through a signed link, logged', function (): void {
    // The real local driver in a folder of its own: Storage::fake() would give unsigned URLs.
    $root = storage_path('framework/testing/private-'.Str::uuid());
    config(['filesystems.disks.local.root' => $root]);
    Storage::forgetDisk('local');
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $provider = craftsmanAskingForBadge();
    $front = $provider->getMedia(Provider::VERIFICATION_DOCUMENTS)->first();
    Activity::query()->delete();

    $component = Livewire::test(ViewProvider::class, ['record' => $provider->getRouteKey()])
        ->assertActionVisible('openVerificationDocument')
        ->callAction('openVerificationDocument', ['document' => (string) $front?->getKey()])
        ->assertHasNoFormErrors();

    $entry = Activity::query()->where('event', 'viewed_private_media')->sole();

    expect(json_encode($component->effects['xjs'] ?? []))->toContain('signature')->toContain('expires')
        ->and($entry->causer?->is($moderator))->toBeTrue()
        ->and($entry->subject_id)->toBe($front?->getKey())
        ->and($front)->toBeInstanceOf(Media::class);

    File::deleteDirectory($root);
});

it('hides the ID button when there are no images, and refuses an image that is not this craftsman\'s', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $none = Provider::factory()->published()->create();
    $asked = craftsmanAskingForBadge();
    $other = craftsmanAskingForBadge();

    Livewire::test(ViewProvider::class, ['record' => $none->getRouteKey()])->assertActionHidden('openVerificationDocument');

    Livewire::test(ViewProvider::class, ['record' => $asked->getRouteKey()])
        ->callAction('openVerificationDocument', ['document' => (string) $other->getMedia(Provider::VERIFICATION_DOCUMENTS)->first()?->getKey()])
        ->assertHasFormErrors(['document']);

    expect(Activity::query()->where('event', 'viewed_private_media')->count())->toBe(0)
        ->and(__('admin.providers.documents.front'))->toBe('وش البطاقة')
        ->and(__('admin.providers.documents.back'))->toBe('ضهر البطاقة')
        ->and(__('admin.providers.documents.holding'))->toBe('الصنايعي ماسك البطاقة');
});

it('verifies a craftsman from their page: the badge, the log, the notification', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $provider = craftsmanAskingForBadge();

    Livewire::test(ViewProvider::class, ['record' => $provider->getRouteKey()])
        ->assertActionVisible('approveVerification')
        ->assertActionVisible('rejectVerification')
        ->callAction('approveVerification')
        ->assertHasNoErrors()
        ->assertNotified((string) __('admin.providers.verification_approved'))
        ->assertActionHidden('approveVerification')
        ->assertActionHidden('rejectVerification');

    expect($provider->refresh()->verification)->toBe(ProviderVerification::Verified)
        ->and($provider->verification_decided_by)->toBe($moderator->id)
        ->and(Activity::query()->where('event', 'verification_approved')->sole()->causer?->is($moderator))->toBeTrue()
        ->and(DatabaseNotification::query()->sole()->data['type'])->toBe('provider_verification_verified');

    $this->get(ProviderResource::getUrl('view', ['record' => $provider]))->assertSee('موثّق')->assertSee('توثيق');
});

it('refuses a verification with a listed reason or free text, in the craftsman\'s language', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $arabic = craftsmanAskingForBadge();
    $english = craftsmanAskingForBadge(User::factory()->withPhone()->create(['locale' => UserLocale::English]));

    Livewire::test(ViewProvider::class, ['record' => $arabic->getRouteKey()])
        ->callAction('rejectVerification', ['reason' => null])
        ->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(ViewProvider::class, ['record' => $arabic->getRouteKey()])
        ->callAction('rejectVerification', ['reason' => 'other', 'details' => ''])
        ->assertHasFormErrors(['details' => 'required']);
    Livewire::test(ViewProvider::class, ['record' => $arabic->getRouteKey()])
        ->callAction('rejectVerification', ['reason' => 'name_mismatch', 'details' => 'اكتب اسمك زي البطاقة.'])
        ->assertHasNoFormErrors();
    Livewire::test(ViewProvider::class, ['record' => $english->getRouteKey()])
        ->callAction('rejectVerification', ['reason' => 'expired_id'])
        ->assertHasNoFormErrors();

    expect($arabic->refresh()->verification)->toBe(ProviderVerification::Rejected)
        ->and($arabic->verification_rejection_reason)->toBe('الاسم في البطاقة مش مطابق لاسم الملف. اكتب اسمك زي البطاقة.')
        ->and($english->refresh()->verification_rejection_reason)->toBe('The ID has expired.')
        ->and(DatabaseNotification::query()->where('notifiable_id', $english->user_id)->sole()->data)->toMatchArray([
            'type' => 'provider_verification_rejected',
            'title' => 'Your verification was refused',
            'reason' => 'The ID has expired.',
        ]);
});

it('offers no decision when no request waits', function (ProviderVerification $verification): void {
    actingAsAdmin(AdminRole::Moderator);
    $provider = Provider::factory()->published()->create(['verification' => $verification]);

    Livewire::test(ViewProvider::class, ['record' => $provider->getRouteKey()])
        ->assertActionHidden('approveVerification')
        ->assertActionHidden('rejectVerification');
})->with([ProviderVerification::Unverified, ProviderVerification::Verified, ProviderVerification::Rejected]);

it('registers صنايعية in المراجعة, beside العقارات, for those who review', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $dataEntry = User::factory()->admin(AdminRole::DataEntry)->create();

    expect(array_keys(resolve(ReviewKinds::class)->for($moderator)))->toBe(['properties', 'providers', 'places', 'used_items'])
        ->and(resolve(ReviewKinds::class)->for($moderator)['providers']->label())->toBe('الصنايعية')
        ->and(resolve(ReviewKinds::class)->for($dataEntry))->toBe([]);
});

it('reviews craftsmen in the queue: oldest first, approve in one click, reject with a reason, flags', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $newer = Provider::factory()->create(['created_at' => Date::now()->subHour(), 'display_name' => 'الأسطى الجديد']);
    $older = Provider::factory()->verificationPending()->create(['created_at' => Date::now()->subDays(2), 'display_name' => 'الأسطى القديم']);
    $published = Provider::factory()->published()->create();
    Property::factory()->count(2)->create();

    $queue = Livewire::test(ReviewQueue::class, ['kind' => 'providers'])
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
        ->assertCanNotSeeTableRecords([$published])
        ->assertSee('الأسطى القديم')
        ->assertSee('طلب توثيق مستني');

    expect(ReviewQueue::getNavigationBadge())->toBe('4');

    $queue->callAction(TestAction::make('approve')->table($older))->assertHasNoErrors()->assertCanNotSeeTableRecords([$older]);
    $queue->callAction(TestAction::make('reject')->table($newer), ['reason' => 'unclear_photos'])->assertHasNoFormErrors();

    expect($older->refresh()->status)->toBe(ContentStatus::Published)
        ->and($older->reviewed_by)->toBe($moderator->id)
        // Publishing the profile decides nothing about the badge.
        ->and($older->verification)->toBe(ProviderVerification::Pending)
        ->and($newer->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($newer->rejection_reason)->toBe('الصور مش واضحة.')
        ->and(ReviewQueue::getNavigationBadge())->toBe('2');
});

it('shows craftsmen in the dashboard\'s محتاج قرارك too', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $provider = Provider::factory()->create();

    Livewire::test(PendingReview::class, ['kind' => 'providers'])
        ->assertCanSeeTableRecords([$provider])
        ->callAction(TestAction::make('approve')->table($provider))
        ->assertHasNoErrors();

    expect($provider->refresh()->status)->toBe(ContentStatus::Published);
});
