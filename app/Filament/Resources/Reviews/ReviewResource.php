<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reviews;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ReportStatus;
use App\Domains\Reviews\Actions\HideReview;
use App\Domains\Reviews\Actions\RestoreReview;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Support\ReviewLimits;
use App\Domains\Services\Models\Provider;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use UnitEnum;

/**
 * التقييمات under النشاط: every review of a craftsman, for moderators. A review shows without
 * anyone reading it first; a moderator hides one that should not be there, with a reason, and
 * may show it again. Hiding takes it out of the craftsman's stars (HideReview, RestoreReview),
 * and both are in the activity log. Nobody writes or edits a review here.
 */
final class ReviewResource extends Resource
{
    private const int MIN_REASON = 3;

    private const int COMMENT_SHOWN = 120;

    #[\Override]
    protected static ?string $model = Review::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Activity;

    #[\Override]
    protected static ?int $navigationSort = 4;

    #[\Override]
    protected static ?string $slug = 'reviews';

    public static function getModelLabel(): string
    {
        return (string) __('admin.reviews.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.reviews.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['reviewer', 'reviewable', 'hider'])
                ->withCount(['reports as open_reports_count' => fn (Builder $reports): Builder => $reports->where('status', ReportStatus::Open)]))
            ->columns([
                TextColumn::make('provider')->label(__('admin.reviews.fields.provider'))
                    ->state(fn (Review $record): ?string => $record->reviewable instanceof Provider ? $record->reviewable->display_name : null),
                TextColumn::make('reviewer.name')->label(__('admin.reviews.fields.reviewer')),
                TextColumn::make('rating')->label(__('admin.reviews.fields.rating'))->badge()
                    ->color(fn (int $state): string => $state >= 4 ? 'success' : ($state === 3 ? 'gray' : 'danger'))
                    ->sortable(),
                TextColumn::make('comment')->label(__('admin.reviews.fields.comment'))->limit(self::COMMENT_SHOWN)->wrap()->placeholder('—')
                    ->description(fn (Review $record): ?string => $record->reply === null ? null : __('admin.reviews.fields.reply').': '.$record->reply),
                TextColumn::make('open_reports_count')->label(__('admin.reviews.fields.reports'))->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                IconColumn::make('is_hidden')->label(__('admin.reviews.fields.is_hidden'))->boolean()
                    ->tooltip(fn (Review $record): ?string => $record->hider?->name),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.reviews.fields.created_at'))->dateTime(timezone: Config::string('awez.display_timezone'))->extraAttributes(['dir' => 'ltr'])
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('rating')->label(__('admin.reviews.fields.rating'))
                    ->options(self::ratingOptions()),
                TernaryFilter::make('is_hidden')->label(__('admin.reviews.fields.is_hidden')),
                TernaryFilter::make('reported')->label(__('admin.reviews.fields.reported'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('reports', fn (Builder $reports): Builder => $reports->where('status', ReportStatus::Open)),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave('reports', fn (Builder $reports): Builder => $reports->where('status', ReportStatus::Open)),
                    ),
            ])
            ->recordActions([self::hide(), self::restore()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }

    private static function hide(): Action
    {
        return Action::make('hide')
            ->label(__('admin.reviews.actions.hide'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('danger')
            ->authorize('hide')
            ->visible(fn (Review $record): bool => ! $record->is_hidden)
            ->modalDescription(__('admin.reviews.help.hide'))
            ->schema([
                Textarea::make('reason')->label(__('admin.reviews.fields.reason'))->required()->minLength(self::MIN_REASON)->maxLength(ReviewLimits::MAX_LENGTH)->rows(3),
            ])
            ->action(function (Review $record, array $data, HideReview $hideReview): void {
                $hideReview->handle($record, self::admin(), is_string($data['reason'] ?? null) ? trim($data['reason']) : '');

                Notification::make()->success()->title(__('admin.reviews.hidden'))->send();
            });
    }

    private static function restore(): Action
    {
        return Action::make('restore')
            ->label(__('admin.reviews.actions.restore'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->authorize('hide')
            ->visible(fn (Review $record): bool => $record->is_hidden)
            ->modalDescription(__('admin.reviews.help.restore'))
            ->schema([
                Textarea::make('reason')->label(__('admin.reviews.fields.reason'))->required()->minLength(self::MIN_REASON)->maxLength(ReviewLimits::MAX_LENGTH)->rows(3),
            ])
            ->action(function (Review $record, array $data, RestoreReview $restoreReview): void {
                $restoreReview->handle($record, self::admin(), is_string($data['reason'] ?? null) ? trim($data['reason']) : null);

                Notification::make()->success()->title(__('admin.reviews.restored'))->send();
            });
    }

    private static function admin(): User
    {
        $admin = Filament::auth()->user();
        abort_unless($admin instanceof User, 403);

        return $admin;
    }

    /**
     * @return array<int, string>
     */
    private static function ratingOptions(): array
    {
        $ratings = range(ReviewLimits::MIN_RATING, ReviewLimits::MAX_RATING);

        return array_combine($ratings, array_map(strval(...), $ratings));
    }
}
