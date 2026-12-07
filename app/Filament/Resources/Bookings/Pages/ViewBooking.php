<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bookings\Pages;

use App\Domains\Bookings\Actions\MoveBookingAsPlatform;
use App\Domains\Bookings\Actions\RescheduleBookingAsPlatform;
use App\Domains\Bookings\Actions\RevealBookingResidentPhone;
use App\Domains\Bookings\Data\NewBooking;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingMoves;
use App\Domains\Identity\Models\User;
use App\Exceptions\DomainException;
use App\Filament\Resources\Bookings\BookingResource;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * A booking's page: what was booked, by whom, and every step of its timeline with who made it.
 * For a viewing the platform runs, the sales team answers and ends it from here, as the
 * platform (BookingStateMachine decides which buttons show), gives it a new time, and may look
 * at the resident's number to arrange it.
 */
final class ViewBooking extends ViewRecord
{
    private const int MIN_REASON = 3;

    /** The moves that end a booking against the resident's wish need a reason the resident reads. */
    private const array NEEDS_REASON = [BookingMove::Decline, BookingMove::Cancel];

    #[\Override]
    protected static string $resource = BookingResource::class;

    /**
     * The page names the account behind every step. Loaded here on every round trip: Livewire
     * restores the record without them (strict models).
     */
    #[\Override]
    public function getRecord(): Model
    {
        return parent::getRecord()->loadMissing(['bookable', 'resident', 'counterpart', 'timeline.actor']);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->move(BookingMove::Confirm, Heroicon::OutlinedCheck, 'success'),
            $this->move(BookingMove::Complete, Heroicon::OutlinedCheckBadge, 'success'),
            $this->reschedule(),
            $this->move(BookingMove::NoShow, Heroicon::OutlinedUserMinus, 'gray'),
            $this->move(BookingMove::Decline, Heroicon::OutlinedXMark, 'danger'),
            $this->move(BookingMove::Cancel, Heroicon::OutlinedNoSymbol, 'danger'),
            $this->revealResidentPhone(),
        ];
    }

    private function move(BookingMove $move, Heroicon $icon, string $color): Action
    {
        $needsReason = in_array($move, self::NEEDS_REASON, true);

        return Action::make($move->value)
            ->label(__("admin.bookings.actions.{$move->value}"))
            ->icon($icon)
            ->color($color)
            ->authorize('runBrokered')
            ->visible(fn (): bool => in_array($move->value, $this->allowed(), true))
            ->modalDescription(__('admin.bookings.help.platform'))
            ->schema([
                Textarea::make('note')
                    ->label(__($needsReason ? 'admin.bookings.fields.reason' : 'admin.bookings.fields.step_note'))
                    ->required($needsReason)
                    ->minLength($needsReason ? self::MIN_REASON : null)
                    ->maxLength(NewBooking::NOTE_MAX_LENGTH)
                    ->rows(3),
            ])
            ->action(function (array $data, MoveBookingAsPlatform $moveBookingAsPlatform) use ($move): void {
                $note = is_string($data['note'] ?? null) ? $data['note'] : null;

                $this->run(fn (): Booking => $moveBookingAsPlatform->handle($this->booking(), $move, $this->admin(), $note), 'admin.bookings.moved');
            });
    }

    private function reschedule(): Action
    {
        $timezone = Config::string('awez.display_timezone');

        return Action::make(BookingMoves::RESCHEDULE)
            ->label(__('admin.bookings.actions.reschedule'))
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->authorize('runBrokered')
            ->visible(fn (): bool => in_array(BookingMoves::RESCHEDULE, $this->allowed(), true))
            ->modalDescription(__('admin.bookings.help.platform'))
            ->schema([
                // Picked on Cairo's clock, kept in UTC.
                DateTimePicker::make('scheduled_at')->label(__('admin.bookings.fields.new_scheduled_at'))->required()->seconds(false)->timezone($timezone),
                Textarea::make('reason')->label(__('admin.bookings.fields.reason'))->required()->minLength(self::MIN_REASON)->maxLength(NewBooking::NOTE_MAX_LENGTH)->rows(3),
            ])
            ->action(function (array $data, RescheduleBookingAsPlatform $rescheduleBookingAsPlatform): void {
                $at = CarbonImmutable::parse(is_string($data['scheduled_at'] ?? null) ? $data['scheduled_at'] : 'now', 'UTC');
                $reason = is_string($data['reason'] ?? null) ? $data['reason'] : '';

                $this->run(fn (): Booking => $rescheduleBookingAsPlatform->handle($this->booking(), $this->admin(), $at, $reason), 'admin.bookings.rescheduled');
            });
    }

    /**
     * The resident's full number, to arrange the viewing, and an entry in the activity log each time.
     */
    private function revealResidentPhone(): Action
    {
        return Action::make('revealResidentPhone')
            ->label(__('admin.bookings.actions.reveal_phone'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->authorize('revealResidentPhone')
            ->requiresConfirmation()
            ->modalDescription(__('admin.bookings.help.reveal_phone'))
            ->action(function (RevealBookingResidentPhone $revealBookingResidentPhone): void {
                $phone = $revealBookingResidentPhone->handle($this->booking(), $this->admin());

                Notification::make()
                    ->info()
                    ->title(__('admin.bookings.revealed_phone', ['phone' => $phone?->national() ?? '—']))
                    ->persistent()
                    ->send();
            });
    }

    /**
     * What the platform may do to this booking now.
     *
     * @return list<string>
     */
    private function allowed(): array
    {
        $booking = $this->booking();

        return $booking->isBrokeredViewing()
            ? resolve(BookingMoves::class)->allowedTo(BookingActor::Platform, $booking->kind, $booking->status)
            : [];
    }

    private function run(callable $action, string $done): void
    {
        try {
            $action();
        } catch (DomainException $exception) {
            Notification::make()->warning()->title(__($exception->translationKey))->send();

            return;
        }

        $this->record = $this->booking()->refresh();
        Notification::make()->success()->title(__($done))->send();
    }

    private function booking(): Booking
    {
        $record = $this->getRecord();

        return $record instanceof Booking ? $record : throw new LogicException('This page shows bookings.');
    }

    private function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }
}
