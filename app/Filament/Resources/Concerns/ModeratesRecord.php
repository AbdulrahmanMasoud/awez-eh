<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\RevealContentOwnerPhone;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentActor;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Moderation\Support\ReasonList;
use App\Filament\Support\ReasonForm;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * A moderated record's page: the moves the status machine allows a moderator now (approve,
 * reject, take down), each authorized by the record's policy (`approve`, `reject`) and done by
 * the owning domain's Actions, which the page names; and "show number" for its owner's account.
 *
 * @phpstan-require-extends ViewRecord
 */
trait ModeratesRecord
{
    /** The domain's Action that publishes it. */
    abstract protected function approveContent(User $admin): void;

    /** The domain's Action that refuses what waits for review. */
    abstract protected function rejectContent(User $admin, string $reason): void;

    /** The domain's Action that takes down what is public. */
    abstract protected function takeDownContent(User $admin, string $reason): void;

    /**
     * @return list<Action>
     */
    protected function moderationActions(): array
    {
        return [
            $this->approveAction(),
            $this->refuseAction('reject', ContentAction::Reject),
            $this->refuseAction('takeDown', ContentAction::TakeDown),
        ];
    }

    /** The reasons the reject and take-down forms offer; a kind with its own reasons adds them. */
    protected function rejectionReasons(): ReasonList
    {
        return ReasonList::common();
    }

    /**
     * "Show number": the full number of the account that owns the record, for whoever the record's
     * policy lets (`revealOwnerPhone`), logged without the number. Hidden while nobody owns it.
     */
    protected function revealOwnerPhoneAction(): Action
    {
        return Action::make('revealOwnerPhone')
            ->label(__('admin.users.actions.reveal_phone'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->authorize('revealOwnerPhone')
            ->visible(fn (): bool => $this->moderated()->contentOwner() instanceof User)
            ->action(function (RevealContentOwnerPhone $revealContentOwnerPhone): void {
                $phone = $revealContentOwnerPhone->handle($this->moderated(), $this->admin());

                Notification::make()
                    ->info()
                    ->title(__('admin.users.actions.revealed_phone', ['phone' => $phone?->national() ?? '—']))
                    ->persistent()
                    ->send();
            });
    }

    protected function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }

    private function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('admin.review.approve'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->authorize('approve')
            ->visible(fn (): bool => $this->moderatorMay(ContentAction::Approve))
            ->action(function (): void {
                $this->attempt(fn () => $this->approveContent($this->admin()), 'admin.review.approved');
            });
    }

    private function refuseAction(string $name, ContentAction $action): Action
    {
        return Action::make($name)
            ->label(__($action === ContentAction::Reject ? 'admin.review.reject' : 'admin.review.take_down'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->authorize('reject')
            ->visible(fn (): bool => $this->moderatorMay($action))
            ->modalDescription(__('admin.review.reject_help'))
            ->schema(fn (): array => ReasonForm::fields($this->rejectionReasons()->options()))
            ->action(function (array $data) use ($action): void {
                $reason = $this->rejectionReasons()->compose(
                    ...ReasonForm::read($data),
                    locale: $this->moderated()->contentOwner()?->preferredLocale() ?? Config::string('app.locale'),
                );

                $this->attempt(fn () => $action === ContentAction::Reject
                    ? $this->rejectContent($this->admin(), $reason)
                    : $this->takeDownContent($this->admin(), $reason), 'admin.review.rejected');
            });
    }

    private function moderatorMay(ContentAction $action): bool
    {
        return resolve(ContentStatusMachine::class)->allows($this->moderated()->contentState(), $action, ContentActor::Moderator);
    }

    private function attempt(callable $move, string $done): void
    {
        try {
            $move();
        } catch (ActionNotAllowed) {
            Notification::make()->warning()->title(__('admin.review.already_reviewed'))->send();

            return;
        }

        $this->refreshFormData(['status']);
        Notification::make()->success()->title(__($done))->send();
    }

    private function moderated(): Model&ModeratedContent
    {
        $record = $this->getRecord();

        return $record instanceof ModeratedContent ? $record : throw new LogicException('This page shows moderated content.');
    }
}
