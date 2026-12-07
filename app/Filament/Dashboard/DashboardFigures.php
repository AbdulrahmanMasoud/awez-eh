<?php

declare(strict_types=1);

namespace App\Filament\Dashboard;

use App\Domains\Commissions\Enums\LeadChannel;
use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;

/**
 * The numbers on the dashboard, read straight from the tables (each count uses the
 * `(status, published_at)` index of moderated content). Widgets whose data does not exist yet are
 * left out (ADMIN_PANEL.md: never fake data).
 */
final class DashboardFigures
{
    /** @var list<class-string<Property|Provider|Place|UsedItem>> */
    private const array MODERATED = [Property::class, Provider::class, Place::class, UsedItem::class];

    private const int PERCENT = 100;

    /** The leads chart shows this many weeks (ADMIN_PANEL.md). */
    public const int LEAD_WEEKS = 8;

    /**
     * The review queue, whatever the period: everything still waiting, and since when the oldest.
     *
     * @return array{count: int, oldest: ?CarbonImmutable}
     */
    public function pendingReview(): array
    {
        $count = 0;
        $oldest = null;

        foreach (self::MODERATED as $model) {
            $pending = $model::query()->where('status', ContentStatus::PendingReview);
            $count += $pending->clone()->count();
            $first = $pending->min('created_at');

            if (is_string($first)) {
                $created = Date::parse($first);
                $oldest = $oldest === null || $created->lessThan($oldest) ? $created : $oldest;
            }
        }

        return ['count' => $count, 'oldest' => $oldest];
    }

    /**
     * @return array{count: int, confirmed_percent: int}
     */
    public function newUsers(DashboardPeriod $period, ?CarbonImmutable $now = null): array
    {
        $joined = User::query()->where('created_at', '>=', $period->start($now ?? Date::now()));
        $count = $joined->clone()->count();
        $confirmed = $joined->clone()->whereNotNull('phone_verified_at')->count();

        return [
            'count' => $count,
            'confirmed_percent' => $count === 0 ? 0 : intdiv($confirmed * self::PERCENT, $count),
        ];
    }

    /**
     * Listings published in the period, by kind.
     *
     * @return array{properties: int, providers: int, places: int, used_items: int, total: int}
     */
    public function published(DashboardPeriod $period, ?CarbonImmutable $now = null): array
    {
        $start = $period->start($now ?? Date::now());

        $figures = [
            'properties' => $this->publishedSince(Property::class, $start),
            'providers' => $this->publishedSince(Provider::class, $start),
            'places' => $this->publishedSince(Place::class, $start),
            'used_items' => $this->publishedSince(UsedItem::class, $start),
        ];

        return [...$figures, 'total' => array_sum($figures)];
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function publishedSince(string $model, CarbonImmutable $start): int
    {
        /** @var Builder<Model> $query */
        $query = $model::query();

        return $query->where('status', ContentStatus::Published)->where('published_at', '>=', $start)->count();
    }

    /**
     * Leads of the last weeks, the current one last: how many residents reached a brokered
     * property by chat and by a viewing. A week starts on Saturday on Cairo's clock. Corrections
     * and the leads they void are left out: neither is a resident reaching a property.
     *
     * @return list<array{starts: CarbonImmutable, chats: int, viewings: int}>
     */
    public function leadsByWeek(?CarbonImmutable $now = null, int $weeks = self::LEAD_WEEKS): array
    {
        $now ??= CarbonImmutable::instance(Date::now());
        $timezone = Config::string('awez.display_timezone');
        $thisWeek = $now->setTimezone($timezone)->startOfWeek(CarbonInterface::SATURDAY);
        $first = $thisWeek->subWeeks($weeks - 1);

        $counts = Lead::query()
            ->whereNull('voids_lead_id')
            ->whereDoesntHave('voidingLead')
            ->where('created_at', '>=', $first->utc())
            ->toBase()
            // Counted in Cairo's days, not in seconds: a week with a clock change is not 168 hours.
            ->selectRaw("((created_at at time zone 'UTC' at time zone ?)::date - ?::date) / ? as week, channel, count(*) as leads", [$timezone, $first->toDateString(), CarbonInterface::DAYS_PER_WEEK])
            ->groupByRaw('1, channel')
            ->get();

        $figures = [];

        for ($week = 0; $week < $weeks; $week++) {
            $figures[$week] = ['starts' => $first->addWeeks($week), 'chats' => 0, 'viewings' => 0];
        }

        foreach ($counts as $count) {
            $week = is_numeric($count->week ?? null) ? (int) $count->week : -1;
            $leads = is_numeric($count->leads ?? null) ? (int) $count->leads : 0;

            if (isset($figures[$week])) {
                $figures[$week][($count->channel ?? null) === LeadChannel::Viewing->value ? 'viewings' : 'chats'] += $leads;
            }
        }

        return array_values($figures);
    }
}
