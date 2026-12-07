<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\MoveBookingAsPlatform;
use App\Domains\Bookings\Actions\RescheduleBookingAsPlatform;
use App\Domains\Bookings\Actions\RevealBookingResidentPhone;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Commissions\Actions\RecordLead;
use App\Domains\Commissions\Enums\LeadChannel;
use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\RealEstate\Models\Property;
use App\Filament\Dashboard\DashboardFigures;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\BookingSettings;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Widgets\LeadsChart;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    Storage::fake('local');
    // A Tuesday, 11:00 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
});

function brokeredViewing(array $attributes = [], ?User $resident = null): Booking
{
    $property = Property::factory()->published()->brokered()->create(['title' => 'شقة بوساطة المنصة']);

    return Booking::factory()->of($property)->for($resident ?? User::factory()->withPhone(), 'resident')->create(['scheduled_at' => '2026-12-10 13:00:00', ...$attributes]);
}

it('shows الحجوزات to the roles that may: every booking to moderators and super admins, brokered viewings only to sales', function (AdminRole $role, int $list, int $visit, int $brokered): void {
    actingAsAdmin($role);
    $plumber = Booking::factory()->create();
    $viewing = brokeredViewing();

    $this->get(BookingResource::getUrl('index'))->assertStatus($list);
    $this->get(BookingResource::getUrl('view', ['record' => $plumber]))->assertStatus($visit);
    $this->get(BookingResource::getUrl('view', ['record' => $viewing]))->assertStatus($brokered);
})->with([
    'super_admin' => [AdminRole::SuperAdmin, 200, 200, 200],
    'moderator' => [AdminRole::Moderator, 200, 200, 200],
    // A booking outside the sales team's view is not found: their list does not hold it.
    'sales' => [AdminRole::Sales, 200, 404, 200],
    'data_entry' => [AdminRole::DataEntry, 403, 404, 403],
]);

it('has no page to create or edit a booking: residents make them in the app', function (): void {
    actingAsAdmin();

    expect(array_keys(BookingResource::getPages()))->toBe(['index', 'view'])
        ->and(BookingResource::canCreate())->toBeFalse()
        ->and(BookingResource::getNavigationLabel())->toBe('الحجوزات والمعاينات')
        ->and(BookingResource::getNavigationGroup())->toBe(AdminNavigationGroup::Activity);
});

it('lists bookings newest first and filters by kind, status, date and brokered', function (): void {
    actingAsAdmin();
    $visit = Booking::factory()->create(['scheduled_at' => '2026-12-09 13:00:00']);
    $owners = Booking::factory()->propertyViewing()->inStatus(BookingStatus::Confirmed)->create(['scheduled_at' => '2026-12-12 13:00:00']);
    // 23:30 UTC on the 14th is 1:30 on the 15th in Cairo.
    $brokered = brokeredViewing(['scheduled_at' => '2026-12-14 23:30:00']);

    Livewire::test(ListBookings::class)
        ->assertCanSeeTableRecords([$brokered, $owners, $visit], inOrder: true)
        ->assertTableColumnFormattedStateSet('status', 'متأكد', $owners)
        ->assertTableColumnFormattedStateSet('kind', 'زيارة صنايعي', $visit)
        ->assertTableColumnStateSet('subject', 'شقة بوساطة المنصة', $brokered)
        ->filterTable('kind', 'service_visit')->assertCanSeeTableRecords([$visit])->assertCanNotSeeTableRecords([$owners, $brokered])
        ->resetTableFilters()
        ->filterTable('status', 'confirmed')->assertCanSeeTableRecords([$owners])->assertCanNotSeeTableRecords([$visit, $brokered])
        ->resetTableFilters()
        ->filterTable('brokered')->assertCanSeeTableRecords([$brokered])->assertCanNotSeeTableRecords([$visit, $owners])
        ->resetTableFilters()
        ->filterTable('scheduled_at', ['from' => '2026-12-15', 'until' => '2026-12-15'])->assertCanSeeTableRecords([$brokered])->assertCanNotSeeTableRecords([$visit, $owners])
        ->resetTableFilters()
        ->filterTable('scheduled_at', ['until' => '2026-12-14'])->assertCanSeeTableRecords([$visit, $owners])->assertCanNotSeeTableRecords([$brokered]);
});

