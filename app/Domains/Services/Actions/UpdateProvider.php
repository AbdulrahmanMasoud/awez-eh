<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\ArrangeCollection;
use App\Domains\Moderation\Actions\EditContent;
use App\Domains\Moderation\Support\ContentEdit;
use App\Domains\Moderation\Support\ContentEditPolicy;
use App\Domains\Services\Data\ProviderChanges;
use App\Domains\Services\Models\Provider;
use InvalidArgumentException;
use Spatie\LaravelData\Optional;

/**
 * The craftsman edits their profile. Changing only the price list or the service radius, or
 * removing or reordering photos, keeps a published profile public; anything else (the name, the
 * bio, the trades, the district, the pin, the years, a new picture or work photo) sends it back
 * to review, hidden until a moderator approves it (DECISIONS 119). An archived profile is not edited.
 */
final readonly class UpdateProvider
{
    public const string TRADES = 'trades';

    public const string PRICES = 'prices';

    /** What may change on a published profile without a new review. */
    private const array KEEPS_PUBLIC = [self::PRICES, 'service_radius_m'];

    public function __construct(
        private ArrangeCollection $arrangeCollection,
        private EditContent $editContent,
        private SetProviderTrades $setProviderTrades,
        private SetProviderPrices $setProviderPrices,
    ) {}

    public function handle(Provider $provider, User $owner, ProviderChanges $changes): Provider
    {
        $this->editContent->handle($provider, $owner, new ContentEditPolicy(self::KEEPS_PUBLIC), function (Provider $locked) use ($owner, $changes): ContentEdit {
            $locked->fill($changes->attributes());

            if ($locked->isDirty('district_id')) {
                $locked->forceFill(['city_id' => District::query()->whereKey($locked->district_id)->value('city_id')]);
            }

            $fields = array_keys($locked->getDirty());

            if (! $changes->tradeIds instanceof Optional && $this->setProviderTrades->handle($locked, $changes->tradeIds, $this->primary($changes))) {
                $fields[] = self::TRADES;
            }

            if (! $changes->prices instanceof Optional && $this->setProviderPrices->handle($locked, $changes->prices)) {
                $fields[] = self::PRICES;
            }

            [$avatarChanged, $avatarAdded] = $this->arrange($locked, Provider::AVATAR, $owner, match (true) {
                $changes->avatar instanceof Optional => null,
                $changes->avatar === null => [],
                default => [$changes->avatar],
            });
            [$workChanged, $workAdded] = $this->arrange($locked, Provider::WORK, $owner, $changes->workPhotos instanceof Optional ? null : $changes->workPhotos);

            return new ContentEdit($fields, $avatarChanged || $workChanged, $avatarAdded || $workAdded);
        });

        return $provider;
    }

    /**
     * The trades travel with their primary (the request requires both together).
     */
    private function primary(ProviderChanges $changes): string
    {
        return $changes->primaryTradeId instanceof Optional
            ? throw new InvalidArgumentException('The trades are sent with their primary.')
            : $changes->primaryTradeId;
    }

    /**
     * @param  list<string>|null  $ids  Null leaves the collection as it is.
     * @return array{bool, bool} Whether its files changed at all, and whether new ones were added.
     */
    private function arrange(Provider $provider, string $collection, User $owner, ?array $ids): array
    {
        if ($ids === null) {
            return [false, false];
        }

        $arranged = $this->arrangeCollection->handle($provider, $collection, $owner, $ids);

        return [$arranged->changed, $arranged->added];
    }
}
