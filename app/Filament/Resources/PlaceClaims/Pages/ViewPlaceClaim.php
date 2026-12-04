<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlaceClaims\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\SignPrivateMediaUrl;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Places\Actions\ApprovePlaceClaim;
use App\Domains\Places\Actions\RejectPlaceClaim;
use App\Domains\Places\Enums\ClaimRejectionReason;
use App\Domains\Places\Exceptions\ClaimAlreadyDecided;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\PlaceClaim;
use App\Filament\Resources\PlaceClaims\PlaceClaimResource;
use App\Filament\Support\ReasonForm;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Js;
use LogicException;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

/**
 * A claim's page: who claims which place and why, the proof through a signed link made on the
 * click (each opening logged), and the decision: approve, or reject with a reason the claimant
 * reads in their own language.
 */
final class ViewPlaceClaim extends ViewRecord
{
    #[\Override]
    protected static string $resource = PlaceClaimResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->openProof(),
            $this->approve(),
            $this->reject(),
        ];
    }

    private function openProof(): Action
    {
        return Action::make('openProof')
            ->label(__('admin.place_claims.actions.open_proof'))
            ->icon(Heroicon::OutlinedDocumentMagnifyingGlass)
            ->color('gray')
            ->authorize('decide')
            ->visible(fn (): bool => $this->claim()->getMedia(PlaceClaim::PROOF)->isNotEmpty())
            ->schema(fn (): array => [
                Select::make('proof')
                    ->label(__('admin.place_claims.fields.proof'))
                    ->options($this->proofOptions())
                    ->required(),
            ])
            ->action(function (array $data, SignPrivateMediaUrl $signPrivateMediaUrl): void {
                $media = $this->claim()->getMedia(PlaceClaim::PROOF)
                    ->first(fn (SpatieMedia $media): bool => $media instanceof Media && $media->id === ($data['proof'] ?? null));

                abort_unless($media instanceof Media, 404);

                $this->js('window.open('.Js::from($signPrivateMediaUrl->handle($this->admin(), $media)).', "_blank", "noopener")');
            });
    }

    private function approve(): Action
    {
        return Action::make('approve')
            ->label(__('admin.place_claims.actions.approve'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->authorize('decide')
            ->visible(fn (): bool => $this->claim()->isPending())
            ->requiresConfirmation()
            ->modalDescription(__('admin.place_claims.approve_help'))
            ->action(function (ApprovePlaceClaim $approvePlaceClaim): void {
                $this->decide(fn (): PlaceClaim => $approvePlaceClaim->handle($this->claim(), $this->admin()), 'admin.place_claims.approved');
            });
    }

    private function reject(): Action
    {
        return Action::make('reject')
            ->label(__('admin.place_claims.actions.reject'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->authorize('decide')
            ->visible(fn (): bool => $this->claim()->isPending())
            ->modalDescription(__('admin.place_claims.reject_help'))
            ->schema(ReasonForm::fields(ClaimRejectionReason::options()))
            ->action(function (array $data, RejectPlaceClaim $rejectPlaceClaim): void {
                $reason = ClaimRejectionReason::compose(
                    ...ReasonForm::read($data),
                    locale: $this->claim()->user?->preferredLocale() ?? Config::string('app.locale'),
                );

                $this->decide(fn (): PlaceClaim => $rejectPlaceClaim->handle($this->claim(), $this->admin(), $reason), 'admin.place_claims.rejected');
            });
    }

    private function decide(callable $decision, string $done): void
    {
        try {
            $decision();
        } catch (ClaimAlreadyDecided) {
            Notification::make()->warning()->title(__('admin.review.already_reviewed'))->send();

            return;
        } catch (PlaceAlreadyOwned) {
            Notification::make()->warning()->title(__('admin.place_claims.place_owned'))->send();

            return;
        } catch (ReasonRequired $exception) {
            Notification::make()->warning()->title(__($exception->translationKey))->send();

            return;
        }

        $this->refreshFormData(['status']);
        Notification::make()->success()->title(__($done))->send();
    }

    /**
     * @return array<string, string>
     */
    private function proofOptions(): array
    {
        $options = [];

        foreach ($this->claim()->getMedia(PlaceClaim::PROOF)->values() as $index => $media) {
            if ($media instanceof Media) {
                $options[$media->id] = (string) __('admin.place_claims.proof', ['number' => $index + 1]);
            }
        }

        return $options;
    }

    private function claim(): PlaceClaim
    {
        $record = $this->getRecord();

        return $record instanceof PlaceClaim ? $record : throw new LogicException('This page shows claims.');
    }

    private function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }
}