it('queues for sales the brokered viewings waiting for an answer and the viewings waiting for their outcome', function (): void {
    actingAsAdmin(AdminRole::Sales);
    $waiting = brokeredViewing();
    $answered = brokeredViewing(['status' => BookingStatus::Confirmed]);
    $overdue = brokeredViewing(['status' => BookingStatus::Confirmed, 'scheduled_at' => '2026-12-06 13:00:00', 'outcome_due_at' => '2026-12-07 13:00:00']);
    $visit = Booking::factory()->create();

    Livewire::test(ListBookings::class)
        ->assertCanSeeTableRecords([$waiting, $answered, $overdue])
        ->assertCanNotSeeTableRecords([$visit])
        ->set('activeTab', ListBookings::BROKERED_WAITING_TAB)
        ->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$answered, $overdue])
        ->set('activeTab', ListBookings::NEEDS_OUTCOME_TAB)
        ->assertCanSeeTableRecords([$overdue])->assertCanNotSeeTableRecords([$waiting, $answered]);
});

it('lets sales run a brokered viewing as the platform: confirm, new time, completed, each on the timeline and in the log', function (): void {
    $admin = actingAsAdmin(AdminRole::Sales);
    $viewing = brokeredViewing();

    Livewire::test(ViewBooking::class, ['record' => $viewing->id])
        ->assertActionVisible('confirm')
        ->assertActionVisible('decline')
        ->assertActionVisible('reschedule')
        ->assertActionHidden('complete')
        ->assertActionHidden('no-show')
        ->assertActionHidden('cancel')
        ->callAction('confirm', ['note' => 'تم التنسيق مع المالك'])
        ->assertHasNoActionErrors()
        ->assertNotified('الحجز اتحدّث')
        ->assertActionHidden('confirm')
        ->assertActionVisible('complete')
        ->assertActionVisible('cancel')
        // Picked on Cairo's clock: 17:00 there is 15:00 UTC.
        ->callAction('reschedule', ['scheduled_at' => '2026-12-11 17:00:00', 'reason' => 'المالك مش متاح في الميعاد الأول'])
        ->assertHasNoActionErrors()
        ->assertNotified('الميعاد اتغيّر')
        ->callAction('complete')
        ->assertHasNoActionErrors()
        ->assertActionHidden('complete')
        ->assertActionHidden('reschedule');

    $viewing->refresh();
    $steps = BookingEvent::query()->where('booking_id', $viewing->id)->oldest('id')->get();

    expect($viewing->status)->toBe(BookingStatus::Completed)
        ->and($viewing->scheduled_at->toIso8601ZuluString())->toBe('2026-12-11T15:00:00Z')
        ->and($steps->map(fn (BookingEvent $step): string => $step->to_status->value)->all())->toBe(['confirmed', 'confirmed', 'completed'])
        ->and($steps[1]->kind)->toBe(BookingEventKind::Rescheduled)
        ->and($steps->every(fn (BookingEvent $step): bool => $step->actor_role === BookingActor::Platform && $step->actor_id === $admin->id))->toBeTrue()
        ->and($steps[0]->note)->toBe('تم التنسيق مع المالك');

    $entries = Activity::query()->with(['causer', 'subject'])->whereIn('event', ['booking_moved', 'booking_rescheduled'])->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['booking_moved', 'booking_rescheduled', 'booking_moved'])
        ->and($entries->every(fn (Activity $entry): bool => $entry->causer?->is($admin) === true && $entry->subject?->is($viewing) === true))->toBeTrue()
        ->and($entries[0]->attribute_changes?->get('old'))->toEqual(['status' => 'requested'])
        ->and($entries[0]->attribute_changes?->get('attributes'))->toEqual(['status' => 'confirmed'])
        ->and($entries[0]->properties->get('reason'))->toBe('تم التنسيق مع المالك')
        ->and($entries[1]->attribute_changes?->get('attributes'))->toEqual(['scheduled_at' => '2026-12-11T15:00:00Z']);

    actingAsAdmin();
    Livewire::test(ActivityLog::class)
        ->assertTableColumnFormattedStateSet('event', 'تحريك حجز باسم المنصة', $entries[0])
        ->assertTableColumnFormattedStateSet('event', 'تغيير ميعاد حجز باسم المنصة', $entries[1]);
});

