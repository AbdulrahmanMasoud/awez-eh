<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Reviews\Actions\UpdateReviewsSettings;
use App\Domains\Reviews\Settings\ReviewsSettings;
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
 * إعدادات التقييمات: how long after a visit a review may be written and edited, and what earns
 * each badge (ReviewsSettings), for the roles that hold `View:ReviewSettings` (super_admin by
 * default). Saving goes through UpdateReviewsSettings, which logs what changed; the badges
 * follow at the next daily refresh.
 *
 * @property-read Schema $form
 */
final class ReviewSettings extends Page
{
    /** The least and the most each value may be set to, by name. */
    private const array RANGE = [
        'review_within_days' => [1, 365],
        'edit_within_hours' => [0, 720],
        'quick_reply_minutes' => [1, 1440],
        'quick_reply_sample' => [1, 200],
        'quick_reply_min_answers' => [1, 200],
        'many_jobs_min' => [1, 10000],
        'top_rated_min_tenths' => [10, 50],
        'top_rated_min_reviews' => [1, 1000],
    ];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    #[\Override]
    protected static ?int $navigationSort = 11;

    #[\Override]
    protected static ?string $slug = 'review-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::REVIEW_SETTINGS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.review_settings.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.review_settings.label');
    }

    public function mount(ReviewsSettings $settings): void
    {
        $this->form->fill($settings->values());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.review_settings.sections.reviews'))->columns(2)->schema([
                    $this->number('review_within_days'),
                    $this->number('edit_within_hours'),
                ]),
                Section::make(__('admin.review_settings.sections.quick_reply'))->description(__('admin.review_settings.quick_reply_help'))->columns(3)->schema([
                    $this->number('quick_reply_minutes'),
                    $this->number('quick_reply_sample'),
                    $this->number('quick_reply_min_answers')->lte('quick_reply_sample'),
                ]),
                Section::make(__('admin.review_settings.sections.many_jobs'))->schema([
                    $this->number('many_jobs_min'),
                ]),
                Section::make(__('admin.review_settings.sections.top_rated'))->description(__('admin.review_settings.top_rated_help'))->columns(2)->schema([
                    $this->number('top_rated_min_tenths'),
                    $this->number('top_rated_min_reviews'),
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

    public function save(UpdateReviewsSettings $updateReviewsSettings): void
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User && self::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $values = [];

        foreach (array_keys(self::RANGE) as $name) {
            $values[$name] = is_numeric($state[$name] ?? null) ? (int) $state[$name] : 0;
        }

        $settings = $updateReviewsSettings->handle($admin, $values);
        $this->form->fill($settings->values());

        Notification::make()->success()->title(__('admin.fields.saved'))->send();
    }

    /**
     * @param  key-of<self::RANGE>  $name
     */
    private function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__("admin.review_settings.fields.{$name}"))
            ->integer()
            ->required()
            ->minValue(self::RANGE[$name][0])
            ->maxValue(self::RANGE[$name][1]);
    }
}
