<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Requests\Actions\RematchRequest;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\ServiceRequest;
use App\Exceptions\DomainException;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * طلبات من غير رد: open requests older than an hour that nobody answered, the oldest first, each
 * with a button that runs its matching again at twice the radius. A request nobody answers is the
 * app's promise broken, so it sits on the dashboard. For the admins who may run the matching again.
 */
final class UnansweredRequests extends TableWidget
{
    /** A request waits this long before it counts as unanswered. */
    public const int AFTER_MINUTES = 60;

    private const int ROWS = 5;

    private const int BODY_LIMIT = 70;

    #[\Override]
    protected static ?int $sort = 3;

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User
            && $admin->mayAdminister(AdminPermissions::for('ViewAny', 'ServiceRequest'))
            && $admin->mayAdminister(AdminPermissions::for('Rematch', 'ServiceRequest'));
    }

    /**
     * @return Builder<ServiceRequest>
     */
    public static function unanswered(): Builder
    {
        return ServiceRequest::query()
            ->open()
            ->where('replies_count', 0)
            ->where('created_at', '<=', now()->subMinutes(self::AFTER_MINUTES));
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('admin.requests.unanswered.heading'))
            ->description(__('admin.requests.unanswered.help'))
            ->query(self::unanswered()->with(['district', 'trade', 'placeCategory'])->withCount('matches'))
            // Oldest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
            ->defaultSort('id')
            ->paginated([self::ROWS])
            ->emptyStateHeading(__('admin.requests.unanswered.empty'))
            ->columns([
                TextColumn::make('body')->label(__('admin.requests.fields.body'))->limit(self::BODY_LIMIT)->wrap(),
                TextColumn::make('area')->label(__('admin.requests.fields.area'))->badge()->color('info')
                    ->formatStateUsing(fn (RequestArea $state): string => $state->label()),
                TextColumn::make('district.name_ar')->label(__('admin.requests.fields.district'))->placeholder('—'),
                TextColumn::make('matches_count')->label(__('admin.requests.fields.matches_count'))->numeric(),
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->since(),
            ])
            ->recordUrl(fn (ServiceRequest $record): string => ServiceRequestResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('rematch')
                    ->label(__('admin.requests.actions.rematch'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->authorize(fn (ServiceRequest $record): bool => Filament::auth()->user()?->can('rematch', $record) ?? false)
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.requests.rematch_help'))
                    ->action(function (ServiceRequest $record, RematchRequest $rematchRequest): void {
                        $admin = Filament::auth()->user();
                        abort_unless($admin instanceof User, 403);

                        try {
                            $rematchRequest->handle($record, $admin);
                        } catch (DomainException $exception) {
                            Notification::make()->warning()->title(__($exception->translationKey))->send();

                            return;
                        }

                        Notification::make()->success()->title(__('admin.requests.rematched'))->send();
                    }),
            ]);
    }
}