it('wants a reason to decline or cancel, and marks nobody absent before the time', function (): void {
    actingAsAdmin(AdminRole::Sales);
    $viewing = brokeredViewing();

    Livewire::test(ViewBooking::class, ['record' => $viewing->id])
        ->callAction('decline', ['note' => ''])
        ->assertHasActionErrors(['note']);

    expect($viewing->refresh()->status)->toBe(BookingStatus::Requested);

    Livewire::test(ViewBooking::class, ['record' => $viewing->id])
        ->callAction('decline', ['note' => 'العقار اتباع'])
        ->assertHasNoActionErrors()
        ->assertNotified('الحجز اتحدّث');

    expect($viewing->refresh()->status)->toBe(BookingStatus::Declined);

    $confirmed = brokeredViewing(['status' => BookingStatus::Confirmed]);

    Livewire::test(ViewBooking::class, ['record' => $confirmed->id])
        ->callAction('no-show')
        ->assertNotified('الحجز مش في حالة تسمح بكده دلوقتي.');

    expect($confirmed->refresh()->status)->toBe(BookingStatus::Confirmed);

    $this->travelTo(CarbonImmutable::parse('2026-12-10 14:00:00', 'UTC'));

    Livewire::test(ViewBooking::class, ['record' => $confirmed->id])->callAction('no-show')->assertNotified('الحجز اتحدّث');

    expect($confirmed->refresh()->status)->toBe(BookingStatus::NoShow);
});

it('lets nobody in the panel move a booking that has a counterpart, and only sales and super admins a brokered one', function (): void {
    $visit = Booking::factory()->create();
    $owners = Booking::factory()->propertyViewing()->create();
    $brokered = brokeredViewing();

    actingAsAdmin();
    foreach ([$visit, $owners] as $booking) {
        Livewire::test(ViewBooking::class, ['record' => $booking->id])
            ->assertActionHidden('confirm')->assertActionHidden('decline')->assertActionHidden('reschedule')->assertActionHidden('revealResidentPhone');
    }
    Livewire::test(ViewBooking::class, ['record' => $brokered->id])->assertActionVisible('confirm')->assertActionVisible('revealResidentPhone');

    actingAsAdmin(AdminRole::Moderator);
    Livewire::test(ViewBooking::class, ['record' => $brokered->id])
        ->assertActionHidden('confirm')->assertActionHidden('decline')->assertActionHidden('reschedule')->assertActionHidden('revealResidentPhone');

    // The Actions refuse too, whoever calls them.
    $admin = User::factory()->admin()->create();

    expect(fn () => resolve(MoveBookingAsPlatform::class)->handle($visit, BookingMove::Confirm, $admin))->toThrow(BookingMoveNotAllowed::class)
        ->and(fn () => resolve(RescheduleBookingAsPlatform::class)->handle($owners, $admin, CarbonImmutable::parse('2026-12-11 13:00:00'), 'سبب'))->toThrow(BookingMoveNotAllowed::class)
        ->and(fn () => resolve(RevealBookingResidentPhone::class)->handle($visit, $admin))->toThrow(BookingMoveNotAllowed::class)
        ->and($visit->refresh()->status)->toBe(BookingStatus::Requested)
        ->and(Activity::query()->count())->toBe(0);
});

it('shows a booking\'s timeline with who made each step, the resident\'s number masked and no address', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $resident = User::factory()->withPhone('01012345678')->create(['name' => 'منى إبراهيم']);
    $visit = Booking::factory()->for($resident, 'resident')->inStatus(BookingStatus::Confirmed)->create(['address_note' => 'عمارة 12 شقة 5', 'note' => 'تسريب في الحوض']);
    BookingEvent::factory()->for($visit)->create();
    BookingEvent::factory()->for($visit)->create(['from_status' => BookingStatus::Requested, 'to_status' => BookingStatus::Confirmed, 'actor_role' => BookingActor::Counterpart, 'actor_id' => $visit->counterpart_id, 'note' => 'جاي في الميعاد']);

    $this->get(BookingResource::getUrl('view', ['record' => $visit]))
        ->assertOk()
        ->assertSee('منى إبراهيم')
        ->assertSee('تسريب في الحوض')
        ->assertSee('جاي في الميعاد')
        ->assertSee('صاحب الإعلان')
        ->assertSee('العنوان والمكان على الخريطة بيشوفهم الطرفين بس.')
        // Where the craftsman is to come is the resident's home: not the panel's to show.
        ->assertDontSee('عمارة 12')
        ->assertDontSee('01012345678')
        ->assertDontSee('1012345678');
});

