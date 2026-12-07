<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Requests\Actions\UpdateRequestsSettings;
use App\Domains\Requests\Settings\RequestsSettings;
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
 * إعدادات الطلبات: how long a request stays open, how many an account may have open and write a
 * day, and how far from a request places and properties are still told about it
 * (RequestsSettings), for the roles that hold `View:RequestSettings` (super_admin by default).
 * Saving goes through UpdateRequestsSettings, which logs what changed.
 *
 * @property-read Schema $form
 */
final class RequestSettings extends Page
{
    /** The most each value may be set to, by name. */
    private const array MOST = [
        'expires_after_days' => 60,
        'open_requests_per_account' => 100,
        'new_requests_per_day' => 100,
        'match_radius_km' => 50,
    ];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 8;

    #[\Override]
    protected static ?string $slug = 'request-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::REQUEST_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.request_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.request_settings.label');
    }

    public function mount(RequestsSettings $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.request_settings.sections.limits'))->columns(3)->schema([
                    $this->number('expires_after_days')->helperText(__('admin.request_settings.expires_help')),
                    $this->number('open_requests_per_account'),
                    $this->number('new_requests_per_day'),
                ]),
                Section::make(__('admin.request_settings.sections.matching'))->schema([
                    $this->number('match_radius_km')->helperText(__('admin.request_settings.radius_help')),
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

    public function save(UpdateRequestsSettings $updateRequestsSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $values = [];

        foreach (array_keys(self::MOST) as $name) {
            $values[$name] = is_numeric($state[$name] ?? null) ? (int) $state[$name] : 0;
        }

        $settings = $updateRequestsSettings->handle($admin, $values);
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.fields.saved'))->send();
    }

    /**
     * @param  key-of<self::MOST>  $name
     */
    private function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.request_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(1)
            ->maxValue(self::MOST[$name]);
    }
}
