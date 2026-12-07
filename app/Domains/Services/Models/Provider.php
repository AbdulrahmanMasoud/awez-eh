<?php

declare(strict_types=1);

namespace App\Domains\Services\Models;

use App\Domains\Bookings\Models\UrgentDispatch;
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
use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Policies\ProviderPolicy;
use App\Support\Casts\PointCast;
use App\Support\Geo\HasLocation;
use App\Support\Geo\Point;
use App\Support\Search\LimitsSearch;
use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A craftsman's profile, one per account. The rating is kept as a sum and a count, so the average
 * is computed, never stored as a float.
 */
#[Fillable(['display_name', 'bio', 'district_id', 'location', 'service_radius_m', 'years_experience'])]
#[UseFactory(ProviderFactory::class)]
#[UsePolicy(ProviderPolicy::class)]
final class Provider extends Model implements HasMediaCollections, LimitsSearch, ModeratedContent
{
    /** How many reviews the craftsman's page in the panel shows. */
    public const int LATEST_REVIEWS = 10;

    use FoundWhenPublished;

    /** @use HasFactory<ProviderFactory> */
    use HasFactory;

    use HasLocation;
    use HasUuids;
    use HidesBlockedAccounts;
    use InteractsWithMediaCollections;
    use Moderated;
    use Reportable;

    public const string AVATAR = 'avatar';

    /** Photos of jobs done, in the order the craftsman gives them. */
    public const string WORK = 'work';

    /** The images of the national ID behind a verification request: private, deleted 30 days after the decision. */
    public const string VERIFICATION_DOCUMENTS = 'verification_documents';

    /** The two sides of the ID and, optionally, a photo of the craftsman holding it. */
    public const int VERIFICATION_DOCUMENTS_LIMIT = 3;

    public const int MIN_SERVICE_RADIUS_METERS = 1_000;

    public const int MAX_SERVICE_RADIUS_METERS = 30_000;

    public const int MAX_TRADES = 5;

    /**
     * A craftsman's profile is neither sold nor rented: it has no deal, and ends only archived.
     */
    public function contentState(): ContentState
    {
        return new ContentState($this->status, null, $this->changed_since_review);
    }

    public function isVerified(): bool
    {
        return $this->verification === ProviderVerification::Verified;
    }

    /**
     * The badges on the profile, by name: verified first, then the earned ones as
     * RefreshProviderBadges last kept them.
     *
     * @return list<string>
     */
    public function badgeNames(): array
    {
        $earned = array_values(array_filter($this->badges, is_string(...)));

        return [...($this->isVerified() ? [ProviderBadge::Verified->value] : []), ...$earned];
    }

    /**
     * Craftsmen whose own service radius reaches the point (the radius is theirs, not the
     * resident's). The first test is against the largest radius anyone may have, a constant, so
     * the GiST index on `location` answers it; the second keeps those who really come that far.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function reaching(Builder $query, Point $point): void
    {
        $query->withinMeters($point, self::MAX_SERVICE_RADIUS_METERS)->whereRaw(
            'ST_DWithin(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, service_radius_m)',
            [$point->longitude, $point->latitude],
        );
    }

    /**
     * The admin who decided the verification request.
     *
     * @return BelongsTo<User, $this>
     */
    public function verificationReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verification_decided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
     * @return BelongsToMany<Trade, $this>
     */
    public function trades(): BelongsToMany
    {
        return $this->belongsToMany(Trade::class, 'provider_trades')->withPivot('is_primary');
    }

    /**
     * @return HasMany<ProviderPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProviderPrice::class)->orderBy('sort_order');
    }

    /**
     * The urgent requests this craftsman was asked about.
     *
     * @return HasMany<UrgentDispatch, $this>
     */
    public function urgentDispatches(): HasMany
    {
        return $this->hasMany(UrgentDispatch::class);
    }

    /**
     * @return MorphMany<Review, $this>
     */
    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    /**
     * The newest reviews, hidden ones included: for the craftsman's page in the panel.
     *
     * @return MorphMany<Review, $this>
     */
    public function latestReviews(): MorphMany
    {
        return $this->reviews()->with('reviewer')->latest('id')->limit(self::LATEST_REVIEWS);
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection(self::AVATAR)->singleFile();
        $this->addImageCollection(self::WORK);
        $this->addPrivateImageCollection(self::VERIFICATION_DOCUMENTS);
    }

    /**
     * The share page (/c/{id}) shows the craftsman, else the first photo of their work.
     *
     * @return list<string>
     */
    #[\Override]
    public function shareCollections(): array
    {
        return [self::AVATAR, self::WORK];
    }

    protected function collectionLimits(MediaSettings $settings): array
    {
        return [
            self::WORK => $settings->provider_work_photos,
            self::VERIFICATION_DOCUMENTS => self::VERIFICATION_DOCUMENTS_LIMIT,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location' => PointCast::class,
            'service_radius_m' => 'integer',
            'years_experience' => 'integer',
            'verification' => ProviderVerification::class,
            'verified_at' => 'datetime',
            'verification_requested_at' => 'datetime',
            'verification_decided_at' => 'datetime',
            'is_available' => 'boolean',
            'current_location' => PointCast::class,
            'current_location_at' => 'datetime',
            'available_since' => 'datetime',
            'rating_sum' => 'integer',
            'rating_count' => 'integer',
            'jobs_done' => 'integer',
            'badges' => 'array',
            'answer_seconds_median' => 'integer',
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
        return ['display_name', 'bio'];
    }

    /**
     * A craftsman is found by the trades too, in both languages: "سباك" finds every plumber,
     * whatever their bio says. SetProviderTrades and a trade's renaming keep it in step.
     *
     * @return list<string>
     */
    protected function searchableRelatedTexts(): array
    {
        return array_values($this->trades()->get()->flatMap(fn (Trade $trade): array => [$trade->name_ar, $trade->name_en])->all());
    }
}