it('shows sales the resident\'s number of a brokered viewing once asked, and logs it without the number', function (): void {
    $admin = actingAsAdmin(AdminRole::Sales);
    $viewing = brokeredViewing(resident: User::factory()->withPhone('01012345678')->create());

    Livewire::test(ViewBooking::class, ['record' => $viewing->id])
        ->callAction('revealResidentPhone')
        ->assertNotified((string) __('admin.bookings.revealed_phone', ['phone' => '01012345678']));

    $entry = Activity::query()->where('event', 'booking_resident_phone_revealed')->sole();

    expect($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->subject?->is($viewing))->toBeTrue()
        ->and(json_encode($entry->toArray()))->not->toContain('1012345678');
});

it('lists العملاء المحتملين read only to sales and super admins, with corrections marked', function (): void {
    actingAsAdmin(AdminRole::Sales);
    $resident = User::factory()->withPhone('01012345678')->create(['name' => 'منى إبراهيم']);
    $chat = Lead::factory()->create(['resident_id' => $resident->id]);
    $viewing = brokeredViewing();
    $fromViewing = resolve(RecordLead::class)->handle($viewing->bookable, $viewing->resident, LeadChannel::Viewing, $viewing);
    $mistake = Lead::factory()->create();
    $correction = Lead::factory()->voiding($mistake)->create(['void_reason' => 'الساكن فتح المحادثة بالغلط']);

    $this->get(LeadResource::getUrl('index'))->assertOk()->assertSee('منى إبراهيم')->assertDontSee('01012345678')->assertDontSee('1012345678');

    Livewire::test(ListLeads::class)
        ->assertCanSeeTableRecords([$chat, $fromViewing, $mistake, $correction])
        ->assertTableColumnFormattedStateSet('channel', 'محادثة', $chat)
        ->assertTableColumnFormattedStateSet('channel', 'معاينة', $fromViewing)
        ->assertTableColumnFormattedStateSet('state', 'ساري', $chat)
        ->assertTableColumnFormattedStateSet('state', 'اتلغى بتصحيح', $mistake)
        ->assertTableColumnFormattedStateSet('state', 'تصحيح', $correction)
        ->filterTable('channel', 'viewing')->assertCanSeeTableRecords([$fromViewing])->assertCanNotSeeTableRecords([$chat]);

    expect(array_keys(LeadResource::getPages()))->toBe(['index'])
        ->and(LeadResource::canCreate())->toBeFalse()
        ->and(LeadResource::canEdit($chat))->toBeFalse()
        ->and(LeadResource::canDelete($chat))->toBeFalse()
        ->and(LeadResource::getNavigationLabel())->toBe('العملاء المحتملين');
});

it('keeps العملاء المحتملين from moderators and data entry', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(LeadResource::getUrl('index'))->assertForbidden();
    expect(LeadsChart::canView())->toBeFalse();
    $this->get(Dashboard::getUrl())->assertOk()->assertDontSeeLivewire(LeadsChart::class);
})->with([AdminRole::Moderator, AdminRole::DataEntry]);

