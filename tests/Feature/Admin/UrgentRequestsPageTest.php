<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\UrgentRequests;
use App\Filament\Pages\UrgentRequestSettings;
use App\Filament\Widgets\AvailableCraftsmen;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\UrgentScene;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 20:00:00', 'UTC'));
    $this->plumbing = Trade::factory()->create(['name_ar' => 'سباك', 'sort_order' => 1]);
    $this->electricity = Trade::factory()->create(['name_ar' => 'كهربائي', 'sort_order' => 2]);
});

/** An urgent request in the table as the flow would leave it. */
function urgentRow(Trade $trade, BookingStatus $status = BookingStatus::Requested, ?Provider $chosen = null, ?CarbonImmutable $at = null): Booking
{
    $booking = Booking::factory()->urgent($trade)->create(['status' => BookingStatus::Requested, 'created_at' => $at ?? CarbonImmutable::now()]);

    if ($chosen instanceof Provider) {
        UrgentDispatch::factory()->offer(25, 30000)->create(['booking_id' => $booking->id, 'provider_id' => $chosen->id, 'distance_m' => 640, 'accepted_at' => CarbonImmutable::now()]);
        $booking->forceFill(['bookable_id' => $chosen->id, 'counterpart_id' => $chosen->user_id])->save();
    }

    $booking->forceFill(['status' => $status])->save();

    return $booking;
}

it('lists every urgent request with its rounds, the latest first', function (AdminRole $role): void {
    actingAsAdmin($role);
    $hassan = Provider::factory()->published()->create(['display_name' => 'الأسطى حسن']);
    $ali = Provider::factory()->published()->create(['display_name' => 'الأسطى علي']);
    $ordinary = Booking::factory()->create();
    $failed = urgentRow($this->plumbing, BookingStatus::Declined, at: CarbonImmutable::now()->subHours(3));
    UrgentDispatch::factory()->answered(UrgentAnswer::Timeout)->create(['booking_id' => $failed->id, 'provider_id' => $hassan->id, 'distance_m' => 1250]);
    UrgentDispatch::factory()->answered(UrgentAnswer::Decline)->create(['booking_id' => $failed->id, 'provider_id' => $ali->id, 'round' => 2, 'distance_m' => 2400]);
    $taken = urgentRow($this->electricity, BookingStatus::Confirmed, $ali, CarbonImmutable::now()->subHours(2));
    $live = urgentRow($this->plumbing, at: CarbonImmutable::now()->subMinutes(1));
    UrgentDispatch::factory()->create(['booking_id' => $live->id, 'provider_id' => $hassan->id, 'distance_m' => 300]);
    $nobody = urgentRow($this->electricity, BookingStatus::Declined, at: CarbonImmutable::now()->subHours(5));

    $this->get(UrgentRequests::getUrl())->assertOk();

    Livewire::test(UrgentRequests::class)
        ->assertCanSeeTableRecords([$live, $taken, $failed, $nobody], inOrder: true)
        ->assertCanNotSeeTableRecords([$ordinary])
        ->assertTableColumnFormattedStateSet('outcome', 'شغال دلوقتي', $live)
        ->assertTableColumnFormattedStateSet('outcome', 'اتاخد', $taken)
        ->assertTableColumnFormattedStateSet('outcome', 'محدش أخده', $failed)
        ->assertTableColumnStateSet('dispatches_count', 2, $failed)
        ->assertTableColumnStateSet('rounds', ['ج1 · الأسطى حسن · 1250 م · مردّش', 'ج2 · الأسطى علي · 2400 م · رفض'], $failed)
        ->assertTableColumnStateSet('rounds', ['ج1 · الأسطى علي · 640 م · عرض: 25 د، 300.00 ✓'], $taken)
        ->assertTableColumnStateSet('rounds', ['ج1 · الأسطى حسن · 300 م · مستني رده'], $live)
        // Nobody was asked: an empty list is no state at all, and the placeholder says so.
        ->assertTableColumnStateSet('rounds', null, $nobody)
        // Made at 22:00 on Cairo's clock.
        ->assertTableColumnFormattedStateSet('created_at', '2026-12-13 21:59', $live)
        ->filterTable('outcome', UrgentRequests::UNANSWERED)
        ->assertCanSeeTableRecords([$failed, $nobody])
        ->assertCanNotSeeTableRecords([$live, $taken])
        ->filterTable('trade_id', $this->plumbing->id)
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$nobody])
        ->resetTableFilters()
        ->filterTable('outcome', UrgentRequests::LIVE)
        ->assertCanSeeTableRecords([$live])
        ->assertCanNotSeeTableRecords([$failed, $taken, $nobody])
        ->resetTableFilters()
        ->filterTable('outcome', UrgentRequests::ACCEPTED)
        ->assertCanSeeTableRecords([$taken])
        ->assertCanNotSeeTableRecords([$failed, $live, $nobody])
        ->resetTableFilters()
        // 17:00 UTC is 19:00 in Cairo.
        ->filterTable('hour', 19)
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$live, $taken, $nobody]);
})->with([AdminRole::SuperAdmin, AdminRole::Moderator]);

