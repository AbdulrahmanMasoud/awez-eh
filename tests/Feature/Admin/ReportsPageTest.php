<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Enums\UserStatus;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Enums\ReportReason;
use App\Domains\Moderation\Enums\ReportStatus;
use App\Domains\Moderation\Models\Report;
use App\Domains\Moderation\Notifications\ReportReviewed;
use App\Domains\Moderation\Settings\ModerationSettings;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\Reports;
use App\Filament\Pages\ReportSettings;
use App\Filament\Widgets\OverviewStats;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->withoutVite();
});

/**
 * Open reports of an item, each from another resident.
 *
 * @return list<Report>
 */
function reportsOf(Model $item, int $count = 1): array
{
    return Report::factory()->count($count)->create([
        'reportable_type' => $item->getMorphClass(),
        'reportable_id' => $item->getKey(),
        'reason' => ReportReason::Scam,
        'note' => 'طلب عربون قبل المعاينة.',
    ])->all();
}

it('opens for moderators and super admins only', function (AdminRole $role, int $status): void {
    actingAsAdmin($role);

    $this->get(Reports::getUrl())->assertStatus($status);
})->with([
    [AdminRole::SuperAdmin, 200],
    [AdminRole::Moderator, 200],
    [AdminRole::DataEntry, 403],
    [AdminRole::Sales, 403],
]);

it('gives the permissions to the right roles by default', function (): void {
    expect(AdminPermissions::defaultsFor(AdminRole::Moderator))->toContain('View:Reports')->not->toContain('View:ReportSettings')
        ->and(AdminPermissions::defaultsFor(AdminRole::SuperAdmin))->toContain('View:Reports', 'View:ReportSettings')
        ->and(AdminPermissions::defaultsFor(AdminRole::Sales))->not->toContain('View:Reports')
        ->and(AdminPermissions::defaultsFor(AdminRole::DataEntry))->not->toContain('View:Reports');
});

it('lists each reported item once, the most reported first, with its owner\'s number masked', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $seller = User::factory()->withPhone('01098765432')->create(['name' => 'سيد البائع']);
    $item = UsedItem::factory()->for($seller)->published()->create(['title' => 'غسالة توشيبا']);
    $request = ServiceRequest::factory()->create(['area' => RequestArea::Other, 'body' => 'محتاج حد يشيل عفش بكرة الصبح']);
    reportsOf($item);
    reportsOf($request, 3);
    // Decided already: not in the queue.
    Report::factory()->create(['status' => ReportStatus::Dismissed]);

    $page = Livewire::test(Reports::class)->assertOk();
    $rows = $page->instance()->getTableRecords()->map(fn (Report $row): array => [$row->reportable_type, $row->reportable_id, (int) $row->getAttribute('reports_count')])->values()->all();

    expect($rows)->toBe([['request', $request->id, 3], ['used_item', $item->id, 1]])
        ->and(Reports::getNavigationBadge())->toBe('2');

    $html = $page->html();

    expect($html)->toContain('غسالة توشيبا')->toContain('سيد البائع')->toContain('محتاج حد يشيل عفش')
        ->not->toContain('01098765432')->not->toContain('1098765432');
});

it('shows the reports of an item with who wrote each', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $item = UsedItem::factory()->published()->create();
    [$report] = reportsOf($item);
    $report->load('user');

    Livewire::test(Reports::class)
        ->mountAction(TestAction::make('read')->table($report))
        ->assertMountedActionModalSee(['طلب عربون قبل المعاينة.', $report->user->name, 'نصب']);
});

it('dismisses the reports of a hidden request: it shows again, the reporters are told, the log says who', function (): void {
    Notification::fake();
    $admin = actingAsAdmin(AdminRole::Moderator);
    $request = ServiceRequest::factory()->create(['area' => RequestArea::Other, 'hidden_at' => now()]);
    $reports = reportsOf($request, 3);

    Livewire::test(Reports::class)
        ->callAction(TestAction::make('dismiss')->table($reports[0]))
        ->assertNotified(__('admin.reports.dismissed'));

    $entry = Activity::query()->where('event', 'reports_dismissed')->sole();

    expect($request->refresh()->isHidden())->toBeFalse()
        ->and(Report::query()->where('status', ReportStatus::Dismissed)->where('resolved_by', $admin->id)->count())->toBe(3)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->subject?->is($request))->toBeTrue()
        ->and(Reports::getNavigationBadge())->toBeNull();

    foreach ($reports as $report) {
        Notification::assertSentTo($report->user()->sole(), ReportReviewed::class);
    }

    actingAsAdmin();
    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('event', 'رفض بلاغات', $entry);
});

