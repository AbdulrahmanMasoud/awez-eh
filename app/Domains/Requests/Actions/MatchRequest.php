<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Enums\UserStatus;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Requests\Enums\MatchReason;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Notifications\NewMatchingRequest;
use App\Domains\Requests\Settings\RequestsSettings;
use App\Domains\Requests\Support\PurposeInBody;
use App\Support\Geo\Point;
use App\Support\Text\ArabicNormalizer;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Decides who is told of a request, stores them (`request_matches`) and tells each one once.
 *
 * - services: published craftsmen of the trade whose service radius reaches the request's point
 *   (its pin, else its district's centre); without a point, those based in its district;
 * - places: owners of published places of the category or its children, in the district or
 *   within the settings' radius of the point;
 * - real estate: owners of published properties the platform does not broker, in the district or
 *   within the radius, of the purpose the body names when it names one. The sales team reads
 *   these requests in the panel;
 * - marketplace and other: nobody. They are a public feed.
 *
 * The owner of the request, accounts that are not active and accounts with a block between
 * them and the owner (whoever blocked) are never matched. Who matches is
 * one INSERT ... SELECT, with PostGIS measuring (invariant 5). Running it again adds only who is
 * new (a unique key per request and account) and tells only them: a match is claimed
 * (`notified_at`) before its notification is written, so no one is told twice (invariant 7).
 * `$widen` multiplies the radii, for the panel's "match again, wider".
 */
final readonly class MatchRequest
{
    private const int METERS_IN_KM = 1000;

    public function __construct(private RequestsSettings $settings, private ArabicNormalizer $normalizer) {}

    /**
     * @return int How many accounts were told now.
     */
    public function handle(string $requestId, int $widen = 1): int
    {
        $request = ServiceRequest::query()->with('district')->find($requestId);

        // Closed, expired, hidden or deleted since it was queued: nobody is told of a request they cannot answer.
        if (! $request instanceof ServiceRequest || ! $request->isOpen() || $request->isHidden()) {
            return 0;
        }

        $candidates = match ($request->area) {
            RequestArea::Services => $this->craftsmen($request, $widen),
            RequestArea::Places => $this->placeOwners($request, $widen),
            RequestArea::RealEstate => $this->propertyOwners($request, $widen),
            RequestArea::Marketplace, RequestArea::Other => null,
        };

        if (! $candidates instanceof Builder) {
            return 0;
        }

        DB::table('request_matches')->insertOrIgnoreUsing(
            ['id', 'request_id', 'user_id', 'reason', 'matched_at', 'created_at', 'updated_at'],
            $candidates,
        );

        return $this->notify($request);
    }

    /**
     * @return Builder The rows to insert: one per craftsman's account.
     */
    private function craftsmen(ServiceRequest $request, int $widen): Builder
    {
        $point = $request->matchingPoint();

        $query = $this->candidates($request, 'providers', MatchReason::Provider)
            ->whereExists(fn (Builder $trades) => $trades
                ->from('provider_trades')
                ->whereColumn('provider_trades.provider_id', 'providers.id')
                ->where('provider_trades.trade_id', $request->trade_id));

        return $point instanceof Point
            // Each craftsman's own radius, around their own pin.
            ? $query->whereRaw(
                'ST_DWithin(providers.location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, providers.service_radius_m * ?)',
                [$point->longitude, $point->latitude, $widen],
            )
            // A district whose centre nobody entered yet: the craftsmen based in it.
            : $query->whereNotNull('providers.district_id')->where('providers.district_id', $request->district_id);
    }

    private function placeOwners(ServiceRequest $request, int $widen): Builder
    {
        return $this->nearby($this->candidates($request, 'places', MatchReason::Place), 'places', $request, $widen)
            ->whereNotNull('places.user_id')
            ->whereIn('places.place_category_id', fn (Builder $categories) => $categories
                ->select('id')
                ->from('place_categories')
                ->where('id', $request->place_category_id)
                ->orWhere('parent_id', $request->place_category_id));
    }

    private function propertyOwners(ServiceRequest $request, int $widen): Builder
    {
        $purpose = PurposeInBody::find($this->normalizer->normalize($request->body));

        return $this->nearby($this->candidates($request, 'properties', MatchReason::Property), 'properties', $request, $widen)
            // A brokered property's deal is the platform's: its owner is never sent a buyer.
            ->where('properties.brokered', false)
            ->when($purpose, fn (Builder $query) => $query->where('properties.purpose', $purpose));
    }

    /**
     * The accounts behind a table's published rows, once each, as rows of `request_matches`.
     */
    private function candidates(ServiceRequest $request, string $table, MatchReason $reason): Builder
    {
        $now = Date::now()->toDateTimeString();

        return DB::table($table)
            ->join('users', 'users.id', '=', "{$table}.user_id")
            ->where('users.status', UserStatus::Active)
            ->where("{$table}.status", ContentStatus::Published)
            ->where("{$table}.user_id", '!=', $request->user_id)
            // A pair with a block between them, whoever blocked, is never matched.
            ->whereNotExists(fn (Builder $blocks) => $blocks
                ->from('user_blocks')
                ->where(fn (Builder $pair) => $pair
                    ->where(fn (Builder $mine) => $mine->where('user_blocks.blocker_id', $request->user_id)->whereColumn('user_blocks.blocked_id', "{$table}.user_id"))
                    ->orWhere(fn (Builder $theirs) => $theirs->where('user_blocks.blocked_id', $request->user_id)->whereColumn('user_blocks.blocker_id', "{$table}.user_id"))))
            // An account with two places that match comes twice: the unique key keeps one row.
            ->select([new Expression('uuidv7() as id')])
            ->selectRaw('?::uuid as request_id', [$request->id])
            ->addSelect("{$table}.user_id")
            ->selectRaw('? as reason, ?::timestamp as matched_at, ?::timestamp as created_at, ?::timestamp as updated_at', [$reason->value, $now, $now, $now]);
    }

    /**
     * In the request's district, or within the settings' radius of its point.
     *
     * @param  'places'|'properties'  $table
     */
    private function nearby(Builder $query, string $table, ServiceRequest $request, int $widen): Builder
    {
        $point = $request->matchingPoint();
        $meters = $this->settings->match_radius_km * self::METERS_IN_KM * $widen;

        return $query->where(function (Builder $where) use ($table, $request, $point, $meters): void {
            // A request without a district is matched by distance alone (the builder would turn a
            // null into `district_id is null`); `false` keeps the group valid when it stands alone.
            $request->district_id === null
                ? $where->whereRaw('false')
                : $where->where("{$table}.district_id", $request->district_id);

            if ($point instanceof Point) {
                $where->orWhereRaw(
                    match ($table) {
                        'places' => 'ST_DWithin(places.location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                        'properties' => 'ST_DWithin(properties.location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                    },
                    [$point->longitude, $point->latitude, $meters],
                );
            }
        });
    }

    /**
     * Tells every match not told yet. The claim is one UPDATE that only one run can win.
     */
    private function notify(ServiceRequest $request): int
    {
        $told = 0;

        $request->matches()->whereNull('notified_at')->with('user')->lazyById()->each(function (RequestMatch $match) use ($request, &$told): void {
            $claimed = RequestMatch::query()->whereKey($match->id)->whereNull('notified_at')->toBase()->update(['notified_at' => Date::now()]);

            if ($claimed === 1) {
                $match->user?->notify(new NewMatchingRequest($request->id));
                $told++;
            }
        });

        return $told;
    }
}