it('says cancelled for a request the resident withdrew', function (): void {
    actingAsAdmin();
    $cancelled = urgentRow($this->plumbing, BookingStatus::CancelledByResident);

    Livewire::test(UrgentRequests::class)
        ->assertTableColumnFormattedStateSet('outcome', 'الساكن لغاه', $cancelled)
        ->filterTable('outcome', UrgentRequests::CANCELLED)
        ->assertCanSeeTableRecords([$cancelled]);
});

it('keeps المستعجل from the roles that do not hold it', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(UrgentRequests::getUrl())->assertForbidden();
    expect(AvailableCraftsmen::canView())->toBeFalse();
})->with([AdminRole::Sales, AdminRole::DataEntry]);

it('counts on the dashboard the craftsmen available now, by trade', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    UrgentScene::craftsman($this->plumbing, 200);
    UrgentScene::craftsman($this->plumbing, 400);
    // Not counted: availability past its hours, a paused profile, and one who is not available.
    UrgentScene::craftsman($this->plumbing, 600, ['available_since' => CarbonImmutable::now()->subHours(8)]);
    UrgentScene::craftsman($this->plumbing, 800, ['status' => 'paused']);
    Provider::factory()->published()->withTrade($this->electricity)->create();
    Trade::factory()->create(['is_active' => false]);

    expect(AvailableCraftsmen::canView())->toBeTrue()
        ->and(AvailableCraftsmen::byTrade()->pluck('available_now', 'name_ar')->all())->toBe(['سباك' => 2, 'كهربائي' => 0]);

    Livewire::test(AvailableCraftsmen::class)
        ->assertSee('الصنايعية المتاحين دلوقتي')
        ->assertCanSeeTableRecords([$this->plumbing, $this->electricity], inOrder: true)
        ->assertTableColumnStateSet('available_now', 2, $this->plumbing)
        ->assertTableColumnStateSet('available_now', 0, $this->electricity);
});

it('edits the urgent rules on إعدادات المستعجل, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(UrgentRequestSettings::getUrl())->assertOk();

    Livewire::test(UrgentRequestSettings::class)
        ->assertSchemaStateSet(['availability_hours' => 8, 'require_verified' => true, 'offer_window_seconds' => 180, 'providers_per_round' => 3, 'max_rounds' => 3, 'min_eta_minutes' => 10, 'max_eta_minutes' => 90, 'requests_per_day' => 3, 'expire_minutes' => 30])
        ->fillForm(['offer_window_seconds' => 120, 'require_verified' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = resolve(UrgentSettings::class);
    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect($settings->offer_window_seconds)->toBe(120)
        ->and($settings->require_verified)->toBeFalse()
        ->and($settings->max_rounds)->toBe(3)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->properties->get('settings'))->toBe('urgent')
        ->and($entry->attribute_changes?->get('old'))->toEqual(['offer_window_seconds' => 180, 'require_verified' => true])
        ->and($entry->attribute_changes?->get('attributes'))->toEqual(['offer_window_seconds' => 120, 'require_verified' => false]);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات المستعجل', $entry);
});

it('refuses urgent settings that make no sense', function (): void {
    actingAsAdmin();

    Livewire::test(UrgentRequestSettings::class)
        ->fillForm(['availability_hours' => 0, 'offer_window_seconds' => 10, 'providers_per_round' => 11, 'max_rounds' => null, 'min_eta_minutes' => 60, 'max_eta_minutes' => 30, 'requests_per_day' => 0, 'expire_minutes' => 1])
        ->call('save')
        ->assertHasFormErrors(['availability_hours', 'offer_window_seconds', 'providers_per_round', 'max_rounds', 'max_eta_minutes', 'requests_per_day', 'expire_minutes']);

    expect(resolve(UrgentSettings::class)->offer_window_seconds)->toBe(180)
        ->and(Activity::query()->count())->toBe(0);
});

it('keeps إعدادات المستعجل from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(UrgentRequestSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);
