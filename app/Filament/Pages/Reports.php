<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Moderation\Actions\DecideReports;
use App\Domains\Moderation\Contracts\ReportableKind;
use App\Domains\Moderation\Enums\ReportDecision;
use App\Domains\Moderation\Models\Report;
use App\Domains\Moderation\Support\ReportableKinds;
use App\Domains\Moderation\Support\ReportQueue;
use App\Domains\Requests\Models\RequestReply;
use App\Exceptions\DomainException;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\Providers\ProviderResource;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Resources\UsedItems\UsedItemResource;
use App\Filament\Resources\Users\UserResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * البلاغات: what residents reported and nobody decided yet, one row per item, the most reported
 * first. A moderator reads the item's reports, then dismisses them (what the reports hid shows
 * again) or acts through the item's own Action (take down, close, hide, suspend), optionally
 * suspending the account behind it. Either way every open report of the item is decided, each
 * reporter is told that we looked, and the decision is in the admin log (DecideReports). For the
 * roles that hold `View:Reports` (moderators and super admins).
 */
final class Reports extends Page implements HasTable
{
    use InteractsWithTable;

    private const int TITLE_LIMIT = 70;

    private const int MAX_REASON = 1000;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    #[\Override]
    protected static ?int $navigationSort = 3;

    #[\Override]
    protected static ?string $slug = 'reports';

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::REPORTS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.reports.label');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::canAccess() ? ReportQueue::count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public function getTitle(): string
    {
        return (string) __('admin.reports.label');
    }

