<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Bookings\Actions\UpdateUrgentSettings;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Filament\Navigation\AdminNavigationGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
 * إعدادات المستعجل: how long a craftsman stays available and whether they must be verified, how
 * many are asked in a round, how long they have to answer and after how many rounds a request
 * fails, the times to arrive an offer may name, and a resident's limits (UrgentSettings), for the
 * roles that hold `View:UrgentRequestSettings` (super_admin by default). Saving goes through
 * UpdateUrgentSettings, which logs what changed.
 *
 * @property-read Schema $form
 */
final class UrgentRequestSettings extends Page
{
    /** The least and the most each value may be set to, by name. */
    private const array RANGE = [
        'availability_hours' => [1, 24],
        'offer_window_seconds' => [30, 900],
        'providers_per_round' => [1, 10],
        'max_rounds' => [1, 6],
        'min_eta_minutes' => [1, 120],
        'max_eta_minutes' => [5, 240],
        'requests_per_day' => [1, 20],
        'expire_minutes' => [5, 180],
    ];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 11;

    #[\Override]
    protected static ?string $slug = 'urgent-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::URGENT_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.urgent_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.urgent_settings.label');
    }

    public function mount(UrgentSettings $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.urgent_settings.sections.availability'))->description(__('admin.urgent_settings.availability_help'))->columns(2)->schema([
                    $this->number('availability_hours'),
                    Toggle::make('require_verified')->label(__('admin.urgent_settings.fields.require_verified'))->inline(false),
                ]),
                Section::make(__('admin.urgent_settings.sections.rounds'))->description(__('admin.urgent_settings.rounds_help'))->columns(3)->schema([
                    $this->number('providers_per_round'),
                    $this->number('offer_window_seconds'),
                    $this->number('max_rounds'),
                ]),
                Section::make(__('admin.urgent_settings.sections.offers'))->columns(2)->schema([
                    $this->number('min_eta_minutes'),
                    $this->number('max_eta_minutes')->gte('min_eta_minutes'),
                ]),
                Section::make(__('admin.urgent_settings.sections.limits'))->columns(2)->schema([
                    $this->number('requests_per_day'),
                    $this->number('expire_minutes'),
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

    public function save(UpdateUrgentSettings $updateUrgentSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $values = [];

        foreach (array_keys(self::RANGE) as $name) {
            $values[$name] = is_numeric($state[$name] ?? null) ? (int) $state[$name] : 0;
        }

        $values['require_verified'] = (bool) ($state['require_verified'] ?? false);

        $settings = $updateUrgentSettings->handle($admin, $values);
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.fields.saved'))->send();
    }

    /**
     * @param  key-of<self::RANGE>  $name
     */
    private function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.urgent_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(self::RANGE[$name][0])
            ->maxValue(self::RANGE[$name][1]);
    }
}
