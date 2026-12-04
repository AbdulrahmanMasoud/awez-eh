<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Support\ContentLog;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Spatie\Activitylog\Models\Activity;

/**
 * What every moderated kind's screens share in the panel: the status badge, a tab per status with
 * its count, the review's columns, and the status history from both logs.
 */
final class ModerationFields
{
    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label(__('admin.content.fields.status'))
            ->badge()
            ->formatStateUsing(fn (ContentStatus $state): string => self::statusLabel($state))
            ->color(fn (ContentStatus $state): string => self::statusColor($state));
    }

    public static function statusEntry(): TextEntry
    {
        return TextEntry::make('status')
            ->label(__('admin.content.fields.status'))
            ->badge()
            ->formatStateUsing(fn (ContentStatus $state): string => self::statusLabel($state))
            ->color(fn (ContentStatus $state): string => self::statusColor($state));
    }

    /**
     * Who reviewed it, when, and why it was refused: beside the status on a record's page.
     *
     * @return list<TextEntry>
     */
    public static function reviewEntries(): array
    {
        $zone = Config::string('awez.display_timezone');

        return [
            TextEntry::make('rejection_reason')->label(__('admin.content.fields.rejection_reason'))->placeholder('—'),
            TextEntry::make('reviewer.name')->label(__('admin.content.fields.reviewer'))->placeholder('—'),
            TextEntry::make('reviewed_at')->label(__('admin.content.fields.reviewed_at'))->dateTime(timezone: $zone)->placeholder('—'),
            TextEntry::make('published_at')->label(__('admin.content.fields.published_at'))->dateTime(timezone: $zone)->placeholder('—'),
        ];
    }

    public static function historySection(): Section
    {
        return Section::make(__('admin.content.sections.history'))->schema([
            RepeatableEntry::make('history')
                ->hiddenLabel()
                ->state(fn (Model $record): array => self::history($record))
                ->schema([
                    TextEntry::make('event')->hiddenLabel()->badge(),
                    TextEntry::make('change')->hiddenLabel(),
                    TextEntry::make('by')->hiddenLabel(),
                    // A time reads left to right inside Arabic text.
                    TextEntry::make('at')->hiddenLabel()->extraAttributes(['dir' => 'ltr']),
                    TextEntry::make('reason')->hiddenLabel()->placeholder('—'),
                ])
                ->columns(5)
                ->placeholder(__('admin.content.no_history')),
        ])->columnSpanFull();
    }

    /**
     * "All", then a tab per status with its count.
     *
     * @param  class-string<Model>  $model
     * @return array<string, Tab>
     */
    public static function statusTabs(string $model): array
    {
        $counts = $model::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $tabs = ['all' => Tab::make(__('admin.content.all'))];

        foreach (ContentStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make(self::statusLabel($status))
                ->badge(is_numeric($counts[$status->value] ?? null) ? (int) $counts[$status->value] : 0)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
        }

        return $tabs;
    }

    public static function statusLabel(ContentStatus $status): string
    {
        return (string) __("admin.content_statuses.{$status->value}");
    }

    public static function statusColor(ContentStatus $status): string
    {
        return match ($status) {
            ContentStatus::PendingReview => 'warning',
            ContentStatus::Published => 'success',
            ContentStatus::Rejected => 'danger',
            ContentStatus::Draft, ContentStatus::Paused, ContentStatus::Sold, ContentStatus::Rented, ContentStatus::Archived => 'gray',
        };
    }

    /**
     * The record's entries in both logs (moderators' and owners'), newest first: status changes,
     * and whatever else its Actions logged about it.
     *
     * @return list<array<string, string|null>>
     */
    public static function history(Model $record): array
    {
        return array_values(Activity::query()
            ->whereIn('log_name', ContentLog::LOGS)
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->with('causer')
            ->latest('id')
            ->get()
            ->map(function (Activity $entry): array {
                $old = $entry->attribute_changes?->get('old');
                $new = $entry->attribute_changes?->get('attributes');
                $from = is_array($old) && is_string($old['status'] ?? null) ? ContentStatus::tryFrom($old['status']) : null;
                $to = is_array($new) && is_string($new['status'] ?? null) ? ContentStatus::tryFrom($new['status']) : null;
                $causer = $entry->causer;
                $created = $entry->created_at;

                return [
                    'event' => (string) __('admin.activity.events.'.$entry->event),
                    'change' => $from instanceof ContentStatus && $to instanceof ContentStatus
                        ? (string) __('admin.content.status_change', ['from' => self::statusLabel($from), 'to' => self::statusLabel($to)])
                        : null,
                    'by' => $causer instanceof User ? $causer->name : null,
                    'at' => $created instanceof CarbonInterface ? $created->setTimezone(Config::string('awez.display_timezone'))->format('Y-m-d H:i') : null,
                    'reason' => is_string($entry->properties?->get('reason')) ? $entry->properties->get('reason') : null,
                ];
            })
            ->all());
    }
}
