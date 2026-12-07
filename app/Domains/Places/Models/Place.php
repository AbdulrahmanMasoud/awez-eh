<?php

declare(strict_types=1);

namespace App\Domains\Places\Models;

use App\Domains\CityGuide\Models\DutyPharmacy;
use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\Concerns\HidesBlockedAccounts;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Models\Concerns\FoundWhenPublished;
use App\Domains\Moderation\Models\Concerns\Moderated;
use App\Domains\Moderation\Models\Concerns\Reportable;
use App\Domains\Moderation\Support\ContentState;
use App\Domains\Places\Policies\PlacePolicy;
use App\Domains\Places\Support\OpeningHoursCalculator;
use App\Support\Casts\PhoneNumberCast;
use App\Support\Casts\PointCast;
use App\Support\Geo\HasLocation;
use App\Support\Search\LimitsSearch;
use Carbon\CarbonImmutable;
use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Config;

/**
 * A restaurant, shop or pharmacy. `phone` and `whatsapp` are the place's public numbers, not a
 * person's.
 */
#[Fillable(['place_category_id', 'name', 'description', 'phone', 'whatsapp', 'city_id', 'district_id', 'address_note', 'location', 'delivers'])]
#[UseFactory(PlaceFactory::class)]
#[UsePolicy(PlacePolicy::class)]
final class Place extends Model implements HasMediaCollections, LimitsSearch, ModeratedContent
{
    use FoundWhenPublished;

    /** @use HasFactory<PlaceFactory> */
    use HasFactory;

    use HasLocation;
    use HasUuids;
    use HidesBlockedAccounts;
    use InteractsWithMediaCollections;
    use Moderated;
    use Reportable;

    public const string LOGO = 'logo';

    public const string COVER = 'cover';

    public const string PHOTOS = 'photos';

    /** A menu or a shelf an owner can still look after. */
    public const int MAX_ITEMS = 300;

    /**
     * A place is neither sold nor rented: it has no deal, and ends only archived.
     */
    public function contentState(): ContentState
    {
        return new ContentState($this->status, null, $this->changed_since_review);
    }

    public function hasOwner(): bool
    {
        return $this->user_id !== null;
    }

    /**
     * Places open at the moment, answered by the database so a page of them can be asked for
     * (DECISIONS 127). Opening hours are Cairo wall-clock times (DECISIONS 40): the moment is read
     * as the city's weekday and time of day by the same clock OpeningHoursCalculator uses, and the
     * rows are compared as it compares them. A shift is open from its opening time up to, not
     * including, its closing time; one that does not close later than it opens runs past midnight,
     * so it counts for its own day from its opening and for the day after until its closing.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function openNow(Builder $query, CarbonImmutable $moment): void
    {
        $local = $moment->setTimezone(Config::string('awez.display_timezone'));
        $today = $local->dayOfWeek;
        $yesterday = ($today + OpeningHoursCalculator::DAYS_PER_WEEK - 1) % OpeningHoursCalculator::DAYS_PER_WEEK;
        $time = $local->format('H:i:s');

        $query->whereExists(fn (QueryBuilder $hours) => $hours
            ->selectRaw('1')
            ->from('opening_hours')
            ->whereColumn('opening_hours.place_id', $query->qualifyColumn('id'))
            ->where(fn (QueryBuilder $open) => $open
                ->whereRaw('(opening_hours.weekday = ? and opening_hours.opens_at < opening_hours.closes_at and opening_hours.opens_at <= ?::time and ?::time < opening_hours.closes_at)', [$today, $time, $time])
                ->orWhereRaw('(opening_hours.weekday = ? and opening_hours.opens_at >= opening_hours.closes_at and opening_hours.opens_at <= ?::time)', [$today, $time])
                ->orWhereRaw('(opening_hours.weekday = ? and opening_hours.opens_at >= opening_hours.closes_at and ?::time < opening_hours.closes_at)', [$yesterday, $time])));
    }

    /**
     * Places with an offer running at the moment.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withOfferAt(Builder $query, CarbonImmutable $moment): void
    {
        $query->whereExists(fn (QueryBuilder $offers) => $offers
            ->selectRaw('1')
            ->from('place_offers')
            ->whereColumn('place_offers.place_id', $query->qualifyColumn('id'))
            ->where('place_offers.starts_at', '<=', $moment)
            ->where('place_offers.ends_at', '>', $moment));
    }

    /**
     * Places of a category, or of any of its subcategories when it is a parent.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inCategory(Builder $query, string $categoryId): void
    {
        $query->whereIn($query->qualifyColumn('place_category_id'), fn (QueryBuilder $categories) => $categories
            ->select('id')
            ->from('place_categories')
            ->where('id', $categoryId)
            ->orWhere('parent_id', $categoryId));
    }

    /**
     * Whoever claimed the place; none while an admin-added place is unclaimed.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The nights the place is the duty pharmacy.
     *
     * @return HasMany<DutyPharmacy, $this>
     */
    public function dutyNights(): HasMany
    {
        return $this->hasMany(DutyPharmacy::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * @return BelongsTo<PlaceCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PlaceCategory::class, 'place_category_id');
    }

