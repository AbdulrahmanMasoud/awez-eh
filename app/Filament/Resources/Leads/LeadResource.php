<?php

declare(strict_types=1);

namespace App\Filament\Resources\Leads;

use App\Domains\Commissions\Enums\LeadChannel;
use App\Domains\Commissions\Models\Lead;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Leads\Pages\ListLeads;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use UnitEnum;

/**
 * العملاء المحتملين under النشاط: every resident who reached a brokered property, by chat or by
 * a viewing: what the platform's commission rests on (invariant 2). Read only, for the sales
 * team and super admins: a lead is written with the chat or the viewing that makes it and is
 * never changed; a correction is a row of its own, shown as one beside the lead it voids.
 */
final class LeadResource extends Resource
{
    public const string VALID = 'valid';

    public const string VOIDED = 'voided';

    public const string CORRECTION = 'correction';

    #[\Override]
    protected static ?string $model = Lead::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Activity;

    #[\Override]
    protected static ?int $navigationSort = 3;

    #[\Override]
    protected static ?string $slug = 'leads';

    public static function getModelLabel(): string
    {
        return (string) __('admin.leads.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.leads.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(__('admin.leads.help'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['property', 'resident', 'voidingLead']))
            ->columns([
                TextColumn::make('channel')->label(__('admin.leads.fields.channel'))->badge()->color('info')
                    ->formatStateUsing(fn (LeadChannel $state): string => $state->label()),
                TextColumn::make('property.title')->label(__('admin.leads.fields.property'))->wrap(),
                TextColumn::make('resident.name')->label(__('admin.leads.fields.resident')),
                // Masked: a lead is a record of the commission, not a way to the resident's number.
                TextColumn::make('resident_phone')->label(__('admin.leads.fields.resident_phone'))
                    ->state(fn (Lead $record): ?string => $record->resident?->phone?->mask())
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
                TextColumn::make('state')->label(__('admin.leads.fields.state'))->badge()
                    ->state(fn (Lead $record): string => self::state($record))
                    ->formatStateUsing(fn (string $state): string => (string) __("admin.leads.states.{$state}"))
                    ->color(fn (string $state): string => $state === self::VALID ? 'success' : 'gray')
                    ->description(fn (Lead $record): ?string => $record->void_reason),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.leads.fields.created_at'))->dateTime(timezone: Config::string('awez.display_timezone'))->extraAttributes(['dir' => 'ltr'])
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('channel')->label(__('admin.leads.fields.channel'))
                    ->options([LeadChannel::Chat->value => LeadChannel::Chat->label(), LeadChannel::Viewing->value => LeadChannel::Viewing->label()]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLeads::route('/')];
    }

    /** A correction, a lead a correction voided, or a lead that stands. */
    public static function state(Lead $lead): string
    {
        return match (true) {
            $lead->voids_lead_id !== null => self::CORRECTION,
            $lead->voidingLead instanceof Lead => self::VOIDED,
            default => self::VALID,
        };
    }
}
