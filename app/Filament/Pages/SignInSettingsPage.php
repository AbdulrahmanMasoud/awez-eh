<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Actions\UpdateSignInSettings;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Exceptions\InvalidSignInSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\AdminPermissions;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Support\PhoneNumber;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * إعدادات الدخول (step 4.5): Google, Apple and phone sign-in each on or off, and how a number is
 * confirmed: on WhatsApp, or with the static code (its code, the numbers it lets in or "any
 * number", and its end), for the roles that hold `View:SignInSettingsPage` (super_admin by
 * default). The code is typed, never shown again. Saving goes through UpdateSignInSettings,
 * which refuses what could not work and logs what changed (never the code).
 *
 * @property-read Schema $form
 */
final class SignInSettingsPage extends Page
{
    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 3;

    #[\Override]
    protected static ?string $slug = 'sign-in-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Whether a code is set now: the field then may stay empty. */
    public bool $hasStaticCode = false;

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::SIGN_IN_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.sign_in_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.sign_in_settings.label');
    }

    public function mount(SignInSettings $settings): void
    {
        $this->form->fill([
            'google' => $settings->google,
            'apple' => $settings->apple,
            'phone' => $settings->phone,
            'confirmation' => $settings->confirmation,
            // Never shown again: an empty field keeps the code.
            'static_code' => null,
            'static_code_numbers' => array_map(fn (string $number): string => PhoneNumber::from($number)->national(), $settings->static_code_numbers),
            'static_code_any_number' => $settings->static_code_any_number,
            'static_code_until' => $settings->staticCodeUntil()?->format('Y-m-d H:i:s'),
        ]);
        $this->hasStaticCode = $settings->static_code_hash !== null;
    }

    public function form(Schema $schema): Schema
    {
        $timezone = Config::string('awez.display_timezone');

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.sign_in_settings.sections.methods'))->description(__('admin.sign_in_settings.methods_help'))->columns(3)->schema([
                    Toggle::make('google')->label(__('admin.sign_in_settings.fields.google'))->inline(false),
                    Toggle::make('apple')->label(__('admin.sign_in_settings.fields.apple'))->inline(false),
                    Toggle::make('phone')->label(__('admin.sign_in_settings.fields.phone'))->inline(false),
                ]),
                Section::make(__('admin.sign_in_settings.sections.confirmation'))->schema([
                    Radio::make('confirmation')
                        ->label(__('admin.sign_in_settings.fields.confirmation'))
                        ->options([
                            PhoneVerificationDriver::WhatsappInbound->value => __('admin.sign_in_settings.confirmations.whatsapp_inbound'),
                            PhoneVerificationDriver::StaticCode->value => __('admin.sign_in_settings.confirmations.static_code'),
                        ])
                        ->required()
                        ->live(),
                ]),
                Section::make(__('admin.sign_in_settings.sections.static_code'))
                    ->description(__('admin.sign_in_settings.static_code_help'))
                    ->visible(fn (Get $get): bool => $get('confirmation') === PhoneVerificationDriver::StaticCode->value)
                    ->columns(2)
                    ->schema([
                        TextInput::make('static_code')
                            ->label(__('admin.sign_in_settings.fields.static_code'))
                            ->password()
                            ->autocomplete('new-password')
                            ->helperText(fn (): string => (string) __($this->hasStaticCode ? 'admin.sign_in_settings.static_code_kept' : 'admin.sign_in_settings.static_code_new')),
                        DateTimePicker::make('static_code_until')
                            ->label(__('admin.sign_in_settings.fields.static_code_until'))
                            ->timezone($timezone)
                            ->seconds(false)
                            ->helperText(__('admin.sign_in_settings.until_help', ['days' => UpdateSignInSettings::MAX_STATIC_CODE_DAYS])),
                        TagsInput::make('static_code_numbers')
                            ->label(__('admin.sign_in_settings.fields.static_code_numbers'))
                            ->placeholder('01012345678')
                            ->helperText(__('admin.sign_in_settings.numbers_help'))
                            ->columnSpanFull(),
                        Toggle::make('static_code_any_number')
                            ->label(__('admin.sign_in_settings.fields.static_code_any_number'))
                            ->live()
                            ->columnSpanFull(),
                        Callout::make(__('admin.sign_in_settings.any_number_warning'))
                            ->danger()
                            ->visible(fn (Get $get): bool => $get('static_code_any_number') === true)
                            ->columnSpanFull(),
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

    public function save(UpdateSignInSettings $updateSignInSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $numbers = is_array($state['static_code_numbers'] ?? null) ? array_values(array_filter($state['static_code_numbers'], is_string(...))) : [];
        $until = $state['static_code_until'] ?? null;

        try {
            $updateSignInSettings->handle(
                $admin,
                google: (bool) ($state['google'] ?? false),
                apple: (bool) ($state['apple'] ?? false),
                phone: (bool) ($state['phone'] ?? false),
                confirmation: is_string($state['confirmation'] ?? null) ? $state['confirmation'] : '',
                staticCode: is_string($state['static_code'] ?? null) ? $state['static_code'] : null,
                numbers: $numbers,
                anyNumber: (bool) ($state['static_code_any_number'] ?? false),
                until: is_string($until) && $until !== '' ? CarbonImmutable::instance(Date::parse($until, 'UTC')) : null,
            );
        } catch (InvalidSignInSettings $exception) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (string $field): string => "data.{$field}", array_keys($exception->fieldErrors)),
                array_values($exception->fieldErrors),
            ));
        }

        $this->mount(resolve(SignInSettings::class));
        Notification::make()->success()->title(__('admin.fields.saved'))->send();
    }
}
