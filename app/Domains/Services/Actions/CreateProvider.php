<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AttachUploads;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Services\Data\NewProvider;
use App\Domains\Services\Exceptions\ProviderExists;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\DB;

/**
 * A resident becomes a craftsman: one profile per account, with its trades, price list, picture
 * and work photos (from their uploads), as a draft or straight to review. The account is locked,
 * so two requests at once cannot both create it.
 */
final readonly class CreateProvider
{
    public function __construct(
        private AttachUploads $attachUploads,
        private ChangeProviderStatus $changeProviderStatus,
        private SetProviderTrades $setProviderTrades,
        private SetProviderPrices $setProviderPrices,
    ) {}

    public function handle(User $owner, NewProvider $data): Provider
    {
        if ($owner->needsPhone()) {
            throw new PhoneRequired;
        }

        return DB::transaction(function () use ($owner, $data): Provider {
            User::query()->whereKey($owner->id)->lockForUpdate()->first();

            $existing = $owner->provider()->first();

            if ($existing instanceof Provider) {
                throw new ProviderExists($existing->status);
            }

            $provider = new Provider($data->attributes());
            $provider->forceFill([
                'user_id' => $owner->id,
                'city_id' => District::query()->whereKey($data->districtId)->value('city_id'),
                'status' => ContentStatus::Draft,
            ])->save();

            $this->setProviderTrades->handle($provider, $data->tradeIds, $data->primaryTradeId);
            $this->setProviderPrices->handle($provider, $data->prices);
            $this->attachUploads->handle($provider, Provider::AVATAR, $owner, $data->avatar === null ? [] : [$data->avatar]);
            $this->attachUploads->handle($provider, Provider::WORK, $owner, $data->workPhotos);

            $owner->unsetRelation('provider');

            return $data->submit
                ? $this->changeProviderStatus->handle($provider, ContentAction::Submit, $owner)
                : $provider->refresh();
        });
    }
}
