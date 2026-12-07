<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Bookings\Actions\UpdateBookingsSettings;
use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Filament\Navigation\AdminNavigationGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * إعدادات الحجوزات: the hours of the day bookings are taken for (on Cairo's clock), how far
 * ahead, how many a resident may have open, and when a booking nobody answered is declined
 * (BookingsSettings), for the roles that hold `View:BookingSettings` (super_admin by default).
 * Saving goes through UpdateBookingsSettings, which logs what changed.
 *
 * @property-read Schema $form
 */
final class BookingSettings extends Page
{
    /** The least and the most each value may be set to, by name. */
    private const array RANGE = [
        'day_starts_at_hour' => [0, 23],
        'day_ends_at_hour' => [1, 24],
        'book_ahead_days' => [1, 365],
        'open_bookings_per_resident' => [1, 100],
        'open_bookings_per_pair' => [1, 10],
        'decline_unanswered_after_hours' => [1, 168],
        'decline_unanswered_before_minutes' => [0, 1440],
    ];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $slug = 'booking-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::BOOKING_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.booking_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.booking_settings.label');
    }

    public function mount(BookingsSettings $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.booking_settings.sections.hours'))->description(__('admin.booking_settings.hours_help'))->columns(3)->schema([
                    $this->number('day_starts_at_hour'),
                    $this->number('day_ends_at_hour')->gt('day_starts_at_hour'),
                    $this->number('book_ahead_days'),
                ]),
                Section::make(__('admin.booking_settings.sections.limits'))->columns(2)->schema([
                    $this->number('open_bookings_per_resident'),
                    $this->number('open_bookings_per_pair'),
                ]),
                Section::make(__('admin.booking_settings.sections.unanswered'))->description(__('admin.booking_settings.unanswered_help'))->columns(2)->schema([
                    $this->number('decline_unanswered_after_hours'),
                    $this->number('decline_unanswered_before_minutes'),
                ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('admin.fields.save'))->submit('save')->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(UpdateBookingsSettings $updateBookingsSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $values = [];

        foreach (array_keys(self::RANGE) as $name) {
            $values[$name] = is_numeric($state[$name] ?? null) ? (int) $state[$name] : 0;
        }

        $settings = $updateBookingsSettings->handle($admin, $values);
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.fields.saved'))->send();
    }

    /**
     * @param  key-of<self::RANGE>  $name
     */
    private function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.booking_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(self::RANGE[$name][0])
            ->maxValue(self::RANGE[$name][1]);
    }
}
