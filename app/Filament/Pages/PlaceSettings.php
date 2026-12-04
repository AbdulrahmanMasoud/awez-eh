<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Places\Actions\UpdatePlaceSettings;
use App\Domains\Places\Settings\PlaceSettings as PlaceLimits;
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
 * إعدادات الأماكن: the limit on a place's active offers (PlaceSettings), for the roles that hold
 * `View:PlaceSettings` (super_admin by default). Saving goes through
 * UpdatePlaceSettings, which logs what changed.
 *
 * @property-read Schema $form
 */
final class PlaceSettings extends Page
{
    private const int MAX_OFFERS = 50;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 6;

    #[\Override]
    protected static ?string $slug = 'place-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::PLACE_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.place_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.place_settings.label');
    }

    public function mount(PlaceLimits $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.place_settings.sections.offers'))->columns(2)->schema([
                    $this->number('active_offers_per_place', self::MAX_OFFERS),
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
                        Action::make('save')->label(__('admin.place_settings.save'))->submit('save')->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(UpdatePlaceSettings $updatePlaceSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, int|string> $state */
        $state = $this->form->getState();

        $settings = $updatePlaceSettings->handle($admin, array_map(intval(...), $state));
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.place_settings.saved'))->send();
    }

    private function number(string $name, int $max): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.place_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(1)
            ->maxValue($max);
    }
}
