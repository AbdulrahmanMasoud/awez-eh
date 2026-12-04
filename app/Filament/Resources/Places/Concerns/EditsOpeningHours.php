<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\Concerns;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Places\Actions\SetOpeningHours;
use App\Domains\Places\Data\OpeningShift;
use App\Domains\Places\Exceptions\OpeningHoursOverlap;
use App\Domains\Places\Models\Place;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use LogicException;

/**
 * The week editor of a place's page: a list of shifts under each weekday, saved as a whole
 * through SetOpeningHours, which refuses shifts that overlap. For whoever may edit the place
 * (the record's policy, `update`: a place nobody owns yet).
 *
 * @phpstan-require-extends Page
 */
trait EditsOpeningHours
{
    private const int DAYS = 7;

    private const int MAX_SHIFTS_A_DAY = 3;

    protected function editHoursAction(): Action
    {
        return Action::make('editHours')
            ->label(__('admin.places.hours.edit'))
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->authorize('update')
            ->modalDescription(__('admin.places.hours.help'))
            ->fillForm(fn (): array => $this->weekState())
            ->schema(array_map(
                fn (int $weekday): Repeater => Repeater::make("day_{$weekday}")
                    ->label(__("places.weekdays.{$weekday}"))
                    ->schema([
                        TimePicker::make('opens_at')->label(__('admin.places.hours.opens_at'))->seconds(false)->required(),
                        TimePicker::make('closes_at')->label(__('admin.places.hours.closes_at'))->seconds(false)->required(),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->maxItems(self::MAX_SHIFTS_A_DAY)
                    ->reorderable(false)
                    ->addActionLabel(__('admin.places.hours.add_shift')),
                range(0, self::DAYS - 1),
            ))
            ->action(function (array $data, SetOpeningHours $setOpeningHours): void {
                $admin = Filament::auth()->user();

                if (! $admin instanceof User) {
                    throw new LogicException('An admin is signed in.');
                }

                try {
                    $setOpeningHours->handle($this->hoursPlace(), $admin, $this->shiftsFrom($data));
                } catch (OpeningHoursOverlap|NotEditable $exception) {
                    Notification::make()->danger()->title(__($exception->translationKey))->send();

                    return;
                }

                Notification::make()->success()->title(__('admin.places.hours.saved'))->send();
            });
    }

    /**
     * @return array<string, list<array{opens_at: string, closes_at: string}>>
     */
    private function weekState(): array
    {
        $state = [];

        foreach (range(0, self::DAYS - 1) as $weekday) {
            $state["day_{$weekday}"] = [];
        }

        foreach ($this->hoursPlace()->openingHours()->get() as $hour) {
            $state["day_{$hour->weekday}"][] = ['opens_at' => substr($hour->opens_at, 0, 5), 'closes_at' => substr($hour->closes_at, 0, 5)];
        }

        return $state;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<OpeningShift>
     */
    private function shiftsFrom(array $data): array
    {
        $shifts = [];

        foreach (range(0, self::DAYS - 1) as $weekday) {
            $rows = $data["day_{$weekday}"] ?? [];

            foreach (is_array($rows) ? $rows : [] as $row) {
                if (is_array($row) && is_string($row['opens_at'] ?? null) && is_string($row['closes_at'] ?? null)) {
                    $shifts[] = new OpeningShift($weekday, substr($row['opens_at'], 0, 5), substr($row['closes_at'], 0, 5));
                }
            }
        }

        return $shifts;
    }

    private function hoursPlace(): Place
    {
        $record = $this->getRecord();

        return $record instanceof Place ? $record : throw new LogicException('This page shows places.');
    }
}
