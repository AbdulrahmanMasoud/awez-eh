<?php

declare(strict_types=1);

namespace App\Filament\Resources\ServiceRequests\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Actions\CloseRequestAsAdmin;
use App\Domains\Requests\Actions\RematchRequest;
use App\Domains\Requests\Actions\ReplyAsPlatform;
use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Enums\RequestCloseReason;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Exceptions\DomainException;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Support\ReasonForm;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * A request's page: who it was shown to and who answered, and what an admin may do with it:
 * close it with a reason the resident reads, run its matching again at twice the radius, or, for
 * a real-estate request, answer it as the platform.
 */
final class ViewServiceRequest extends ViewRecord
{
    #[\Override]
    protected static string $resource = ServiceRequestResource::class;

    /**
     * The page names every matched account and every replier. They are loaded here, one query
     * each, on every round trip: Livewire restores the record without them, and a row among
     * several does not load its account by itself (strict models).
     */
    #[\Override]
    public function getRecord(): Model
    {
        return parent::getRecord()->loadMissing(['matches.user', 'replies.user']);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->answerAsPlatform(),
            $this->rematch(),
            $this->close(),
        ];
    }

    private function close(): Action
    {
        return Action::make('close')
            ->label(__('admin.requests.actions.close'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->authorize('close')
            ->visible(fn (): bool => $this->request()->isOpen())
            ->modalDescription(__('admin.requests.close_help'))
            ->schema(ReasonForm::fields(RequestCloseReason::options()))
            ->action(function (array $data, CloseRequestAsAdmin $closeRequestAsAdmin): void {
                $reason = RequestCloseReason::compose(
                    ...ReasonForm::read($data),
                    locale: $this->request()->user?->preferredLocale() ?? Config::string('app.locale'),
                );

                $this->run(fn (): ServiceRequest => $closeRequestAsAdmin->handle($this->request(), $this->admin(), $reason), 'admin.requests.closed');
            });
    }

    private function rematch(): Action
    {
        return Action::make('rematch')
            ->label(__('admin.requests.actions.rematch'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->authorize('rematch')
            ->requiresConfirmation()
            ->modalDescription(__('admin.requests.rematch_help'))
            ->action(function (RematchRequest $rematchRequest): void {
                $this->run(fn () => $rematchRequest->handle($this->request(), $this->admin()), 'admin.requests.rematched');
            });
    }

    private function answerAsPlatform(): Action
    {
        return Action::make('answerAsPlatform')
            ->label(__('admin.requests.actions.answer'))
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->authorize('answerAsPlatform')
            ->modalDescription(__('admin.requests.answer_help'))
            ->schema([
                Textarea::make('body')
                    ->label(__('admin.requests.fields.reply'))
                    ->required()
                    ->minLength(ReplyDraft::MIN_LENGTH)
                    ->maxLength(ReplyDraft::MAX_LENGTH)
                    ->rows(4),
            ])
            ->action(function (array $data, ReplyAsPlatform $replyAsPlatform): void {
                $body = is_string($data['body'] ?? null) ? $data['body'] : '';

                $this->run(fn (): RequestReply => $replyAsPlatform->handle($this->request(), $this->admin(), $body), 'admin.requests.answered');
            });
    }

    private function run(callable $action, string $done): void
    {
        try {
            $action();
        } catch (DomainException $exception) {
            Notification::make()->warning()->title(__($exception->translationKey))->send();

            return;
        }

        $this->record = $this->request()->refresh();
        Notification::make()->success()->title(__($done))->send();
    }

    private function request(): ServiceRequest
    {
        $record = $this->getRecord();

        return $record instanceof ServiceRequest ? $record : throw new LogicException('This page shows requests.');
    }

    private function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }
}
