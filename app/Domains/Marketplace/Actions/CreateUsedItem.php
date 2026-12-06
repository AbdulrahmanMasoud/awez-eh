<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Data\NewUsedItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Settings\MarketplaceSettings;
use App\Domains\Media\Actions\AttachUploads;
use App\Domains\Moderation\Actions\EnforceListingLimits;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentStatus;
use Illuminate\Support\Facades\DB;

/**
 * A resident lists a used item: with its photos from their uploads, as a draft or straight to
 * review. It needs a confirmed number, since that is how a buyer reaches them, and stays within
 * the account's limits (MarketplaceSettings), which EnforceListingLimits counts under a lock on
 * the account.
 */
final readonly class CreateUsedItem
{
    public function __construct(
        private AttachUploads $attachUploads,
        private ChangeUsedItemStatus $changeUsedItemStatus,
        private EnforceListingLimits $enforceListingLimits,
        private MarketplaceSettings $settings,
    ) {}

    public function handle(User $owner, NewUsedItem $data): UsedItem
    {
        if ($owner->needsPhone()) {
            throw new PhoneRequired;
        }

        return DB::transaction(function () use ($owner, $data): UsedItem {
            $this->enforceListingLimits->handle($owner, UsedItem::class, $this->settings->active_items_per_account, $this->settings->new_items_per_day);

            $item = new UsedItem($data->attributes());
            $item->forceFill([
                'user_id' => $owner->id,
                'city_id' => District::query()->whereKey($data->districtId)->value('city_id'),
                'status' => ContentStatus::Draft,
            ])->save();

            $this->attachUploads->handle($item, UsedItem::PHOTOS, $owner, $data->photos);

            return $data->submit
                ? $this->changeUsedItemStatus->handle($item, ContentAction::Submit, $owner)
                : $item->refresh();
        });
    }
}
