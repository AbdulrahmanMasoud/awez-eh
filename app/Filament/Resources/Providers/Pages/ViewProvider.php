<?php

declare(strict_types=1);

namespace App\Filament\Resources\Providers\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\SignPrivateMediaUrl;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Services\Actions\ApproveProvider;
use App\Domains\Services\Actions\ApproveVerification;
use App\Domains\Services\Actions\RejectProvider;
use App\Domains\Services\Actions\RejectVerification;
use App\Domains\Services\Actions\RevealProviderOwnerPhone;
use App\Domains\Services\Actions\TakeDownProvider;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Enums\VerificationRejectionReason;
use App\Domains\Services\Exceptions\VerificationNotAllowed;
use App\Domains\Services\Models\Provider;
use App\Filament\Resources\Concerns\ModeratesRecord;
use App\Filament\Resources\Providers\ProviderResource;
use App\Filament\Support\ReasonForm;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Js;
use LogicException;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

/**
 * A craftsman's page: the moves the status machine allows a moderator now (approve, reject, take
 * down), "show number", and the verification request: its ID images through signed links, each
 * one logged, and the decision.
 */
final class ViewProvider extends ViewRecord
{
    use ModeratesRecord;

    #[\Override]
    protected static string $resource = ProviderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->revealOwnerPhone(),
            ...$this->moderationActions(),
            $this->openVerificationDocument(),
            $this->approveVerification(),
            $this->rejectVerification(),
        ];
    }

    protected function approveContent(User $admin): void
    {
        resolve(ApproveProvider::class)->handle($this->provider(), $admin);
    }

    protected function rejectContent(User $admin, string $reason): void
    {
        resolve(RejectProvider::class)->handle($this->provider(), $admin, $reason);
    }

    protected function takeDownContent(User $admin, string $reason): void
    {
        resolve(TakeDownProvider::class)->handle($this->provider(), $admin, $reason);
    }

    private function revealOwnerPhone(): Action
    {
        return Action::make('revealOwnerPhone')
            ->label(__('admin.users.actions.reveal_phone'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->authorize('revealOwnerPhone')
            ->action(function (RevealProviderOwnerPhone $revealProviderOwnerPhone): void {
                $phone = $revealProviderOwnerPhone->handle($this->provider(), $this->admin());

                Notification::make()
                    ->info()
                    ->title(__('admin.users.actions.revealed_phone', ['phone' => $phone?->national() ?? '—']))
                    ->persistent()
                    ->send();
            });
    }

    /**
     * One of the ID images, chosen by what it shows, opened in a new tab through a signed URL made
     * on the click, for 5 minutes, and logged (SignPrivateMediaUrl).
     */
    private function openVerificationDocument(): Action
    {
        return Action::make('openVerificationDocument')
            ->label(__('admin.providers.actions.open_document'))
            ->icon(Heroicon::OutlinedIdentification)
            ->color('gray')
            ->authorize('verify')
            ->visible(fn (): bool => $this->provider()->getMedia(Provider::VERIFICATION_DOCUMENTS)->isNotEmpty())
            ->schema(fn (): array => [
                Select::make('document')
                    ->label(__('admin.providers.fields.verification_documents'))
                    ->options($this->documentOptions())
                    ->required(),
            ])
            ->action(function (array $data, SignPrivateMediaUrl $signPrivateMediaUrl): void {
                $media = $this->provider()->getMedia(Provider::VERIFICATION_DOCUMENTS)
                    ->first(fn (SpatieMedia $media): bool => $media instanceof Media && $media->id === ($data['document'] ?? null));

                abort_unless($media instanceof Media, 404);

                $this->js('window.open('.Js::from($signPrivateMediaUrl->handle($this->admin(), $media)).', "_blank", "noopener")');
            });
    }

    private function approveVerification(): Action
    {
        return Action::make('approveVerification')
            ->label(__('admin.providers.actions.approve_verification'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('verify')
            ->visible(fn (): bool => $this->provider()->verification === ProviderVerification::Pending)
            ->requiresConfirmation()
            ->action(function (ApproveVerification $approveVerification): void {
                $this->decide(fn (): Provider => $approveVerification->handle($this->provider(), $this->admin()), 'admin.providers.verification_approved');
            });
    }

    private function rejectVerification(): Action
    {
        return Action::make('rejectVerification')
            ->label(__('admin.providers.actions.reject_verification'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('verify')
            ->visible(fn (): bool => $this->provider()->verification === ProviderVerification::Pending)
            ->modalDescription(__('admin.providers.reject_verification_help'))
            ->schema(ReasonForm::fields(VerificationRejectionReason::options()))
            ->action(function (array $data, RejectVerification $rejectVerification): void {
                $reason = VerificationRejectionReason::compose(
                    ...ReasonForm::read($data),
                    locale: $this->provider()->user?->preferredLocale() ?? Config::string('app.locale'),
                );

                $this->decide(fn (): Provider => $rejectVerification->handle($this->provider(), $this->admin(), $reason), 'admin.providers.verification_rejected');
            });
    }

    private function decide(callable $decision, string $done): void
    {
        try {
            $decision();
        } catch (VerificationNotAllowed|ReasonRequired $exception) {
            Notification::make()->warning()->title(__($exception instanceof VerificationNotAllowed ? 'admin.review.already_reviewed' : $exception->translationKey))->send();

            return;
        }

        $this->refreshFormData(['verification']);
        Notification::make()->success()->title(__($done))->send();
    }

    /**
     * @return array<string, string>
     */
    private function documentOptions(): array
    {
        $options = [];

        foreach ($this->provider()->getMedia(Provider::VERIFICATION_DOCUMENTS) as $media) {
            if ($media instanceof Media) {
                $shows = $media->getCustomProperty(Media::SHOWS);
                $options[$media->id] = (string) __('admin.providers.documents.'.(is_string($shows) ? $shows : 'other'));
            }
        }

        return $options;
    }

    private function provider(): Provider
    {
        $record = $this->getRecord();

        return $record instanceof Provider ? $record : throw new LogicException('This page shows craftsmen.');
    }
}
