<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlaceClaims;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\PlaceClaim;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\PlaceClaims\Pages\ListPlaceClaims;
use App\Filament\Resources\PlaceClaims\Pages\ViewPlaceClaim;
use App\Filament\Resources\Places\PlaceResource;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use UnitEnum;

/**
 * طلبات الملكية under المحتوى: residents' claims that a place nobody owns is theirs, oldest
 * first. A moderator opens the proof through signed links, approves (the place gets its owner)
 * or rejects with a reason; the claimant is notified. Nothing is created or edited here.
 */
final class PlaceClaimResource extends Resource
{
    #[\Override]
    protected static ?string $model = PlaceClaim::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    #[\Override]
    protected static ?int $navigationSort = 4;

    #[\Override]
    protected static ?string $slug = 'place-claims';

    public static function getModelLabel(): string
    {
        return (string) __('admin.place_claims.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.place_claims.plural');
    }

    /** How many claims wait, for those who decide them. */
    public static function getNavigationBadge(): ?string
    {
        $admin = Filament::auth()->user();

        if (! $admin instanceof User || ! $admin->mayAdminister(AdminPermissions::for('Decide', 'PlaceClaim'))) {
            return null;
        }

        $waiting = PlaceClaim::query()->where('status', ClaimStatus::Pending)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['place', 'user']))
            ->columns([
                TextColumn::make('place.name')->label(__('admin.place_claims.fields.place'))->wrap(),
                TextColumn::make('user.name')->label(__('admin.place_claims.fields.claimant')),
                self::statusColumn(),
                TextColumn::make('created_at')->label(__('admin.place_claims.fields.created_at'))->since(),
                TextColumn::make('decided_at')->label(__('admin.place_claims.fields.decided_at'))->since()->placeholder('—'),
            ])
            // Oldest first: whoever waited longest is decided first.
            ->defaultSort('created_at')
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $zone = Config::string('awez.display_timezone');

        return $schema->components([
            Section::make(__('admin.place_claims.sections.claim'))->columns(3)->schema([
                TextEntry::make('place.name')->label(__('admin.place_claims.fields.place'))
                    ->url(fn (PlaceClaim $record): string => PlaceResource::getUrl('view', ['record' => $record->place_id])),
                TextEntry::make('user.name')->label(__('admin.place_claims.fields.claimant')),
                // Masked, as every person's number is in the panel.
                TextEntry::make('claimant_phone')->label(__('admin.place_claims.fields.claimant_phone'))
                    ->state(fn (PlaceClaim $record): ?string => $record->user?->phone?->mask())
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
                TextEntry::make('note')->label(__('admin.place_claims.fields.note'))->columnSpanFull(),
                TextEntry::make('proof_count')->label(__('admin.place_claims.fields.proof'))
                    ->state(fn (PlaceClaim $record): int => $record->getMedia(PlaceClaim::PROOF)->count())
                    ->helperText(__('admin.place_claims.proof_help')),
                TextEntry::make('created_at')->label(__('admin.place_claims.fields.created_at'))->dateTime(timezone: $zone),
            ]),
            Section::make(__('admin.place_claims.sections.decision'))->columns(3)->schema([
                TextEntry::make('status')->label(__('admin.place_claims.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ClaimStatus $state): string => self::statusLabel($state))
                    ->color(fn (ClaimStatus $state): string => self::statusColor($state)),
                TextEntry::make('decider.name')->label(__('admin.place_claims.fields.decided_by'))->placeholder('—'),
                TextEntry::make('decided_at')->label(__('admin.place_claims.fields.decided_at'))->dateTime(timezone: $zone)->placeholder('—'),
                TextEntry::make('rejection_reason')->label(__('admin.place_claims.fields.rejection_reason'))->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlaceClaims::route('/'),
            'view' => ViewPlaceClaim::route('/{record}'),
        ];
    }

    public static function statusLabel(ClaimStatus $status): string
    {
        return (string) __("places.claim_statuses.{$status->value}");
    }

    private static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label(__('admin.place_claims.fields.status'))
            ->badge()
            ->formatStateUsing(fn (ClaimStatus $state): string => self::statusLabel($state))
            ->color(fn (ClaimStatus $state): string => self::statusColor($state));
    }

    private static function statusColor(ClaimStatus $status): string
    {
        return match ($status) {
            ClaimStatus::Pending => 'warning',
            ClaimStatus::Approved => 'success',
            ClaimStatus::Rejected => 'danger',
        };
    }
}