    /**
     * The menu or the shelf, in the owner's order.
     *
     * @return HasMany<PlaceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PlaceItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Residents' claims that the place is theirs.
     *
     * @return HasMany<PlaceClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(PlaceClaim::class);
    }

    /**
     * @return HasMany<PlaceOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(PlaceOffer::class);
    }

    /**
     * @return HasMany<OpeningHour, $this>
     */
    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class)->orderBy('weekday')->orderBy('opens_at');
    }

    /**
     * Whether the place is open at a moment, from its opening hours (Cairo wall-clock times).
     */
    public function isOpenAt(CarbonImmutable $moment): bool
    {
        return new OpeningHoursCalculator(Config::string('awez.display_timezone'))->isOpenAt($this->openingHours, $moment);
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection(self::LOGO)->singleFile();
        $this->addImageCollection(self::COVER)->singleFile();
        $this->addImageCollection(self::PHOTOS);
    }

    /**
     * The share page (/s/{id}) shows the cover, else the first photo, else the logo.
     *
     * @return list<string>
     */
    #[\Override]
    public function shareCollections(): array
    {
        return [self::COVER, self::PHOTOS, self::LOGO];
    }

    protected function collectionLimits(MediaSettings $settings): array
    {
        return [self::PHOTOS => $settings->place_photos];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // A place may publish a landline; its WhatsApp is a mobile.
            'phone' => PhoneNumberCast::class.':'.PhoneNumberCast::LANDLINES,
            'whatsapp' => PhoneNumberCast::class,
            'location' => PointCast::class,
            'delivers' => 'boolean',
            'status' => ContentStatus::class,
            'changed_since_review' => 'boolean',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function searchableAttributes(): array
    {
        return ['name', 'description'];
    }

    /**
     * A place is found by its category (and the category above it) in both languages, and by
     * what is on its menu or shelf: "بيتزا" finds the restaurant that sells it. Items are public
     * as soon as their owner writes them, so their names are too. PlaceItem and a category's
     * renaming keep it in step.
     *
     * @return list<string>
     */
    protected function searchableRelatedTexts(): array
    {
        $category = $this->category()->with('parent')->first();
        $texts = [];

        foreach ([$category, $category?->parent] as $named) {
            if ($named instanceof PlaceCategory) {
                $texts[] = $named->name_ar;
                $texts[] = $named->name_en;
            }
        }

        foreach ($this->items()->pluck('name') as $name) {
            if (is_string($name)) {
                $texts[] = $name;
            }
        }

        return $texts;
    }

    /**
     * @return list<string>
     */
    protected function searchTextFollows(): array
    {
        return ['place_category_id'];
    }
}
