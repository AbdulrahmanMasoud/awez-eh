<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use App\Filament\Navigation\AdminNavigationGroup;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use UnitEnum;

/**
 * اللي الناس دورت عليه: what residents searched for in a week, the terms that found nothing
 * first, then the most searched. It tells the owner which craftsmen and places to add next.
 * Read only, for the roles that hold `View:SearchedTerms` (super admins and data entry). A row
 * is a term in an area, counted over the week; nothing says who searched.
 */
final class SearchedTerms extends Page implements HasTable
{
    use InteractsWithTable;

    /** How many weeks back the week filter offers. */
    private const int WEEKS_OFFERED = 12;

    /** What the last search of the term in the week found. */
    private const string LAST_RESULTS = '(array_agg(results_count order by searched_on desc, updated_at desc))[1]';

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Activity;

    #[\Override]
    protected static ?int $navigationSort = 1;

    #[\Override]
    protected static ?string $slug = 'searched-terms';

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::SEARCHED_TERMS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.searched_terms.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.searched_terms.label');
    }

    public function getSubheading(): string
    {
        return (string) __('admin.searched_terms.help');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * A row is a term in an area, not a row of the table: its key is the two together.
     *
     * @param  Model|array<string, mixed>  $record
     */
    public function getTableRecordKey(Model|array $record): string
    {
        $term = $record instanceof SearchedTerm ? $record->term : '';
        $area = $record instanceof SearchedTerm ? $record->area->value : '';

        return $area.'|'.$term;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(SearchedTerm::query()
                ->select(['term', 'area'])
                ->selectRaw('sum(count) as searches')
                ->selectRaw(self::LAST_RESULTS.' as last_results')
                ->selectRaw('max(searched_on) as last_searched_on')
                ->groupBy('term', 'area'))
            // Nothing found first, then the most searched. The rows are groups: there is no key to sort by.
            ->defaultKeySort(false)
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('('.self::LAST_RESULTS.' = 0) desc')
                ->orderByRaw('sum(count) desc')
                ->orderBy('term')
                ->orderBy('area'))
            ->columns([
                TextColumn::make('term')->label(__('admin.searched_terms.fields.term'))->weight('medium'),
                TextColumn::make('area')
                    ->label(__('admin.searched_terms.fields.area'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (SearchArea $state): string => $this->areaLabel($state)),
                TextColumn::make('searches')->label(__('admin.searched_terms.fields.searches'))->numeric()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('last_results')
                    ->label(__('admin.searched_terms.fields.results'))
                    ->badge()
                    ->color(fn (mixed $state): string => is_numeric($state) && (int) $state === 0 ? 'danger' : 'success')
                    ->formatStateUsing(fn (mixed $state): string => is_numeric($state) && (int) $state === 0
                        ? (string) __('admin.searched_terms.nothing_found')
                        : (is_scalar($state) ? (string) $state : ''))
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('last_searched_on')->label(__('admin.searched_terms.fields.last_searched_on'))->date('Y-m-d')->extraAttributes(['dir' => 'ltr']),
            ])
            ->filters([
                SelectFilter::make('week')
                    ->label(__('admin.searched_terms.fields.week'))
                    ->options(fn (): array => $this->weeks())
                    ->default($this->weekStart(Date::now())->toDateString())
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        is_string($data['value'] ?? null) ? $data['value'] : null,
                        fn (Builder $query, string $start): Builder => $query->whereBetween('searched_on', [$start, Date::parse($start)->addDays(CarbonInterface::DAYS_PER_WEEK - 1)->toDateString()]),
                    )),
                SelectFilter::make('area')
                    ->label(__('admin.searched_terms.fields.area'))
                    ->options(fn (): array => array_column(array_map(
                        fn (SearchArea $area): array => [$area->value, $this->areaLabel($area)],
                        SearchArea::cases(),
                    ), 1, 0)),
                TernaryFilter::make('found')
                    ->label(__('admin.searched_terms.fields.results'))
                    ->trueLabel(__('admin.searched_terms.found_something'))
                    ->falseLabel(__('admin.searched_terms.nothing_found'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->havingRaw(self::LAST_RESULTS.' > 0'),
                        false: fn (Builder $query): Builder => $query->havingRaw(self::LAST_RESULTS.' = 0'),
                    ),
            ]);
    }

    /**
     * The weeks to choose from, the current one first, named by their first day. A week starts
     * on Saturday, as Egypt's does; days are UTC days, as they are stored.
     *
     * @return array<string, string>
     */
    private function weeks(): array
    {
        $start = $this->weekStart(Date::now());
        $weeks = [];

        for ($back = 0; $back < self::WEEKS_OFFERED; $back++) {
            $from = $start->subWeeks($back);
            $weeks[$from->toDateString()] = $back === 0
                ? (string) __('admin.searched_terms.this_week')
                : (string) __('admin.searched_terms.week_of', ['date' => $from->toDateString()]);
        }

        return $weeks;
    }

    private function weekStart(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->utc()->startOfWeek(CarbonInterface::SATURDAY);
    }

    private function areaLabel(SearchArea $area): string
    {
        return (string) __("admin.searched_terms.areas.{$area->value}");
    }
}