it('counts leads a week for the last 8 weeks, Saturday to Friday in Cairo, without corrections', function (): void {
    // Today is Tuesday 8 December: its week began on Saturday the 5th at 00:00 in Cairo, 22:00 UTC on the 4th.
    Lead::factory()->create(['created_at' => '2026-12-04 22:00:00']);
    Lead::factory()->create(['created_at' => '2026-12-08 08:00:00']);
    $viewing = brokeredViewing();
    $fromViewing = resolve(RecordLead::class)->handle($viewing->bookable, $viewing->resident, LeadChannel::Viewing, $viewing);
    // The last second of the week before.
    Lead::factory()->create(['created_at' => '2026-12-04 21:59:59']);
    // Seven weeks back is the first bar, and summer time was still on then: Saturday the 17th
    // began at 21:00 UTC, not 22:00. A second earlier is off the chart.
    Lead::factory()->create(['created_at' => '2026-10-16 21:00:00']);
    Lead::factory()->create(['created_at' => '2026-10-16 20:59:59']);
    // Friday night two weeks ago in Cairo, an hour before that week ended.
    Lead::factory()->create(['created_at' => '2026-11-27 21:00:00']);
    // A mistake and its correction: neither counts.
    $mistake = Lead::factory()->create(['created_at' => '2026-12-06 10:00:00']);
    Lead::factory()->voiding($mistake)->create(['created_at' => '2026-12-07 10:00:00']);

    $weeks = new DashboardFigures()->leadsByWeek();

    expect($weeks)->toHaveCount(8)
        ->and($fromViewing->exists)->toBeTrue()
        ->and($weeks[7]['starts']->toIso8601ZuluString())->toBe('2026-12-04T22:00:00Z')
        ->and($weeks[0]['starts']->toIso8601ZuluString())->toBe('2026-10-16T21:00:00Z')
        ->and(array_column($weeks, 'chats'))->toBe([1, 0, 0, 0, 0, 1, 1, 2])
        ->and(array_column($weeks, 'viewings'))->toBe([0, 0, 0, 0, 0, 0, 0, 1]);
});

it('draws the leads chart on the dashboard for sales and super admins', function (AdminRole $role): void {
    actingAsAdmin($role);
    Lead::factory()->count(2)->create();

    $this->get(Dashboard::getUrl())->assertOk()->assertSeeLivewire(LeadsChart::class);

    Livewire::test(LeadsChart::class)
        ->assertSee('العملاء المحتملين')
        ->assertSee('2 محادثة · 0 معاينة');
})->with([AdminRole::Sales, AdminRole::SuperAdmin]);

it('edits booking hours, limits and the waits on إعدادات الحجوزات, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(BookingSettings::getUrl())->assertOk();

    Livewire::test(BookingSettings::class)
        ->assertSchemaStateSet(['day_starts_at_hour' => 9, 'day_ends_at_hour' => 21, 'book_ahead_days' => 30, 'open_bookings_per_resident' => 5, 'open_bookings_per_pair' => 1, 'decline_unanswered_after_hours' => 24, 'decline_unanswered_before_minutes' => 120])
        ->fillForm(['day_starts_at_hour' => 10, 'decline_unanswered_after_hours' => 12])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = resolve(BookingsSettings::class);
    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect($settings->day_starts_at_hour)->toBe(10)
        ->and($settings->decline_unanswered_after_hours)->toBe(12)
        ->and($settings->day_ends_at_hour)->toBe(21)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->properties->get('settings'))->toBe('bookings')
        ->and($entry->attribute_changes?->get('old'))->toEqual(['day_starts_at_hour' => 9, 'decline_unanswered_after_hours' => 24])
        ->and($entry->attribute_changes?->get('attributes'))->toEqual(['day_starts_at_hour' => 10, 'decline_unanswered_after_hours' => 12]);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات الحجوزات', $entry);
});

it('refuses booking settings that make no sense', function (): void {
    actingAsAdmin();

    Livewire::test(BookingSettings::class)
        ->fillForm(['day_starts_at_hour' => 22, 'day_ends_at_hour' => 21, 'book_ahead_days' => 0, 'open_bookings_per_resident' => null, 'open_bookings_per_pair' => 11, 'decline_unanswered_after_hours' => 500])
        ->call('save')
        ->assertHasFormErrors(['day_ends_at_hour', 'book_ahead_days', 'open_bookings_per_resident', 'open_bookings_per_pair', 'decline_unanswered_after_hours']);

    expect(resolve(BookingsSettings::class)->day_starts_at_hour)->toBe(9)
        ->and(Activity::query()->count())->toBe(0);
});

it('keeps إعدادات الحجوزات from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(BookingSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);
