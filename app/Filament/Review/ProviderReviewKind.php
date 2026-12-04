<?php

declare(strict_types=1);

namespace App\Filament\Review;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Services\Actions\ApproveProvider;
use App\Domains\Services\Actions\RejectProvider;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Filament\Resources\Providers\ProviderResource;
use App\Filament\Review\Concerns\ReviewsModeratedContent;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Craftsmen's profiles in المراجعة. A profile with a verification request waiting is flagged: the
 * request is decided on the craftsman's own page, apart from the profile's review.
 */
final readonly class ProviderReviewKind implements ReviewableKind
{
    use ReviewsModeratedContent;

    public function key(): string
    {
        return 'providers';
    }

    public function label(): string
    {
        return (string) __('admin.providers.plural');
    }

    protected function model(): string
    {
        return Provider::class;
    }

    protected function subject(): string
    {
        return 'Provider';
    }

    public function title(Model $record): string
    {
        return $this->provider($record)->display_name;
    }

    public function thumbnail(Model $record): ?string
    {
        $provider = $this->provider($record);
        $photo = $provider->getFirstMedia(Provider::AVATAR) ?? $provider->getFirstMedia(Provider::WORK);

        return $photo instanceof Media ? $photo->conversionUrl(MediaConversions::THUMB) : null;
    }

    public function flags(Model $record): array
    {
        return [
            ...($this->provider($record)->verification === ProviderVerification::Pending ? [(string) __('admin.review.flags.verification_request')] : []),
            ...$this->reviewFlags($record),
        ];
    }

    public function url(Model $record): string
    {
        return ProviderResource::getUrl('view', ['record' => $record]);
    }

    public function approve(Model $record, User $admin): void
    {
        resolve(ApproveProvider::class)->handle($this->provider($record), $admin);
    }

    public function reject(Model $record, User $admin, string $reason): void
    {
        resolve(RejectProvider::class)->handle($this->provider($record), $admin, $reason);
    }

    private function provider(Model $record): Provider
    {
        return $record instanceof Provider ? $record : throw new LogicException('This kind reviews craftsmen.');
    }
}