    public function getSubheading(): string
    {
        return (string) __('admin.reports.help');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ReportQueue::items()->with('reportable'))
            // The most reported first, then the one waiting longest.
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('reports_count')->orderBy('last_reported_at')->orderBy('id'))
            ->emptyStateHeading(__('admin.reports.empty'))
            ->columns([
                TextColumn::make('reportable_type')
                    ->label(__('admin.reports.fields.type'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => (string) __("admin.reports.types.{$state}")),
                TextColumn::make('title')
                    ->label(__('admin.reports.fields.item'))
                    ->state(fn (Report $record): string => $this->title($record))
                    ->limit(self::TITLE_LIMIT)
                    ->wrap()
                    ->weight('medium')
                    ->url(fn (Report $record): ?string => $this->itemUrl($record)),
                TextColumn::make('owner')
                    ->label(__('admin.reports.fields.owner'))
                    ->state(fn (Report $record): string => $this->ownerLine($record)),
                TextColumn::make('reports_count')
                    ->label(__('admin.reports.fields.reports'))
                    ->numeric()
                    ->badge()
                    ->color('danger'),
                TextColumn::make('hidden')
                    ->label(__('admin.reports.fields.state'))
                    ->badge()
                    ->state(fn (Report $record): string => (string) __('admin.reports.states.'.$this->stateOf($record)))
                    ->color(fn (Report $record): string => match ($this->stateOf($record)) {
                        'hidden' => 'warning',
                        'shown' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('last_reported_at')
                    ->label(__('admin.reports.fields.last_reported_at'))
                    ->dateTime('Y-m-d H:i', Config::string('awez.display_timezone'))
                    ->extraAttributes(['dir' => 'ltr']),
            ])
            ->recordActions([$this->read(), $this->dismiss(), $this->act()]);
    }

    private function read(): Action
    {
        return Action::make('read')
            ->label(__('admin.reports.actions.read'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->modalHeading(fn (Report $record): string => $this->title($record))
            ->schema(fn (Report $record): array => ReportQueue::reportsOf($record)
                ->map(fn (Report $one): TextEntry => TextEntry::make("report_{$one->id}")
                    ->label(__('admin.reports.report_line', [
                        'reason' => __("moderation.report_reasons.{$one->reason->value}"),
                        'name' => $one->user->name ?? '—',
                        'date' => $one->created_at?->timezone(Config::string('awez.display_timezone'))->format('Y-m-d H:i'),
                    ]))
                    ->state($one->note ?? '—'))
                ->all())
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('admin.reports.actions.close'));
    }

    private function dismiss(): Action
    {
        return Action::make('dismiss')
            ->label(__('admin.reports.actions.dismiss'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(__('admin.reports.dismiss_help'))
            ->action(function (Report $record, DecideReports $decideReports): void {
                $this->decide(fn (): int => $decideReports->handle($record, $this->admin(), ReportDecision::Dismiss), 'admin.reports.dismissed');
            });
    }

    private function act(): Action
    {
        return Action::make('act')
            ->label(fn (Report $record): string => (string) __("admin.reports.act.{$record->reportable_type}"))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->modalDescription(__('admin.reports.act_help'))
            ->schema(fn (Report $record): array => [
                Textarea::make('reason')
                    ->label(__('admin.review.details'))
                    ->helperText(__('admin.reports.reason_help'))
                    ->required()
                    ->maxLength(self::MAX_REASON)
                    ->rows(3),
                Toggle::make('suspend_owner')
                    ->label(__('admin.reports.suspend_owner'))
                    // Suspending is the account's own decision, with its own permission.
                    ->visible($this->maySuspendOwnerOf($record)),
            ])
            ->action(function (Report $record, array $data, DecideReports $decideReports): void {
                $reason = is_string($data['reason'] ?? null) ? $data['reason'] : null;
                $suspend = ($data['suspend_owner'] ?? false) === true && $this->maySuspendOwnerOf($record);

                $this->decide(fn (): int => $decideReports->handle($record, $this->admin(), ReportDecision::Act, $reason, $suspend), 'admin.reports.resolved');
            });
    }

    /**
     * @param  callable(): int  $decision
     */
    private function decide(callable $decision, string $done): void
    {
        abort_unless(self::canAccess(), 403);

        try {
            $decision();
        } catch (DomainException $exception) {
            // Decided by someone else meanwhile, or the item's own rule refused the move.
            Notification::make()->warning()->title(__($exception->translationKey))->send();
            $this->resetTable();

            return;
        }

        $this->resetTable();
        Notification::make()->success()->title(__($done))->send();
    }

    private function kind(Report $report): ReportableKind
    {
        return resolve(ReportableKinds::class)->of($report->reportable_type);
    }

    private function title(Report $report): string
    {
        $item = $report->reportable;

        return $item instanceof Model ? $this->kind($report)->title($item) : (string) __('admin.reports.gone');
    }

    private function ownerLine(Report $report): string
    {
        $item = $report->reportable;
        $owner = $item instanceof Model ? $this->kind($report)->owner($item) : null;

        // The number in its masked form: the full one is the users screen's logged "show number".
        return $owner instanceof User ? trim("{$owner->name} · {$owner->phone}", ' ·') : '—';
    }

    /**
     * @return 'hidden'|'shown'|'gone'|'handled'
     */
    private function stateOf(Report $report): string
    {
        $item = $report->reportable;

        if (! $item instanceof Model) {
            return 'gone';
        }

        $kind = $this->kind($report);

        return match (true) {
            $kind->isHidden($item) => 'hidden',
            $kind->canBeActedOn($item) => 'shown',
            default => 'handled',
        };
    }

    private function maySuspendOwnerOf(Report $report): bool
    {
        $item = $report->reportable;
        $owner = $item instanceof Model ? $this->kind($report)->owner($item) : null;

        return $owner instanceof User
            && $owner->isActive()
            && ! $owner->isAdmin()
            // Acting on an account is suspending it already.
            && ! $item instanceof User
            && $this->admin()->mayAdminister(AdminPermissions::for('Suspend', 'User'));
    }

    private function itemUrl(Report $report): ?string
    {
        $item = $report->reportable;
        $admin = $this->admin();

        if (! $item instanceof Model) {
            return null;
        }

        [$resource, $record] = match ($report->reportable_type) {
            'property' => [PropertyResource::class, $item],
            'provider' => [ProviderResource::class, $item],
            'place' => [PlaceResource::class, $item],
            'used_item' => [UsedItemResource::class, $item],
            'request' => [ServiceRequestResource::class, $item],
            'request_reply' => [ServiceRequestResource::class, $item instanceof RequestReply ? $item->request_id : null],
            'user' => [UserResource::class, $item],
            default => [null, null],
        };

        return $resource !== null && $record !== null && $admin->can('view', $item instanceof RequestReply ? $item->request : $item)
            ? $resource::getUrl('view', ['record' => $record])
            : null;
    }

    private function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }
}
