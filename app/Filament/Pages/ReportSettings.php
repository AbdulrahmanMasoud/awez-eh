<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Moderation\Actions\UpdateModerationSettings;
use App\Domains\Moderation\Settings\ModerationSettings;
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
 * إعدادات البلاغات: how many reports an account may send a day, and after how many a request or
 * a reply is hidden until a moderator looks (ModerationSettings), for the roles that hold
 * `View:ReportSettings` (super_admin by default). Saving goes through UpdateModerationSettings,
 * which logs what changed.
 *
 * @property-read Schema $form
 */
final class ReportSettings extends Page
{
    /** The most each value may be set to, by name. */
    private const array MOST = [
        'reports_per_day' => 100,
        'hide_after_reports' => 50,
    ];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 9;

    #[\Override]
    protected static ?string $slug = 'report-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::REPORT_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.report_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.report_settings.label');
    }

    public function mount(ModerationSettings $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.report_settings.label'))->columns(2)->schema([
                    $this->number('reports_per_day'),
                    $this->number('hide_after_reports')->helperText(__('admin.report_settings.hide_help')),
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

    public function save(UpdateModerationSettings $updateModerationSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $values = [];

        foreach (array_keys(self::MOST) as $name) {
            $values[$name] = is_numeric($state[$name] ?? null) ? (int) $state[$name] : 0;
        }

        $settings = $updateModerationSettings->handle($admin, $values);
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.fields.saved'))->send();
    }

    /**
     * @param  key-of<self::MOST>  $name
     */
    private function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.report_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(1)
            ->maxValue(self::MOST[$name]);
    }
}
