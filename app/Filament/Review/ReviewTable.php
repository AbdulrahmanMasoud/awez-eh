<?php

declare(strict_types=1);

namespace App\Filament\Review;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\RejectionReason;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Filament\Support\ReasonForm;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;

/**
 * The review table المراجعة and محتاج قرارك share, for one kind: thumbnail, title, owner, price,
 * age and flags; approve in one click, reject with a required reason, and, in the full queue,
 * approve the selected rows at once.
 */
final class ReviewTable
{
    public static function configure(Table $table, ?ReviewableKind $kind, ?int $limit = null): Table
    {
        $query = $kind?->pending();

        return $table
            ->query($query instanceof Builder ? $limit === null ? $query : $query->limit($limit) : (null))
            ->paginated($limit === null)
            ->defaultKeySort(false)
            ->emptyStateHeading(__('admin.review.empty'))
            ->emptyStateIcon(Heroicon::OutlinedCheckBadge)
            ->recordUrl(fn (Model $record): ?string => $kind?->url($record))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->state(fn (Model $record): ?string => $kind?->thumbnail($record))
                    ->square()
                    ->imageSize(48),
                TextColumn::make('review_title')
                    ->label(__('admin.review.columns.title'))
                    ->state(fn (Model $record): string => $kind?->title($record) ?? '')
                    ->description(fn (Model $record): ?string => $kind?->owner($record))
                    ->wrap(),
                TextColumn::make('review_price')
                    ->label(__('admin.review.columns.price'))
                    ->state(fn (Model $record): ?string => $kind?->price($record))
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label(__('admin.review.columns.waiting'))
                    ->since(),
                TextColumn::make('review_flags')
                    ->label(__('admin.review.columns.flags'))
                    ->state(fn (Model $record): array => $kind?->flags($record) ?? [])
                    ->badge()
                    ->color('warning')
                    ->placeholder('—'),
            ])
            ->recordActions([
                self::approve($kind),
                self::reject($kind),
            ])
            // Only in the full queue: the dashboard's few rows are decided one by one.
            ->toolbarActions($limit === null ? [self::approveSelected($kind)] : []);
    }

    /**
     * Approves the selected rows, each through its own domain Action: one activity entry and one
     * notification per record, exactly as one click per row would give. A row someone reviewed
     * meanwhile is skipped and counted.
     */
    private static function approveSelected(?ReviewableKind $kind): BulkAction
    {
        return BulkAction::make('approveSelected')
            ->label(__('admin.review.approve_selected'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(__('admin.review.approve_selected_help'))
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($kind): void {
                $approved = 0;
                $skipped = 0;

                foreach ($records as $record) {
                    if (! $kind instanceof ReviewableKind || ! $record instanceof Model) {
                        continue;
                    }

                    try {
                        $kind->approve($record, self::admin());
                        $approved++;
                    } catch (ActionNotAllowed) {
                        $skipped++;
                    }
                }

                if ($approved > 0) {
                    Notification::make()->success()->title(__('admin.review.approved_count', ['count' => $approved]))->send();
                }

                if ($skipped > 0) {
                    Notification::make()->warning()->title(__('admin.review.skipped_count', ['count' => $skipped]))->send();
                }
            });
    }

    private static function approve(?ReviewableKind $kind): Action
    {
        return Action::make('approve')
            ->label(__('admin.review.approve'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->action(function (Model $record) use ($kind): void {
                try {
                    $kind?->approve($record, self::admin());
                } catch (ActionNotAllowed) {
                    Notification::make()->warning()->title(__('admin.review.already_reviewed'))->send();

                    return;
                }

                Notification::make()->success()->title(__('admin.review.approved'))->send();
            });
    }

    private static function reject(?ReviewableKind $kind): Action
    {
        return Action::make('reject')
            ->label(__('admin.review.reject'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->modalDescription(__('admin.review.reject_help'))
            ->schema(ReasonForm::fields(RejectionReason::options()))
            ->action(function (Model $record, array $data) use ($kind): void {
                if (! $kind instanceof ReviewableKind) {
                    return;
                }

                $reason = RejectionReason::compose(...ReasonForm::read($data), locale: $kind->ownerLocale($record));

                try {
                    $kind->reject($record, self::admin(), $reason);
                } catch (ActionNotAllowed|ReasonRequired $exception) {
                    Notification::make()->warning()->title(__($exception->translationKey))->send();

                    return;
                }

                Notification::make()->success()->title(__('admin.review.rejected'))->send();
            });
    }

    private static function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }
}
