<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Marketplace\Actions\UpdateMarketplaceSettings;
use App\Domains\Marketplace\Settings\MarketplaceSettings as MarketplaceLimits;
use App\Filament\Navigation\AdminNavigationGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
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
 * إعدادات المستعمل: the limits on residents' used items and the list of what may not be sold
 * (MarketplaceSettings), for the roles that hold `View:MarketplaceSettings` (super_admin by
 * default). Saving goes through UpdateMarketplaceSettings, which logs what changed.
 *
 * @property-read Schema $form
 */
final class MarketplaceSettings extends Page
{
    private const int MAX_ITEMS = 1000;

    private const int MAX_PROHIBITED = 30;

    private const int MAX_NAME = 60;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 7;

    #[\Override]
    protected static ?string $slug = 'marketplace-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::MARKETPLACE_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.marketplace_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.marketplace_settings.label');
    }

    public function mount(MarketplaceLimits $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.marketplace_settings.sections.items'))->columns(2)->schema([
                    $this->number('active_items_per_account'),
                    $this->number('new_items_per_day'),
                ]),
                Section::make(__('admin.marketplace_settings.sections.prohibited'))
                    ->description(__('admin.marketplace_settings.prohibited_help'))
                    ->schema([
                        Repeater::make('prohibited_items')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('name_ar')->label(__('admin.fields.name_ar'))->required()->maxLength(self::MAX_NAME),
                                TextInput::make('name_en')->label(__('admin.fields.name_en'))->required()->maxLength(self::MAX_NAME),
                            ])
                            ->columns(2)
                            ->maxItems(self::MAX_PROHIBITED)
                            ->addActionLabel(__('admin.marketplace_settings.add_prohibited')),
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
                        Action::make('save')->label(__('admin.marketplace_settings.save'))->submit('save')->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(UpdateMarketplaceSettings $updateMarketplaceSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();

        $settings = $updateMarketplaceSettings->handle($admin, [
            'active_items_per_account' => is_numeric($state['active_items_per_account'] ?? null) ? (int) $state['active_items_per_account'] : 0,
            'new_items_per_day' => is_numeric($state['new_items_per_day'] ?? null) ? (int) $state['new_items_per_day'] : 0,
            // The repeater keys its rows: the Action stores them as a plain list.
            'prohibited_items' => array_values(is_array($state['prohibited_items'] ?? null) ? $state['prohibited_items'] : []),
        ]);
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.marketplace_settings.saved'))->send();
    }

    private function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.marketplace_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(1)
            ->maxValue(self::MAX_ITEMS);
    }
}