it('takes a reported listing down with a reason, and suspends its owner when asked', function (): void {
    Notification::fake();
    $admin = actingAsAdmin(AdminRole::Moderator);
    $seller = User::factory()->withPhone()->create();
    $item = UsedItem::factory()->for($seller)->published()->create();
    $reports = reportsOf($item, 2);

    Livewire::test(Reports::class)
        ->callAction(TestAction::make('act')->table($reports[0]), ['reason' => ''])
        ->assertHasFormErrors(['reason']);

    expect($item->refresh()->status)->toBe(ContentStatus::Published);

    Livewire::test(Reports::class)
        ->callAction(TestAction::make('act')->table($reports[0]), ['reason' => 'بيطلب عربون ومش بيسلّم.', 'suspend_owner' => true])
        ->assertNotified(__('admin.reports.resolved'));

    $entry = Activity::query()->where('event', 'reports_resolved')->sole();

    expect($item->refresh()->status)->not->toBe(ContentStatus::Published)
        ->and($seller->refresh()->status)->toBe(UserStatus::Suspended)
        ->and(Report::query()->where('status', ReportStatus::Resolved)->where('resolved_by', $admin->id)->count())->toBe(2)
        ->and($entry->properties->get('reason'))->toBe('بيطلب عربون ومش بيسلّم.')
        ->and($entry->subject?->is($item))->toBeTrue();
});

it('hides a reported reply through the queue, and leaves its writer\'s account alone unless asked', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $request = ServiceRequest::factory()->create(['area' => RequestArea::Other]);
    $reply = RequestReply::factory()->for($request, 'request')->for($writer = User::factory()->withPhone()->create())->create();
    $request->forceFill(['replies_count' => 1])->save();
    [$report] = reportsOf($reply);

    Livewire::test(Reports::class)->callAction(TestAction::make('act')->table($report), ['reason' => 'إعلان مش رد.']);

    expect($reply->refresh()->isHidden())->toBeTrue()
        ->and($request->refresh()->replies_count)->toBe(0)
        ->and($writer->refresh()->status)->toBe(UserStatus::Active);
});

it('does not offer suspending to an admin who may not suspend, and ignores it if sent', function (): void {
    $admin = actingAsAdmin(AdminRole::Moderator);
    $admin->roles()->sole()->revokePermissionTo('Suspend:User');
    $admin->unsetRelations();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $seller = User::factory()->withPhone()->create();
    [$report] = reportsOf(UsedItem::factory()->for($seller)->published()->create());

    Livewire::test(Reports::class)
        ->mountAction(TestAction::make('act')->table($report))
        ->assertSchemaComponentHidden('suspend_owner')
        ->unmountAction()
        ->callAction(TestAction::make('act')->table($report), ['reason' => 'مخالف.', 'suspend_owner' => true]);

    expect($seller->refresh()->status)->toBe(UserStatus::Active)
        ->and($report->refresh()->status)->toBe(ReportStatus::Resolved);
});

it('counts open reported items on the dashboard for those who decide them', function (): void {
    reportsOf(UsedItem::factory()->published()->create(), 2);
    reportsOf(ServiceRequest::factory()->create());

    actingAsAdmin(AdminRole::Moderator);
    Livewire::test(OverviewStats::class, ['pageFilters' => ['period' => 'week']])->assertSee('بلاغات مفتوحة')->assertSee('مستنية قرار مراجع');

    actingAsAdmin(AdminRole::Sales);
    Livewire::test(OverviewStats::class, ['pageFilters' => ['period' => 'week']])->assertDontSee('بلاغات مفتوحة');
});

it('edits the limits of reports on إعدادات البلاغات, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(ReportSettings::getUrl())->assertOk();

    Livewire::test(ReportSettings::class)
        ->assertSchemaStateSet(['reports_per_day' => 10, 'hide_after_reports' => 3])
        ->fillForm(['hide_after_reports' => 5])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect(resolve(ModerationSettings::class)->hide_after_reports)->toBe(5)
        ->and(resolve(ModerationSettings::class)->reports_per_day)->toBe(10)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->attribute_changes?->get('attributes'))->toEqual(['hide_after_reports' => 5]);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات البلاغات', $entry);

    Livewire::test(ReportSettings::class)->fillForm(['reports_per_day' => 0])->call('save')->assertHasFormErrors(['reports_per_day']);
});

it('keeps إعدادات البلاغات from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(ReportSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::DataEntry, AdminRole::Sales]);
