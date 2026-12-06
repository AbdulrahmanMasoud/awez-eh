<?php

declare(strict_types=1);

namespace App\Filament\Review;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\ApproveUsedItem;
use App\Domains\Marketplace\Actions\RejectUsedItem;
use App\Domains\Marketplace\Enums\UsedItemRejectionReason;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Moderation\Support\ReasonList;
use App\Filament\Resources\UsedItems\UsedItemResource;
use App\Filament\Review\Concerns\ReviewsModeratedContent;
use App\Support\AdminNumbers;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Used items in المراجعة. Their reject form offers the marketplace's own reasons too: a
 * prohibited item, not second-hand, a service and not an item.
 */
final readonly class UsedItemReviewKind implements ReviewableKind
{
    use ReviewsModeratedContent;

    public function key(): string
    {
        return 'used_items';
    }

    public function label(): string
    {
        return (string) __('admin.used_items.plural');
    }

    protected function model(): string
    {
        return UsedItem::class;
    }

    protected function subject(): string
    {
        return 'UsedItem';
    }

    public function title(Model $record): string
    {
        return $this->item($record)->title;
    }

    public function price(Model $record): ?string
    {
        $price = $this->item($record)->price;

        return $price instanceof Money ? $price->formatToLocale(AdminNumbers::localeFor(app()->getLocale())) : null;
    }

    public function thumbnail(Model $record): ?string
    {
        $photo = $this->item($record)->getFirstMedia(UsedItem::PHOTOS);

        return $photo instanceof Media ? $photo->conversionUrl(MediaConversions::THUMB) : null;
    }

    public function rejectionReasons(): ReasonList
    {
        return UsedItemRejectionReason::list();
    }

    public function url(Model $record): string
    {
        return UsedItemResource::getUrl('view', ['record' => $record]);
    }

    public function approve(Model $record, User $admin): void
    {
        resolve(ApproveUsedItem::class)->handle($this->item($record), $admin);
    }

    public function reject(Model $record, User $admin, string $reason): void
    {
        resolve(RejectUsedItem::class)->handle($this->item($record), $admin, $reason);
    }

    private function item(Model $record): UsedItem
    {
        return $record instanceof UsedItem ? $record : throw new LogicException('This kind reviews used items.');
    }
}
